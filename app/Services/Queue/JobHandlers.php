<?php

declare(strict_types=1);

namespace App\Services\Queue;

use App\Core\Logger;
use App\Services\AutomationService;
use App\Services\BackupService;
use App\Services\DomainService;
use App\Services\Notifications\NotificationService;
use App\Services\Settings;

/**
 * Registers all job handlers. Called by bin/worker.php (and tests).
 */
final class JobHandlers
{
    public static function register(): void
    {
        JobQueue::register('automation.run', function (array $job) {
            $only = $job['payload']['tasks'] ?? null;
            $result = AutomationService::run(is_array($only) ? $only : null);
            if ($result === null) {
                throw new \RuntimeException('Another automation run is already in progress.');
            }
            if ($result['status'] === 'failed') {
                throw new \RuntimeException('Automation run failed: ' . ($result['summary']['fatal'] ?? 'unknown'));
            }
        });

        JobQueue::register('backup.create', function (array $job) {
            $type = (string) ($job['payload']['type'] ?? 'database');
            $label = (string) ($job['payload']['label'] ?? 'scheduled');
            if ($type === 'service') {
                BackupService::createServiceExport((int) ($job['payload']['service_id'] ?? 0), (int) ($job['payload']['customer_id'] ?? 0), $label);
            } else {
                BackupService::createScheduled($label);
            }
        });

        JobQueue::register('domain.register', function (array $job) {
            $domainId = (int) ($job['payload']['domain_id'] ?? 0);
            try {
                DomainService::registerViaApi($domainId);
            } catch (\Throwable $e) {
                // On final failure, alert staff so the manual flow can take over.
                if ((int) $job['attempts'] >= (int) $job['max_attempts']) {
                    $d = db()->fetch('SELECT domain, customer_id FROM domains WHERE id = ?', [$domainId]);
                    if ($d) {
                        NotificationService::alertStaff('Domain registration failed — manual action needed', "{$d['domain']} (customer #{$d['customer_id']}) could not be registered via the registrar API after {$job['max_attempts']} attempts: {$e->getMessage()}", 'domain_register_failed:' . $domainId);
                    }
                }
                throw $e;
            }
        });

        JobQueue::register('domain.renew', function (array $job) {
            $domainId = (int) ($job['payload']['domain_id'] ?? 0);
            $periodEnd = $job['payload']['period_end'] ?? null;
            try {
                DomainService::renewViaApi($domainId, is_string($periodEnd) ? $periodEnd : null);
            } catch (\Throwable $e) {
                if ((int) $job['attempts'] >= (int) $job['max_attempts']) {
                    $d = db()->fetch('SELECT domain, customer_id FROM domains WHERE id = ?', [$domainId]);
                    if ($d) {
                        NotificationService::alertStaff('Domain renewal failed — manual action needed', "{$d['domain']} (customer #{$d['customer_id']}) could not be renewed via the registrar API after {$job['max_attempts']} attempts: {$e->getMessage()}", 'domain_renew_failed:' . $domainId . ':' . ($periodEnd ?? ''));
                    }
                }
                throw $e;
            }
        });
    }

    /**
     * Scheduler tick: enqueue due recurring jobs (automation, backups).
     * Called by the worker every loop iteration; cheap (two COUNT queries).
     */
    public static function schedule(): void
    {
        // Automation every N minutes (default 5) — same cadence as cPanel cron.
        $interval = max(1, Settings::int('automation_interval_minutes') ?: 5);
        $recent = (int) db()->fetchColumn("SELECT COUNT(*) FROM jobs WHERE type = 'automation.run' AND created_at > DATE_SUB(NOW(), INTERVAL {$interval} MINUTE)");
        if ($recent === 0) {
            JobQueue::enqueue('automation.run', [], 'default', null, 1);
        }

        // Scheduled database backups.
        if (Settings::bool('backup_schedule_enabled')) {
            $freq = (string) Settings::get('backup_schedule_frequency', 'daily');
            $intervalHours = ['hourly' => 1, 'daily' => 24, 'weekly' => 168][$freq] ?? 24;
            $recent = (int) db()->fetchColumn("SELECT COUNT(*) FROM backups WHERE type = 'database' AND created_at > DATE_SUB(NOW(), INTERVAL {$intervalHours} HOUR)");
            if ($recent === 0) {
                JobQueue::enqueue('backup.create', ['type' => 'database', 'label' => 'scheduled-' . $freq], 'backups', null, 1);
            }
        }
    }
}
