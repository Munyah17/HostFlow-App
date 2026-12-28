<?php

declare(strict_types=1);

namespace App\Services;

final class SystemHealthService
{
    public static function collect(): array
    {
        $checks = [];

        $dbStarted = microtime(true);
        try {
            db()->fetchColumn('SELECT 1');
            $latency = max(1, (int) round((microtime(true) - $dbStarted) * 1000));
            $checks[] = self::check('success', 'Database', 'Connected in ' . $latency . ' ms');
        } catch (\Throwable $e) {
            $checks[] = self::check('failed', 'Database', $e->getMessage());
        }

        $checks[] = version_compare(PHP_VERSION, '8.2', '>=')
            ? self::check('success', 'PHP runtime', 'PHP ' . PHP_VERSION)
            : self::check('failed', 'PHP runtime', 'PHP ' . PHP_VERSION . ' is below the required 8.2');

        try {
            $pending = UpdateService::pending();
            $checks[] = $pending
                ? self::check('warning', 'Database schema', count($pending) . ' pending migration(s)', ['pending' => $pending])
                : self::check('success', 'Database schema', 'All migrations are applied');
        } catch (\Throwable $e) {
            $pending = [];
            $checks[] = self::check('failed', 'Database schema', 'Could not inspect migrations: ' . $e->getMessage());
        }

        $checks[] = self::safeCheck('Automation cron', fn () => self::cronCheck());
        $checks[] = self::safeCheck('Job queue', fn () => self::queueCheck());
        $checks[] = self::safeCheck('Backups', fn () => self::backupCheck());
        $checks[] = self::safeCheck('Storage', fn () => self::storageCheck());
        try {
            [$providerCheck, $providers] = self::providerCheck();
        } catch (\Throwable $e) {
            [$providerCheck, $providers] = [self::check('failed', 'Provider APIs', 'Provider check failed: ' . $e->getMessage()), []];
        }
        $checks[] = $providerCheck;
        try {
            [$eventCheck, $eventStats, $incidents] = self::eventCheck();
        } catch (\Throwable $e) {
            [$eventCheck, $eventStats, $incidents] = [self::check('failed', 'Unified audit log', 'Audit-log check failed: ' . $e->getMessage()), null, []];
        }
        $checks[] = $eventCheck;

        $overall = 'success';
        foreach ($checks as $check) {
            if ($check['status'] === 'failed') {
                $overall = 'failed';
                break;
            }
            if ($check['status'] === 'warning') {
                $overall = 'warning';
            }
        }

        return [
            'overall' => $overall,
            'checks' => $checks,
            'providers' => $providers,
            'eventStats' => $eventStats,
            'incidents' => $incidents,
            'pendingMigrations' => $pending,
            'generatedAt' => now(),
        ];
    }

    private static function cronCheck(): array
    {
        if (!self::tableExists('cron_runs')) {
            return self::check('warning', 'Automation cron', 'cron_runs table is not available yet');
        }
        $last = db()->fetch('SELECT * FROM cron_runs ORDER BY id DESC LIMIT 1');
        if (!$last) {
            return self::check('warning', 'Automation cron', 'No automation run has been recorded');
        }
        $interval = max(5, Settings::int('automation_interval_minutes') ?: 5);
        $age = self::ageMinutes($last['started_at'] ?? null);
        $status = (string) ($last['status'] ?? '');
        if ($status === 'failed') {
            return self::check('failed', 'Automation cron', 'Last run failed ' . self::ageLabel($age), ['last' => $last]);
        }
        if ($status === 'completed_with_errors') {
            return self::check('warning', 'Automation cron', 'Last run completed with errors ' . self::ageLabel($age), ['last' => $last]);
        }
        if ($status === 'running' && $age !== null && $age > 30) {
            return self::check('warning', 'Automation cron', 'A run appears stuck (started ' . self::ageLabel($age) . ')', ['last' => $last]);
        }
        if ($age === null || $age > $interval * 3) {
            return self::check('warning', 'Automation cron', 'Last run was ' . self::ageLabel($age) . '; expected every ' . $interval . ' minutes', ['last' => $last]);
        }
        return self::check('success', 'Automation cron', 'Last run ' . self::ageLabel($age), ['last' => $last]);
    }

    private static function queueCheck(): array
    {
        if (!self::tableExists('jobs')) {
            return self::check('info', 'Job queue', 'Job queue table is not available');
        }
        $row = db()->fetch("SELECT COUNT(*) total, SUM(status = 'queued') queued, SUM(status = 'processing') processing, SUM(status = 'failed') failed, SUM(status = 'completed' AND updated_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)) completed_24h FROM jobs") ?: [];
        $failed = (int) ($row['failed'] ?? 0);
        $detail = 'Queued ' . (int) ($row['queued'] ?? 0) . ' · processing ' . (int) ($row['processing'] ?? 0) . ' · failed ' . $failed . ' · completed 24h ' . (int) ($row['completed_24h'] ?? 0);
        return self::check($failed > 0 ? 'warning' : 'success', 'Job queue', $detail, ['stats' => $row]);
    }

