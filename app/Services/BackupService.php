<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use App\Services\Storage\S3Client;

/**
 * Managed backups: full database dumps (gzip SQL) and per-service data exports (JSON).
 * Every backup is recorded in the `backups` table, optionally copied to S3-compatible
 * remote storage, and pruned by retention settings. Plain-PHP dump — no mysqldump needed.
 */
final class BackupService
{
    public static function dir(): string
    {
        $dir = BASE_PATH . '/storage/backups';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        return $dir;
    }

    /**
     * Create a full database backup, record it, upload remotely, prune old ones.
     * Returns the backups table id.
     */
    public static function create(string $label = 'manual', ?int $customerId = null, ?int $serviceId = null, string $type = 'database', ?string $createdBy = null): int
    {
        $id = db()->insert('backups', [
            'type' => $type,
            'customer_id' => $customerId,
            'service_id' => $serviceId,
            'label' => mb_substr($label, 0, 190),
            'status' => 'running',
            'created_by' => $createdBy,
            'created_at' => now(),
        ]);
        try {
            $file = self::dumpDatabase($label);
            $size = filesize($file) ?: 0;
            db()->update('backups', [
                'file_path' => $file,
                'file_name' => basename($file),
                'size_bytes' => $size,
                'status' => 'completed',
                'finished_at' => now(),
            ], 'id = :id', ['id' => $id]);
            self::uploadRemote($id, $file);
            if ($type === 'database') {
                self::prune();
            }
            return $id;
        } catch (\Throwable $e) {
            db()->update('backups', ['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000), 'finished_at' => now()], 'id = :id', ['id' => $id]);
            Logger::error('Backup failed', ['id' => $id, 'error' => $e->getMessage()], 'backups');
            throw $e;
        }
    }

    /** Scheduled database backup (used by the worker job). */
    public static function createScheduled(string $label = 'scheduled'): int
    {
        return self::create($label, null, null, 'database', 'scheduler');
    }

    /**
     * Per-service data export (JSON): service, plan, invoices, domain, payments summary.
     * Downloadable by the owning customer from the client portal.
     */
    public static function createServiceExport(int $serviceId, int $customerId, string $label = 'service-export'): int
    {
        $service = db()->fetch('SELECT * FROM services WHERE id = ? AND customer_id = ?', [$serviceId, $customerId]);
        if (!$service) {
            throw new \InvalidArgumentException('Service not found.');
        }
        $id = db()->insert('backups', [
            'type' => 'service',
            'customer_id' => $customerId,
            'service_id' => $serviceId,
            'label' => mb_substr($label . ' — ' . $service['domain'], 0, 190),
            'status' => 'running',
            'created_by' => 'client',
            'created_at' => now(),
        ]);
        try {
            $plan = db()->fetch('SELECT * FROM hosting_plans WHERE id = ?', [$service['plan_id']]);
            $invoices = db()->fetchAll('SELECT * FROM invoices WHERE customer_id = ? ORDER BY id', [$customerId]);
            $items = db()->fetchAll('SELECT ii.* FROM invoice_items ii JOIN invoices i ON i.id = ii.invoice_id WHERE i.customer_id = ? ORDER BY ii.id', [$customerId]);
            $domain = db()->fetch('SELECT * FROM domains WHERE customer_id = ? AND (service_id = ? OR domain = ?) ORDER BY id DESC LIMIT 1', [$customerId, $serviceId, $service['domain']]);
            $payments = db()->fetchAll('SELECT id, reference, invoice_id, gateway, method, amount, currency, status, paid_at, created_at FROM payments WHERE customer_id = ? ORDER BY id', [$customerId]);
            $export = [
                'exported_at' => now(),
                'app' => 'HostFlow',
                'version' => app_version(),
                'service' => $service,
                'plan' => $plan,
                'invoices' => $invoices,
                'invoice_items' => $items,
                'domain' => $domain,
                'payments' => $payments,
            ];
            $file = self::dir() . '/export-' . $serviceId . '-' . date('Ymd-His') . '.json';
            file_put_contents($file, json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            @chmod($file, 0600);
            db()->update('backups', [
                'file_path' => $file,
                'file_name' => basename($file),
                'size_bytes' => filesize($file) ?: 0,
                'status' => 'completed',
                'finished_at' => now(),
            ], 'id = :id', ['id' => $id]);
            self::uploadRemote($id, $file);
            return $id;
        } catch (\Throwable $e) {
            db()->update('backups', ['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000), 'finished_at' => now()], 'id = :id', ['id' => $id]);
            Logger::error('Service export failed', ['id' => $id, 'error' => $e->getMessage()], 'backups');
            throw $e;
        }
    }

    /** Plain-PHP MySQL dump (gzip). Returns file path. */
    private static function dumpDatabase(string $label): string
    {
        $pdo = db()->pdo();
        $file = self::dir() . '/hostflow-' . preg_replace('/[^a-z0-9_-]/i', '', $label) . '-' . date('Ymd-His') . '.sql.gz';
        $gz = gzopen($file, 'wb6');
        if (!$gz) {
            throw new \RuntimeException('Cannot write backup file in storage/backups.');
        }
        gzwrite($gz, "-- HostFlow backup " . date('c') . " (v" . app_version() . ")\nSET FOREIGN_KEY_CHECKS=0;\nSET NAMES utf8mb4;\n\n");
        $tables = $pdo->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(\PDO::FETCH_NUM);
        foreach ($tables as [$table]) {
            $create = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(\PDO::FETCH_NUM)[1];
            gzwrite($gz, "DROP TABLE IF EXISTS `{$table}`;\n{$create};\n\n");
            $stmt = $pdo->query("SELECT * FROM `{$table}`", \PDO::FETCH_ASSOC);
            $batch = [];
            foreach ($stmt as $row) {
                $values = array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row));
                $batch[] = '(' . implode(',', $values) . ')';
                if (count($batch) >= 200) {
                    gzwrite($gz, "INSERT INTO `{$table}` VALUES\n" . implode(",\n", $batch) . ";\n");
                    $batch = [];
                }
            }
            if ($batch) {
                gzwrite($gz, "INSERT INTO `{$table}` VALUES\n" . implode(",\n", $batch) . ";\n");
            }
            gzwrite($gz, "\n");
        }
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
        gzclose($gz);
        @chmod($file, 0600);
        return $file;
    }

    /** Copy a backup file to remote S3-compatible storage (best effort). */
    private static function uploadRemote(int $id, string $file): void
    {
        if (!S3Client::isConfigured()) {
            return;
        }
        try {
            $key = (new S3Client())->putFile($file, 'backup-' . $id . '-' . basename($file));
            db()->update('backups', ['remote_status' => 'uploaded', 'remote_path' => $key], 'id = :id', ['id' => $id]);
        } catch (\Throwable $e) {
            db()->update('backups', ['remote_status' => 'failed'], 'id = :id', ['id' => $id]);
            Logger::error('Backup remote upload failed', ['id' => $id, 'error' => $e->getMessage()], 'backups');
        }
    }

    /** Keep the configured number of most recent database backups (default 15). */
    private static function prune(): void
    {
        $keep = max(1, Settings::int('backup_retention_count') ?: 15);
        $rows = db()->fetchAll("SELECT * FROM backups WHERE type = 'database' AND status = 'completed' ORDER BY id DESC");
        foreach (array_slice($rows, $keep) as $old) {
            self::delete((int) $old['id']);
        }
    }

    /** Delete a backup (file, remote object, row). */
    public static function delete(int $id): void
    {
        $b = db()->fetch('SELECT * FROM backups WHERE id = ?', [$id]);
        if (!$b) {
            return;
        }
        if ($b['file_path'] && is_file($b['file_path'])) {
            @unlink($b['file_path']);
        }
        if ($b['remote_status'] === 'uploaded' && $b['remote_path'] && S3Client::isConfigured()) {
            try {
                (new S3Client())->delete($b['remote_path']);
            } catch (\Throwable) {
                // remote cleanup is best effort
            }
        }
        db()->query('DELETE FROM backups WHERE id = ?', [$id]);
    }

    /** Stream a backup file to the browser. $customerId enforces ownership for service exports. */
    public static function download(int $id, ?int $customerId = null): never
    {
        $b = db()->fetch('SELECT * FROM backups WHERE id = ? AND status = \'completed\'', [$id]);
        if (!$b || !$b['file_path'] || !is_file($b['file_path'])) {
            abort(404);
        }
        if ($customerId !== null && (int) $b['customer_id'] !== $customerId) {
            abort(404);
        }
        $name = $b['file_name'] ?: basename($b['file_path']);
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize($b['file_path']));
        header('X-Content-Type-Options: nosniff');
        readfile($b['file_path']);
        exit;
    }

    /** Backwards-compatible list for the System page (file-based). */
    public static function list(): array
    {
        $files = glob(self::dir() . '/hostflow-*.sql.gz') ?: [];
        rsort($files);
        return array_map(fn ($f) => ['name' => basename($f), 'size' => filesize($f), 'time' => filemtime($f)], $files);
    }
}
