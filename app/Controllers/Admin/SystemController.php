<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Services\BackupService;
use App\Services\UpdateService;

final class SystemController extends Controller
{
    public function index(): string
    {
        $history = db()->fetchAll('SELECT * FROM update_history ORDER BY id DESC LIMIT 20');
        $lastSuccess = null;
        foreach ($history as $row) {
            if ($row['status'] === 'success') {
                $lastSuccess = $row;
                break;
            }
        }

        return $this->view('admin.system.index', [
            'title' => 'System & updates',
            'version' => app_version(),
            'upgradedFrom' => $lastSuccess['from_version'] ?? null,
            'pending' => UpdateService::pending(),
            'history' => $history,
            'backups' => BackupService::list(),
            'php' => PHP_VERSION,
            'cronUrl' => absolute_url('/cron/run'),
            'cronToken' => (string) \App\Core\Env::get('CRON_WEB_TOKEN', ''),
            'deployHookConfigured' => strlen((string) \App\Core\Env::get('DEPLOY_HOOK_TOKEN', '')) >= 24,
        ]);
    }

    /** Apply pending database migrations (with an automatic backup first). */
    public function migrate(): never
    {
        try {
            $result = UpdateService::migrate('web', backup: true);
            audit('system.migrated', 'system', null, $result);
            flash(empty($result['applied']) ? 'info' : 'success', empty($result['applied']) ? 'Database is already up to date.' : 'Applied ' . count($result['applied']) . ' migration(s).');
        } catch (\Throwable $e) {
            flash('error', 'Migration failed: ' . $e->getMessage());
        }
        redirect('/settings/system');
    }

    /** Create a database backup (recorded in the backups table). */
    public function backup(): never
    {
        try {
            $id = BackupService::create('manual', null, null, 'database', \App\Core\Auth::user()['email'] ?? 'admin');
            audit('system.backup', 'backup', $id);
            flash('success', 'Backup created. See Backups for download and remote status.');
        } catch (\Throwable $e) {
            flash('error', 'Backup failed: ' . $e->getMessage());
        }
        redirect('/settings/system');
    }
}