    private static function backupCheck(): array
    {
        if (!self::tableExists('backups')) {
            return self::check('warning', 'Backups', 'backups table is not available yet');
        }
        $last = db()->fetch("SELECT * FROM backups WHERE type = 'database' ORDER BY id DESC LIMIT 1");
        if (!$last) {
            return self::check('warning', 'Backups', 'No database backup has been created');
        }
        $age = self::ageMinutes($last['created_at'] ?? null);
        if (($last['status'] ?? '') === 'failed') {
            return self::check('failed', 'Backups', 'Last backup failed: ' . (string) ($last['error'] ?? 'unknown error'), ['last' => $last]);
        }
        if (($last['status'] ?? '') !== 'completed') {
            return self::check('warning', 'Backups', 'Last backup is ' . (string) ($last['status'] ?? 'unknown'), ['last' => $last]);
        }
        if ($age === null || $age > 10080) {
            return self::check('warning', 'Backups', 'Latest database backup is ' . self::ageLabel($age), ['last' => $last]);
        }
        return self::check('success', 'Backups', 'Latest database backup is ' . self::ageLabel($age), ['last' => $last]);
    }

    private static function storageCheck(): array
    {
        $required = ['storage/logs', 'storage/backups', 'storage/uploads', 'storage/cache'];
        $bad = [];
        foreach ($required as $path) {
            $full = BASE_PATH . '/' . $path;
            if (!is_dir($full) || !is_writable($full)) {
                $bad[] = $path;
            }
        }
        return $bad
            ? self::check('failed', 'Storage', 'Not writable: ' . implode(', ', $bad))
            : self::check('success', 'Storage', 'Log, backup, upload and cache directories are writable');
    }

    private static function providerCheck(): array
    {
        if (!self::tableExists('hosting_providers')) {
            return [self::check('info', 'Provider APIs', 'No provider table is available'), []];
        }
        $providers = db()->fetchAll('SELECT id, name, type, hostname, status, last_checked_at, last_check_ok, last_check_message, last_synced_at FROM hosting_providers ORDER BY name');
        $active = array_values(array_filter($providers, fn ($p) => ($p['status'] ?? '') === 'active'));
        $failing = array_values(array_filter($active, fn ($p) => $p['last_check_ok'] !== null && !(bool) $p['last_check_ok']));
        if (!$active) {
            return [self::check('info', 'Provider APIs', 'No active hosting providers configured'), $providers];
        }
        if ($failing) {
            return [self::check('warning', 'Provider APIs', count($failing) . ' of ' . count($active) . ' active provider(s) are failing checks'), $providers];
        }
        return [self::check('success', 'Provider APIs', count($active) . ' active provider(s)'), $providers];
    }

    private static function eventCheck(): array
    {
        if (!SystemEventLogger::schemaReady()) {
            return [self::check('warning', 'Unified audit log', 'Run pending migrations to enable full event logging'), null, []];
        }
        $stats = db()->fetch("SELECT COUNT(*) total, COALESCE(SUM(status = 'failed'), 0) failed, COALESCE(SUM(status = 'warning'), 0) warnings, COALESCE(SUM(category = 'api'), 0) api_calls, COALESCE(SUM(category = 'api' AND status IN ('warning','failed')), 0) api_issues, COUNT(DISTINCT session_hash) sessions, COALESCE(AVG(duration_ms), 0) avg_ms FROM audit_logs WHERE created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)") ?: [];
        $stats = array_map(fn ($v) => is_numeric($v) ? (int) $v : $v, $stats);
        $incidents = db()->fetchAll("SELECT a.*, u.name AS user_name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id WHERE a.status IN ('warning','failed') ORDER BY a.id DESC LIMIT 8");
        $failed = (int) ($stats['failed'] ?? 0);
        $detail = (int) ($stats['total'] ?? 0) . ' events, ' . $failed . ' failed, ' . (int) ($stats['warnings'] ?? 0) . ' warnings in the last 24 hours';
        return [self::check($failed > 0 ? 'warning' : 'success', 'Unified audit log', $detail), $stats, $incidents];
    }

    private static function safeCheck(string $label, callable $callback): array
    {
        try {
            return $callback();
        } catch (\Throwable $e) {
            return self::check('failed', $label, $label . ' check failed: ' . $e->getMessage());
        }
    }

    private static function tableExists(string $table): bool
    {
        try {
            return (int) db()->fetchColumn('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]) > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    private static function check(string $status, string $label, string $detail, array $meta = []): array
    {
        return ['status' => $status, 'label' => $label, 'detail' => $detail, 'meta' => $meta];
    }

    private static function ageMinutes(?string $datetime): ?int
    {
        if (!$datetime) {
            return null;
        }
        $ts = strtotime($datetime);
        return $ts ? max(0, (int) floor((time() - $ts) / 60)) : null;
    }

    private static function ageLabel(?int $minutes): string
    {
        if ($minutes === null) {
            return 'at an unknown time';
        }
        if ($minutes < 1) {
            return 'just now';
        }
        if ($minutes < 60) {
            return $minutes . ' minute' . ($minutes === 1 ? '' : 's') . ' ago';
        }
        $hours = intdiv($minutes, 60);
        if ($hours < 48) {
            return $hours . ' hour' . ($hours === 1 ? '' : 's') . ' ago';
        }
        $days = intdiv($hours, 24);
        return $days . ' day' . ($days === 1 ? '' : 's') . ' ago';
    }
}
