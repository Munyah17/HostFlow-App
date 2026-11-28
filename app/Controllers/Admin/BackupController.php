<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Request;
use App\Services\BackupService;
use App\Services\Settings;
use App\Services\Storage\S3Client;

final class BackupController extends Controller
{
    public function index(): string
    {
        $type = (string) Request::query('type', '');
        $where = ['1=1'];
        $params = [];
        if (in_array($type, ['database', 'service'], true)) {
            $where[] = 'type = ?';
            $params[] = $type;
        }
        $backups = db()->fetchAll(
            'SELECT b.*, c.full_name AS customer_name, c.business_name AS customer_business, s.domain AS service_domain
             FROM backups b
             LEFT JOIN customers c ON c.id = b.customer_id
             LEFT JOIN services s ON s.id = b.service_id
             WHERE ' . implode(' AND ', $where) . ' ORDER BY b.id DESC LIMIT 200',
            $params
        );
        return $this->view('admin.backups.index', [
            'title' => 'Backups',
            'backups' => $backups,
            'type' => $type,
            'scheduleEnabled' => Settings::bool('backup_schedule_enabled'),
            'scheduleFrequency' => (string) Settings::get('backup_schedule_frequency', 'daily'),
            'retention' => Settings::int('backup_retention_count') ?: 15,
            'remoteEnabled' => S3Client::isConfigured(),
            'remoteConfigured' => Settings::bool('backup_remote_enabled'),
        ]);
    }

    /** Create a full database backup now (runs inline; may take a while on large DBs). */
    public function create(): never
    {
        try {
            $id = BackupService::create('manual-' . Auth::id(), null, null, 'database', Auth::user()['email'] ?? 'admin');
            audit('backup.created', 'backup', $id, ['type' => 'database']);
            flash('success', 'Database backup created.');
        } catch (\Throwable $e) {
            flash('error', 'Backup failed: ' . $e->getMessage());
        }
        redirect('/backups');
    }

    public function download(int $id): never
    {
        BackupService::download($id);
    }

    public function delete(int $id): never
    {
        $b = db()->fetch('SELECT * FROM backups WHERE id = ?', [$id]);
        if (!$b) {
            abort(404);
        }
        BackupService::delete($id);
        audit('backup.deleted', 'backup', $id, ['type' => $b['type'], 'label' => $b['label']]);
        flash('success', 'Backup deleted.');
        redirect('/backups');
    }
}
