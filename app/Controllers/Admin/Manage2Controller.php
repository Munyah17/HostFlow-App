<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Services\Licensing\Manage2Client;

final class Manage2Controller extends Controller
{
    public function index(): string
    {
        $client = Manage2Client::fromSettings();
        $expired = Request::input('expired') === '1';
        $licenses = [];
        $packages = [];
        $error = null;
        if (!$client->configured()) {
            $error = 'Manage2 is not configured. Add the account email and password (or API key) under Settings → cPanel licenses.';
        } else {
            $list = $client->listLicenses($expired ? ['expired' => 1] : ['expired' => 0]);
            if ($list->success) {
                $licenses = is_array($list->data) ? $list->data : [];
            } else {
                $error = $list->message;
            }
            $pkgs = $client->listPackages(expand: true);
            if ($pkgs->success) {
                $packages = is_array($pkgs->data) ? $pkgs->data : [];
            }
        }
        return $this->view('admin.integrations.licenses', [
            'title' => 'cPanel licenses (Manage2)',
            'configured' => $client->configured(),
            'expired' => $expired,
            'licenses' => $licenses,
            'packages' => $packages,
            'error' => $error,
        ]);
    }

    public function test(): never
    {
        $r = Manage2Client::fromSettings()->testConnection();
        audit('manage2.tested', 'system', null, ['ok' => $r->success]);
        flash($r->success ? 'success' : 'error', $r->message);
        $back = str_contains((string) ($_SERVER['HTTP_REFERER'] ?? ''), '/settings/') ? '/settings/manage2' : '/integrations/licenses';
        redirect($back);
    }

    public function lookup(): never
    {
        $ip = trim((string) Request::input('ip', ''));
        $r = Manage2Client::fromSettings()->lookupByIp($ip);
        if (!$r->success) {
            flash('error', $r->message);
        } else {
            $n = is_array($r->data) ? count($r->data) : 0;
            flash('success', $n ? "Manage2 returned {$n} license(s) for {$ip}." : "No licenses found for {$ip}.");
        }
        redirect('/integrations/licenses');
    }

    public function reactivate(): never
    {
        $id = trim((string) Request::input('liscid', ''));
        $r = Manage2Client::fromSettings()->reactivateLicense($id, force: false, dryrun: false);
        audit('manage2.reactivated', 'system', null, ['liscid' => $id, 'ok' => $r->success]);
        flash($r->success ? 'success' : 'error', $r->message);
        redirect('/integrations/licenses?expired=1');
    }

    public function expire(): never
    {
        $id = trim((string) Request::input('liscid', ''));
        $reason = trim((string) Request::input('reason', 'Normal Cancellation - No Security Risk'));
        $r = Manage2Client::fromSettings()->expireLicense($id, $reason, 'normal');
        audit('manage2.expired', 'system', null, ['liscid' => $id, 'ok' => $r->success]);
        flash($r->success ? 'success' : 'error', $r->message);
        redirect('/integrations/licenses');
    }
}
