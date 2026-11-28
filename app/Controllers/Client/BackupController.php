<?php

declare(strict_types=1);

namespace App\Controllers\Client;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Services\BackupService;

final class BackupController extends Controller
{
    public function index(): string
    {
        $backups = db()->fetchAll(
            "SELECT b.*, s.domain AS service_domain FROM backups b
             LEFT JOIN services s ON s.id = b.service_id
             WHERE b.customer_id = ? AND b.type = 'service' AND b.status = 'completed'
             ORDER BY b.id DESC LIMIT 100",
            [Auth::customerId()]
        );
        $services = db()->fetchAll(
            "SELECT id, domain, type FROM services WHERE customer_id = ? AND status NOT IN ('terminated','cancelled') ORDER BY domain",
            [Auth::customerId()]
        );
        return $this->view('client.backups.index', [
            'title' => 'Backups',
            'backups' => $backups,
            'services' => $services,
        ]);
    }

    /** Create a data export for one of the client's own services. */
    public function create(): never
    {
        $serviceId = (int) \App\Core\Request::input('service_id', 0);
        $owned = db()->fetchColumn('SELECT COUNT(*) FROM services WHERE id = ? AND customer_id = ?', [$serviceId, Auth::customerId()]);
        if (!$owned) {
            flash('error', 'Service not found.');
            redirect('/client/backups');
        }
        try {
            $id = BackupService::createServiceExport($serviceId, Auth::customerId(), 'client-export');
            audit('client.backup_created', 'backup', $id, ['service_id' => $serviceId]);
            flash('success', 'Your data export is ready — download it below.');
        } catch (\Throwable $e) {
            flash('error', 'Export failed: ' . $e->getMessage());
        }
        redirect('/client/backups');
    }

    /** Step-by-step guide for moving a site/app to Vercel, Netlify, etc. */
    public function guide(): string
    {
        return $this->view('client.backups.guide', [
            'title' => 'Migrate out',
            'services' => db()->fetchAll(
                "SELECT s.id, s.domain, s.type, p.name AS plan_name FROM services s JOIN hosting_plans p ON p.id = s.plan_id
                 WHERE s.customer_id = ? AND s.status = 'active' ORDER BY s.domain",
                [(int) Auth::customerId()]
            ),
        ]);
    }

    public function download(int $id): never
    {
        BackupService::download($id, Auth::customerId());
    }
}
