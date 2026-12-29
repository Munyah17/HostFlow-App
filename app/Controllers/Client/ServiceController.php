<?php

declare(strict_types=1);

namespace App\Controllers\Client;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Request;
use App\Services\BillingService;
use App\Services\Hosting\ProviderRegistry;
use App\Services\Hosting\VercelSupabaseProvider;
use App\Services\ProvisioningService;

final class ServiceController extends Controller
{
    public function web(): string
    {
        return $this->listing('web', 'My services');
    }

    public function email(): string
    {
        return $this->listing('email', 'Email hosting');
    }

    public function nodejs(): string
    {
        return $this->listing('nodejs', 'Node.js hosting');
    }

    public function vps(): string
    {
        return $this->listing('vps', 'VPS');
    }

    public function app(): string
    {
        return $this->listing('app', 'App hosting');
    }

    private function listing(string $type, string $title): string
    {
        // 'web' is the client's main services list — out-house (externally hosted)
        // subscriptions belong there too, since from the client's side they are just hosting.
        $types = $type === 'web' ? ['web', 'external'] : [$type];
        $placeholders = implode(',', array_fill(0, count($types), '?'));
        $services = db()->fetchAll(
            "SELECT s.*, p.name AS plan_name FROM services s JOIN hosting_plans p ON p.id = s.plan_id
             WHERE s.customer_id = ? AND s.type IN ({$placeholders}) AND s.status NOT IN ('terminated','cancelled') ORDER BY s.domain",
            [Auth::customerId(), ...$types]
        );
        $stats = db()->fetch(
            "SELECT SUM(status = 'active') AS active, SUM(status = 'suspended') AS suspended,
                    SUM(status IN ('provisioning','provisioning_failed','pending_payment')) AS pending
             FROM services WHERE customer_id = ? AND type IN ({$placeholders}) AND status NOT IN ('terminated','cancelled')",
            [Auth::customerId(), ...$types]
        );
        return $this->view('client.services.index', compact('services', 'stats') + ['title' => $title, 'type' => $type]);
    }

    public function show(int $id): string
    {
        $s = $this->service($id);
        return $this->view('client.services.show', [
            'title' => $s['domain'],
            's' => $s,
            'altPlans' => db()->fetchAll("SELECT id, name, price_monthly, price_quarterly, price_semiannual, price_annual FROM hosting_plans WHERE type = ? AND status = 'active' AND provider_id <=> ? AND id <> ? ORDER BY sort_order, name", [$s['type'], $s['provider_id'], $s['plan_id']]),
            'invoices' => db()->fetchAll("SELECT DISTINCT i.* FROM invoices i JOIN invoice_items ii ON ii.invoice_id = i.id WHERE ii.service_id = ? AND i.status <> 'draft' ORDER BY i.id DESC LIMIT 10", [$id]),
            'appDomains' => $this->appDomains($s),
        ]);
    }

    /** Domains attached to the client's app — shown on the portal so they can point their own domain. */
    private function appDomains(array $s): array
    {
        if ($s['type'] !== 'app' || !$s['provider_username'] || $s['status'] === 'terminated') {
            return [];
        }
        try {
            $provider = $this->appProvider($s);
            $r = $provider->listDomains((string) $s['provider_username']);
            return $r->success ? (array) $r->data : [];
        } catch (\Throwable) {
            return [];
        }
    }

    private function appProvider(array $s): VercelSupabaseProvider
    {
        $row = db()->fetch('SELECT * FROM hosting_providers WHERE id = ?', [$s['provider_id']]);
        $provider = $row ? ProviderRegistry::make($row) : null;
        if (!$provider instanceof VercelSupabaseProvider) {
            throw new \RuntimeException('This service is not on an app hosting provider.');
        }
        return $provider;
    }

    public function domainAdd(int $id): never
    {
        $s = $this->service($id);
        if ($s['type'] !== 'app' || !$s['provider_username'] || $s['status'] !== 'active') {
            flash('error', 'Domain management is available for active app services.');
            redirect('/client/services/' . $id);
        }
        $domain = strtolower(trim((string) Request::input('domain', '')));
        if (!preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/', $domain)) {
            flash('error', 'Enter a valid domain name (e.g. app.yourbusiness.co.zw).');
            redirect('/client/services/' . $id);
        }
        try {
            $r = $this->appProvider($s)->attachDomain((string) $s['provider_username'], $domain);
            flash($r->success ? 'success' : 'error', $r->message);
        } catch (\Throwable $e) {
            flash('error', 'Could not attach domain: ' . $e->getMessage());
        }
        redirect('/client/services/' . $id);
    }

    public function domainRemove(int $id): never
    {
        $s = $this->service($id);
        if ($s['type'] !== 'app' || !$s['provider_username']) {
            flash('error', 'Domain management is available for app services.');
            redirect('/client/services/' . $id);
        }
        $domain = strtolower(trim((string) Request::input('domain', '')));
        try {
            $r = $this->appProvider($s)->removeDomain((string) $s['provider_username'], $domain);
            flash($r->success ? 'success' : 'error', $r->message);
        } catch (\Throwable $e) {
            flash('error', 'Could not remove domain: ' . $e->getMessage());
        }
        redirect('/client/services/' . $id);
    }

    /** Generate the renewal invoice and take the client to pay it. */
    public function renew(int $id): never
    {
        $this->service($id);
        $invoiceId = BillingService::generateRenewal($id, force: true);
        if (!$invoiceId) {
            flash('error', 'This service is not due for renewal yet.');
            redirect('/client/services/' . $id);
        }
        flash('success', 'Your renewal invoice is ready.');
        redirect('/client/invoices/' . $invoiceId);
    }

    public function changePlan(int $id): never
    {
        $this->service($id);
        try {
            $r = BillingService::requestPlanChange($id, (int) Request::input('plan_id', 0));
            if ($r['invoice_id']) {
                flash('success', 'An invoice for the upgrade was created. Your plan changes once it is paid.');
                redirect('/client/invoices/' . $r['invoice_id']);
            }
            flash($r['result']['success'] ? 'success' : 'error', $r['result']['message']);
        } catch (\Throwable $e) {
            flash('error', $e->getMessage());
        }
        redirect('/client/services/' . $id);
    }

    /** Single sign-on into cPanel/webmail. */
    public function login(int $id): never
    {
        $s = $this->service($id);
        $app = $s['type'] === 'email' ? 'webmail' : (Request::input('app') ?: null);
        $r = ProvisioningService::loginUrl($id, 'cpanel', $app !== null && $app !== '' ? (string) $app : null);
        if (!$r['success']) {
            flash('error', $r['message']);
            redirect('/client/services/' . $id);
        }
        header('Location: ' . $r['url'], true, 302);
        exit;
    }

    private function service(int $id): array
    {
        $s = db()->fetch(
            'SELECT s.*, p.name AS plan_name, hp.name AS provider_name FROM services s JOIN hosting_plans p ON p.id = s.plan_id LEFT JOIN hosting_providers hp ON hp.id = s.provider_id WHERE s.id = ? AND s.customer_id = ?',
            [$id, Auth::customerId()]
        );
        if (!$s) {
            abort(404);
        }
        return $s;
    }
}
