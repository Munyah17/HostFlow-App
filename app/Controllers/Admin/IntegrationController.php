<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Crypto;
use App\Core\Request;
use App\Services\Hosting\ProviderRegistry;
use App\Services\Hosting\ServerCapabilities;
use App\Services\ProvisioningService;
use App\Services\SyncService;

final class IntegrationController extends Controller
{
    private const RULES = [
        'name' => 'required|max:120',
        'type' => 'required|max:50',
        'hostname' => 'required|max:190',
        'port' => 'required|integer|min:1|max:65535',
        'username' => 'required|max:100',
        'nameservers' => 'max:255',
        'status' => 'required|in:active,disabled',
    ];

    public function index(): string
    {
        return $this->view('admin.integrations.index', [
            'title' => 'Integrations',
            'providers' => db()->fetchAll(
                'SELECT hp.*, (SELECT COUNT(*) FROM services s WHERE s.provider_id = hp.id AND s.status NOT IN (\'terminated\',\'cancelled\')) AS services
                 FROM hosting_providers hp ORDER BY hp.name'
            ),
            'types' => ProviderRegistry::types(),
        ]);
    }

    public function create(): string
    {
        return $this->view('admin.integrations.form', ['title' => 'Add hosting server', 'provider' => null, 'types' => ProviderRegistry::types()]);
    }

    public function store(): never
    {
        $type = (string) Request::input('type', '');
        $data = $this->validate($this->rulesFor($type));
        if ($type === 'vercel_supabase') {
            $data = $this->appProviderDefaults($data);
        }
        if (!isset(ProviderRegistry::types()[$data['type']])) {
            back_with_errors(['type' => 'Unknown provider type.'], '/integrations/providers/create');
        }
        $token = $this->credentialInput($type, '/integrations/providers/create');
        if ($type === 'vercel_supabase' && $token === '') {
            back_with_errors(['credentials_json' => 'Credentials JSON is required.'], '/integrations/providers/create');
        }
        $id = db()->insert('hosting_providers', $this->fields($data, $token !== '' ? Crypto::encrypt($token) : null) + ['created_at' => now(), 'updated_at' => now()]);
        audit('provider.created', 'provider', $id, ['name' => $data['name'], 'type' => $data['type'], 'hostname' => $data['hostname']]);
        flash('success', 'Server added. Test the connection before mapping plans to it.');
        redirect('/integrations');
    }

    public function edit(int $id): string
    {
        return $this->view('admin.integrations.form', ['title' => 'Edit hosting server', 'provider' => $this->findOrFail('hosting_providers', $id), 'types' => ProviderRegistry::types()]);
    }

    public function update(int $id): never
    {
        $provider = $this->findOrFail('hosting_providers', $id);
        $type = (string) Request::input('type', '');
        $data = $this->validate($this->rulesFor($type));
        if ($type === 'vercel_supabase') {
            $data = $this->appProviderDefaults($data);
        }
        if (!isset(ProviderRegistry::types()[$data['type']])) {
            back_with_errors(['type' => 'Unknown provider type.'], '/integrations/providers/edit/' . $id);
        }
        $token = $this->credentialInput($type, '/integrations/providers/edit/' . $id);
        db()->update('hosting_providers', $this->fields($data, $token !== '' ? Crypto::encrypt($token) : $provider['api_token']) + ['updated_at' => now()], 'id = :id', ['id' => $id]);
        audit('provider.updated', 'provider', $id, ['name' => $data['name'], 'status' => $data['status']]);
        flash('success', 'Server saved.');
        redirect('/integrations');
    }

    /** Test API connectivity and store the result on the provider row. */
    public function test(int $id): never
    {
        $provider = $this->findOrFail('hosting_providers', $id);
        try {
            $r = ProviderRegistry::make($provider)->testConnection();
            db()->update('hosting_providers', [
                'last_checked_at' => now(),
                'last_check_ok' => $r->success ? 1 : 0,
                'last_check_message' => mb_substr($r->message, 0, 500),
            ], 'id = :id', ['id' => $id]);
            audit('provider.tested', 'provider', $id, ['ok' => $r->success, 'message' => $r->message]);
            flash($r->success ? 'success' : 'error', $r->message);
        } catch (\Throwable $e) {
            db()->update('hosting_providers', ['last_checked_at' => now(), 'last_check_ok' => 0, 'last_check_message' => mb_substr($e->getMessage(), 0, 500)], 'id = :id', ['id' => $id]);
            flash('error', 'Connection test failed: ' . $e->getMessage());
        }
        redirect('/integrations');
    }

