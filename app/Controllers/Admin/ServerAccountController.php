<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Services\Hosting\ProviderRegistry;

/**
 * WHM-style server account console: browse, search, sort and manage every
 * cPanel account on a connected WHM provider — suspend, package changes,
 * password resets, forced password change, cPanel login and termination.
 */
final class ServerAccountController extends Controller
{
    private const SORTABLE = ['domain', 'username', 'email', 'ip', 'package', 'created_at', 'disk_used_mb', 'disk_limit_mb'];

    public function index(): string
    {
        $providers = db()->fetchAll("SELECT * FROM hosting_providers WHERE type = 'cpanel_whm' ORDER BY name");
        $providerId = (int) Request::query('provider_id', 0) ?: (int) ($providers[0]['id'] ?? 0);
        $provider = null;
        foreach ($providers as $p) {
            if ((int) $p['id'] === $providerId) {
                $provider = $p;
                break;
            }
        }
        $data = [
            'title' => 'Server accounts',
            'providers' => $providers,
            'provider' => $provider,
            'accounts' => [],
            'bw' => [],
            'bwError' => null,
            'packages' => [],
            'packagesError' => null,
            'linked' => [],
            'assignments' => [],
            'customers' => [],
            'stats' => ['total' => 0, 'active' => 0, 'suspended' => 0],
            'error' => null,
            'q' => trim((string) Request::query('q', '')),
            'filter' => (string) Request::query('f', 'all'),
            'sort' => (string) Request::query('sort', 'domain'),
            'dir' => Request::query('dir', 'asc') === 'desc' ? 'desc' : 'asc',
            'p' => paginate(0),
        ];
        if (!$provider) {
            return $this->view('admin.accounts.index', $data);
        }
        if (!in_array($data['sort'], self::SORTABLE, true)) {
            $data['sort'] = 'domain';
        }
        try {
            $prov = ProviderRegistry::make($provider);
            $r = $prov->listAccounts();
            if (!$r->success) {
                $data['error'] = $r->message;
            } else {
                $accounts = $r->data;
                $data['stats'] = [
                    'total' => count($accounts),
                    'active' => count(array_filter($accounts, fn ($a) => empty($a['suspended']))),
                    'suspended' => count(array_filter($accounts, fn ($a) => !empty($a['suspended']))),
                ];
                // Search + suspended filter.
                $q = mb_strtolower($data['q']);
                if ($q !== '') {
                    $accounts = array_values(array_filter($accounts, function ($a) use ($q) {
                        return str_contains(mb_strtolower(implode(' ', [$a['domain'], $a['username'], $a['email'], $a['package'], $a['ip']])), $q);
                    }));
                }
                if ($data['filter'] === 'suspended') {
                    $accounts = array_values(array_filter($accounts, fn ($a) => !empty($a['suspended'])));
                } elseif ($data['filter'] === 'active') {
                    $accounts = array_values(array_filter($accounts, fn ($a) => empty($a['suspended'])));
                }
                // Sort.
                $sort = $data['sort'];
                $dir = $data['dir'] === 'desc' ? -1 : 1;
                usort($accounts, function ($a, $b) use ($sort, $dir) {
                    $av = $a[$sort] ?? '';
                    $bv = $b[$sort] ?? '';
                    if (is_numeric($av) && is_numeric($bv)) {
                        return $dir * ($av <=> $bv);
                    }
                    return $dir * strnatcasecmp((string) $av, (string) $bv);
                });
                $data['p'] = paginate(count($accounts));
                $data['accounts'] = array_slice($accounts, $data['p']['offset'], $data['p']['per_page']);
            }
            // Bandwidth report (best effort — a failure shouldn't hide accounts).
            try {
                $bw = $prov->bandwidthUsage();
                if ($bw->success) {
                    $data['bw'] = $bw->data['accounts'] ?? [];
                } else {
                    $data['bwError'] = $bw->message;
                }
            } catch (\Throwable $e) {
                $data['bwError'] = $e->getMessage();
            }
            // Package list for the change-package dropdown.
            try {
                $pkgs = $prov->listPackages();
                if ($pkgs->success) {
                    $data['packages'] = array_values(array_filter(array_map(fn ($p) => (string) ($p['name'] ?? ''), $pkgs->data)));
                } else {
                    $data['packagesError'] = $pkgs->message;
                }
            } catch (\Throwable $e) {
                $data['packagesError'] = $e->getMessage();
            }
            // Which accounts are already managed in HostFlow (service → customer).
            foreach (db()->fetchAll(
                'SELECT s.id, s.domain, s.status, s.provider_username, s.customer_id,
                        c.full_name, c.business_name, c.email AS customer_email
                 FROM services s JOIN customers c ON c.id = s.customer_id
                 WHERE s.provider_id = ? AND s.provider_username IS NOT NULL',
                [$providerId]
            ) as $s) {
                $data['linked'][strtolower((string) $s['provider_username'])] = $s;
            }
            // Manual account → customer assignments for unmanaged accounts.
            foreach (db()->fetchAll(
                'SELECT a.username, a.customer_id, c.full_name, c.business_name, c.email AS customer_email
                 FROM server_account_assignments a JOIN customers c ON c.id = a.customer_id
                 WHERE a.provider_id = ?',
                [$providerId]
            ) as $a) {
                $data['assignments'][strtolower((string) $a['username'])] = $a;
            }
            // Customer list for the assign dropdown.
            $data['customers'] = db()->fetchAll(
                "SELECT id, full_name, business_name, email FROM customers WHERE status = 'active' ORDER BY business_name IS NULL, business_name, full_name LIMIT 500"
            );
        } catch (\Throwable $e) {
            $data['error'] = $e->getMessage();
        }
        return $this->view('admin.accounts.index', $data);
    }

    public function suspend(int $id, string $username): never
    {
        $this->action($id, $username, fn ($p) => $p->suspendAccount($username, trim((string) Request::input('reason', '')) ?: 'Suspended via HostFlow'), 'suspended');
    }

    public function unsuspend(int $id, string $username): never
    {
        $this->action($id, $username, fn ($p) => $p->unsuspendAccount($username), 'unsuspended');
    }

    public function changePackage(int $id, string $username): never
    {
        $package = trim((string) Request::input('package', ''));
        if ($package === '') {
            $this->failBack($id, 'Choose a package.');
        }
        $this->action($id, $username, function ($p) use ($package) {
            // Only allow packages that actually exist on the server.
            $pkgs = $p->listPackages();
            $names = $pkgs->success ? array_map(fn ($x) => (string) ($x['name'] ?? ''), $pkgs->data) : [];
            if (!in_array($package, $names, true)) {
                return \App\Services\Hosting\ProviderResult::fail("Package '{$package}' does not exist on the server.");
            }
            return $p->changePackage($username, $package);
        }, "package changed to '{$package}'");
    }

    public function terminate(int $id, string $username): never
    {
        $typed = trim((string) Request::input('confirm_text', ''));
        if ($typed !== $username) {
            $this->failBack($id, "Type the username '{$username}' to confirm termination.");
        }
        $this->action($id, $username, fn ($p) => $p->terminateAccount($username), 'terminated');
    }

    /** Assign (or clear) the HostFlow customer that owns a server account. */
    public function assign(int $id, string $username): never
    {
        $customerId = (int) Request::input('customer_id', 0);
        try {
            $this->findOrFail('hosting_providers', $id);
            $username = trim($username);
            if ($customerId > 0) {
                $customer = $this->findOrFail('customers', $customerId);
                $name = (string) ($customer['business_name'] ?: $customer['full_name']);
                db()->query(
                    'INSERT INTO server_account_assignments (provider_id, username, customer_id, assigned_by, created_at, updated_at)
                     VALUES (?, ?, ?, ?, NOW(), NOW())
                     ON DUPLICATE KEY UPDATE customer_id = VALUES(customer_id), assigned_by = VALUES(assigned_by), updated_at = NOW()',
                    [$id, $username, $customerId, \App\Core\Auth::id()]
                );
                audit('account.assigned', 'provider', $id, ['username' => $username, 'customer_id' => $customerId]);
                flash('success', "'{$username}' assigned to {$name}.");
            } else {
                db()->query('DELETE FROM server_account_assignments WHERE provider_id = ? AND username = ?', [$id, $username]);
                audit('account.unassigned', 'provider', $id, ['username' => $username]);
                flash('success', "'{$username}' is no longer assigned to a customer.");
            }
        } catch (\Throwable $e) {
            flash('error', $e->getMessage());
        }
        $this->backToAccounts($id);
    }

    public function login(int $id, string $username): never
    {
        try {
            $provider = $this->findOrFail('hosting_providers', $id);
            $r = ProviderRegistry::make($provider)->createLoginSession($username, 'cpanel');
            if (!$r->success) {
                throw new \RuntimeException($r->message);
            }
            audit('account.login_session', 'provider', $id, ['username' => $username]);
            header('Location: ' . $r->data['url'], true, 302);
            exit;
        } catch (\Throwable $e) {
            flash('error', 'Could not open cPanel: ' . $e->getMessage());
        }
        $this->backToAccounts($id);
    }

    public function resetPassword(int $id, string $username): never
    {
        $password = bin2hex(random_bytes(8)); // 16-char random
        try {
            $provider = $this->findOrFail('hosting_providers', $id);
            $r = ProviderRegistry::make($provider)->call('passwd', ['user' => $username, 'password' => $password, 'db_pass_update' => 0]);
            if (!$r->success) {
                throw new \RuntimeException($r->message);
            }
            audit('account.password_reset', 'provider', $id, ['username' => $username]);
            flash('success', "Password reset for '{$username}'. New password: {$password} — share it securely; it is not stored.");
        } catch (\Throwable $e) {
            flash('error', 'Password reset failed: ' . $e->getMessage());
        }
        $this->backToAccounts($id);
    }

    public function forcePassword(int $id, string $username): never
    {
        try {
            $provider = $this->findOrFail('hosting_providers', $id);
            $r = ProviderRegistry::make($provider)->call('forcepasswordchange', ['users_json' => json_encode([$username => 1])]);
            if (!$r->success) {
                throw new \RuntimeException($r->message);
            }
            audit('account.force_password_change', 'provider', $id, ['username' => $username]);
            flash('success', "'{$username}' will be required to set a new password at next login.");
        } catch (\Throwable $e) {
            flash('error', 'Could not enable forced password change: ' . $e->getMessage());
        }
        $this->backToAccounts($id);
    }

    /** Shared wrapper: run a provider call, flash the outcome, return to the console. */
    private function action(int $id, string $username, callable $fn, string $doneLabel): never
    {
        try {
            $provider = $this->findOrFail('hosting_providers', $id);
            $r = $fn(ProviderRegistry::make($provider));
            if (!$r->success) {
                throw new \RuntimeException($r->message);
            }
            audit('account.' . $doneLabel, 'provider', $id, ['username' => $username]);
            flash('success', "'{$username}' {$doneLabel}.");
        } catch (\Throwable $e) {
            flash('error', "'{$username}': " . $e->getMessage());
        }
        $this->backToAccounts($id);
    }

    private function failBack(int $id, string $message): never
    {
        flash('error', $message);
        $this->backToAccounts($id);
    }

    private function backToAccounts(int $id): never
    {
        redirect('/accounts', ['provider_id' => $id]);
    }
}