    /** List accounts that exist on the server, flagging ones not managed by HostFlow. */
    public function accounts(int $id): string
    {
        $provider = $this->findOrFail('hosting_providers', $id);
        $accounts = [];
        $error = null;
        try {
            $r = ProviderRegistry::make($provider)->listAccounts();
            if ($r->success) {
                $accounts = $r->data;
            } else {
                $error = $r->message;
            }
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
        $linked = [];
        foreach (db()->fetchAll('SELECT provider_username, id, domain, status FROM services WHERE provider_id = ? AND provider_username IS NOT NULL', [$id]) as $row) {
            $linked[strtolower($row['provider_username'])] = $row;
        }
        return $this->view('admin.integrations.accounts', [
            'title' => $provider['name'] . ' · server accounts',
            'provider' => $provider,
            'accounts' => $accounts,
            'linked' => $linked,
            'error' => $error,
            'customers' => db()->fetchAll('SELECT id, full_name, business_name FROM customers ORDER BY business_name, full_name'),
            'plans' => db()->fetchAll("SELECT id, name, type FROM hosting_plans WHERE status IN ('active','hidden') AND provider_id = ? ORDER BY type, name", [$id]),
        ]);
    }

    /** Scan the server for available runtimes/tools (PHP, Python, Node.js, nginx...) and cache the result. */
    public function capabilities(int $id): string
    {
        $provider = $this->findOrFail('hosting_providers', $id);
        $caps = null;
        $error = null;
        try {
            set_time_limit(120);
            $caps = ServerCapabilities::scan(ProviderRegistry::make($provider));
            db()->update('hosting_providers', [
                'capabilities' => json_encode($caps),
                'capabilities_scanned_at' => now(),
            ], 'id = :id', ['id' => $id]);
            audit('provider.capabilities_scanned', 'provider', $id);
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
        return $this->view('admin.integrations.capabilities', [
            'title' => $provider['name'] . ' · capabilities',
            'provider' => $provider,
            'caps' => $caps,
            'fit' => $caps ? ServerCapabilities::productFit($caps) : [],
            'error' => $error,
        ]);
    }

    /** Reconcile HostFlow services with the server. */
    public function sync(int $id): never
    {
        $provider = $this->findOrFail('hosting_providers', $id);
        try {
            $summary = SyncService::syncProvider($provider);
            audit('provider.synced', 'provider', $id, ['checked' => $summary['checked'], 'issues' => $summary['issues'], 'unmanaged' => count($summary['unmanaged'])]);
            flash('success', "Sync complete: {$summary['checked']} checked, {$summary['in_sync']} in sync, {$summary['issues']} issue(s), " . count($summary['unmanaged']) . ' unmanaged account(s).');
        } catch (\Throwable $e) {
            flash('error', 'Sync failed: ' . $e->getMessage());
        }
        redirect('/integrations/providers/' . $id . '/accounts');
    }

    /** Import an unmanaged server account as a HostFlow service for a customer. */
    public function import(int $id): never
    {
        $this->findOrFail('hosting_providers', $id);
        $data = $this->validate([
            'username' => 'required|max:64',
            'customer_id' => 'required|integer|exists:customers,id',
            'plan_id' => 'required|integer|exists:hosting_plans,id',
        ]);
        try {
            $plan = db()->fetch('SELECT * FROM hosting_plans WHERE id = ?', [(int) $data['plan_id']]);
            $acct = ProviderRegistry::make(db()->fetch('SELECT * FROM hosting_providers WHERE id = ?', [$id]))->getAccount($data['username']);
            if (!$acct->success) {
                throw new \InvalidArgumentException($acct->message);
            }
            $domain = strtolower((string) ($acct->data['domain'] ?? ''));
            if ($domain === '') {
                throw new \InvalidArgumentException('The server did not return a domain for this account.');
            }
            if (db()->fetchColumn("SELECT COUNT(*) FROM services WHERE domain = ? AND type = ? AND status NOT IN ('terminated','cancelled')", [$domain, $plan['type']])) {
                throw new \InvalidArgumentException("A {$plan['type']} service for {$domain} already exists in HostFlow.");
            }
            $price = \App\Services\BillingCycle::planPrice($plan, $plan['default_cycle']) ?? 0.0;
            $serviceId = db()->insert('services', [
                'customer_id' => (int) $data['customer_id'],
                'plan_id' => (int) $data['plan_id'],
                'type' => $plan['type'],
                'domain' => $domain,
                'provider_id' => $id,
                'billing_cycle' => $plan['default_cycle'],
                'price' => $price,
                'status' => 'provisioning',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $r = ProvisioningService::linkAccount($serviceId, $id, $data['username']);
            if (!$r['success']) {
                throw new \InvalidArgumentException($r['message']);
            }
            audit('service.imported', 'service', $serviceId, ['provider_id' => $id, 'username' => $data['username'], 'domain' => $domain]);
            flash('success', "Account '{$data['username']}' ({$domain}) imported and linked.");
            redirect('/hosting/view/' . $serviceId);
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        } catch (\Throwable $e) {
            flash('error', 'Import failed: ' . $e->getMessage());
        }
        redirect('/integrations/providers/' . $id . '/accounts');
    }

    /**
     * Bulk-import every unmanaged account on the server: match the WHM package
     * to a HostFlow plan (provider_package) and the contact email to a customer
     * (creating a stub customer when none exists), then link each account.
     */
    public function importAll(int $id): never
    {
        $provider = $this->findOrFail('hosting_providers', $id);
        set_time_limit(300);
        try {
            $r = ProviderRegistry::make($provider)->listAccounts();
            if (!$r->success) {
                throw new \InvalidArgumentException($r->message);
            }
            $accounts = $r->data;
            $linked = [];
            foreach (db()->fetchAll('SELECT provider_username FROM services WHERE provider_id = ? AND provider_username IS NOT NULL', [$id]) as $row) {
                $linked[strtolower((string) $row['provider_username'])] = true;
            }
            $plans = [];
            foreach (db()->fetchAll("SELECT * FROM hosting_plans WHERE provider_id = ? AND status IN ('active','hidden')", [$id]) as $pl) {
                if (trim((string) ($pl['provider_package'] ?? '')) !== '') {
                    $plans[strtolower((string) $pl['provider_package'])][] = $pl;
                }
            }
            $customersByEmail = [];
            foreach (db()->fetchAll('SELECT id, email FROM customers') as $c) {
                $customersByEmail[strtolower((string) $c['email'])] = (int) $c['id'];
            }

            $imported = [];
            $skipped = [];
            foreach ($accounts as $acct) {
                $username = (string) ($acct['username'] ?? '');
                if ($username === '' || isset($linked[strtolower($username)])) {
                    continue;
                }
                $domain = strtolower((string) ($acct['domain'] ?? ''));
                $pkg = strtolower((string) ($acct['package'] ?? ''));
                if ($domain === '') {
                    $skipped[] = "{$username}: no domain on the account";
                    continue;
                }
                if (empty($plans[$pkg])) {
                    $skipped[] = "{$username}: no plan mapped to WHM package '" . ($acct['package'] ?? '') . "'";
                    continue;
                }
                $plan = $plans[$pkg][0];
                if (db()->fetchColumn("SELECT COUNT(*) FROM services WHERE domain = ? AND type = ? AND status NOT IN ('terminated','cancelled')", [$domain, $plan['type']])) {
                    $skipped[] = "{$username}: a {$plan['type']} service for {$domain} already exists";
                    continue;
                }
                $email = strtolower(trim((string) ($acct['email'] ?? '')));
                if ($email === '') {
                    $email = $username . '@' . $domain;
                }
                $customerId = $customersByEmail[$email] ?? null;
                if (!$customerId) {
                    try {
                        $customerId = db()->insert('customers', [
                            'full_name' => $domain,
                            'email' => $email,
                            'country' => 'Zimbabwe',
                            'status' => 'active',
                            'notes' => 'Auto-created by WHM account import.',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $customersByEmail[$email] = $customerId;
                    } catch (\Throwable $e) {
                        $skipped[] = "{$username}: could not create customer ({$e->getMessage()})";
                        continue;
                    }
                }
                try {
                    $price = \App\Services\BillingCycle::planPrice($plan, $plan['default_cycle']) ?? 0.0;
                    $serviceId = db()->insert('services', [
                        'customer_id' => $customerId,
                        'plan_id' => (int) $plan['id'],
                        'type' => $plan['type'],
                        'domain' => $domain,
                        'provider_id' => $id,
                        'billing_cycle' => $plan['default_cycle'],
                        'price' => $price,
                        'status' => 'provisioning',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $lr = ProvisioningService::linkAccount($serviceId, $id, $username);
                    if (!$lr['success']) {
                        throw new \InvalidArgumentException($lr['message']);
                    }
                    $imported[] = "{$username} → {$domain}";
                    $linked[strtolower($username)] = true;
                } catch (\Throwable $e) {
                    $skipped[] = "{$username}: {$e->getMessage()}";
                }
            }
            audit('provider.bulk_imported', 'provider', $id, ['imported' => count($imported), 'skipped' => count($skipped)]);
            $msg = count($imported) . ' account(s) imported' . (count($skipped) ? ', ' . count($skipped) . ' skipped' : '') . '.';
            if ($skipped) {
                $msg .= ' Skipped — ' . implode('; ', array_slice($skipped, 0, 5)) . (count($skipped) > 5 ? '…' : '');
            }
            flash(count($imported) ? 'success' : 'error', $msg);
        } catch (\Throwable $e) {
            flash('error', 'Import failed: ' . $e->getMessage());
        }
        redirect('/integrations/providers/' . $id . '/accounts');
    }

    /** cPanel/WHM needs host+port+user+token; the app provider needs a credentials JSON instead. */
    private function rulesFor(string $type): array
    {
        $rules = self::RULES;
        if ($type === 'vercel_supabase') {
            unset($rules['hostname'], $rules['port'], $rules['username']);
        }
        return $rules;
    }

    /** Placeholder values for NOT NULL hosting_providers columns the app provider doesn't use. */
    private function appProviderDefaults(array $data): array
    {
        return $data + ['hostname' => 'api.vercel.com', 'port' => 443, 'username' => 'vercel'];
    }

    /**
     * Credential input for the provider type. cPanel uses the single api_token
     * field; vercel_supabase uses a credentials_json textarea holding the
     * encrypted-JSON credential set. Returns the raw secret to be encrypted.
     */
    private function credentialInput(string $type, string $errorUrl): string
    {
        if ($type !== 'vercel_supabase') {
            return trim((string) Request::input('api_token', ''));
        }
        $raw = trim((string) Request::input('credentials_json', ''));
        if ($raw === '') {
            // Editing: blank means "keep existing credentials".
            return '';
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            back_with_errors(['credentials_json' => 'Credentials must be valid JSON.'], $errorUrl);
        }
        foreach (['vercel_token', 'supabase_token', 'supabase_project_ref'] as $key) {
            if (trim((string) ($decoded[$key] ?? '')) === '') {
                back_with_errors(['credentials_json' => "Missing required key '{$key}'."], $errorUrl);
            }
        }
        $slots = isset($decoded['max_slots']) ? (int) $decoded['max_slots'] : 4;
        $canonical = [
            'vercel_token' => trim((string) $decoded['vercel_token']),
            'vercel_team_id' => trim((string) ($decoded['vercel_team_id'] ?? '')),
            'supabase_token' => trim((string) $decoded['supabase_token']),
            'supabase_project_ref' => trim((string) $decoded['supabase_project_ref']),
            'supabase_org_id' => trim((string) ($decoded['supabase_org_id'] ?? '')),
            'max_slots' => max(1, min(100, $slots)),
        ];
        return (string) json_encode($canonical);
    }

    private function fields(array $d, ?string $token): array
    {
        return [
            'name' => $d['name'],
            'type' => $d['type'],
            'hostname' => strtolower(trim($d['hostname'])),
            'port' => (int) $d['port'],
            'username' => $d['username'],
            'api_token' => $token,
            'verify_ssl' => !empty($_POST['verify_ssl']) ? 1 : 0,
            'nameservers' => $d['nameservers'] ?: null,
            'status' => $d['status'],
        ];
    }
}
