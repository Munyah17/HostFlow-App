<?php

declare(strict_types=1);

namespace App\Services\Queue;

use App\Core\Logger;

/**
 * Database-backed job queue processed by bin/worker.php.
 *
 * Jobs are claimed with SELECT ... FOR UPDATE SKIP LOCKED so multiple workers
 * can run safely in parallel. Failed jobs are retried with exponential backoff
 * until max_attempts is reached, then marked failed.
 */
final class JobQueue
{
    /** @var array<string, callable> */
    private static array $handlers = [];

    public static function register(string $type, callable $handler): void
    {
        self::$handlers[$type] = $handler;
    }

    public static function hasHandler(string $type): bool
    {
        return isset(self::$handlers[$type]);
    }

    public static function enqueue(string $type, array $payload = [], string $queue = 'default', ?int $delaySeconds = null, int $maxAttempts = 3): int
    {
        return db()->insert('jobs', [
            'queue' => $queue,
            'type' => $type,
            'payload' => $payload ? json_encode($payload) : null,
            'status' => 'queued',
            'attempts' => 0,
            'max_attempts' => max(1, $maxAttempts),
            'run_at' => date('Y-m-d H:i:s', time() + max(0, $delaySeconds ?? 0)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Atomically claim up to $limit due jobs for this worker.
     * Returns rows with decoded payload.
     */
    public static function claim(int $limit = 1, string $workerId = 'worker'): array
    {
        $limit = max(1, min(50, $limit));
        return db()->transaction(function ($db) use ($limit, $workerId) {
            $rows = $db->fetchAll(
                "SELECT * FROM jobs WHERE status = 'queued' AND run_at <= NOW()
                 ORDER BY id LIMIT {$limit} FOR UPDATE SKIP LOCKED"
            );
            if (!$rows) {
                return [];
            }
            $ids = array_map(fn ($r) => (int) $r['id'], $rows);
            $db->query(
                "UPDATE jobs SET status = 'processing', locked_at = NOW(), locked_by = ?, attempts = attempts + 1, updated_at = NOW() WHERE id IN (" . implode(',', $ids) . ')',
                [$workerId]
            );
            foreach ($rows as &$row) {
                $row['status'] = 'processing';
                $row['payload'] = $row['payload'] ? (json_decode($row['payload'], true) ?: []) : [];
            }
            return $rows;
        });
    }

    public static function complete(int $id): void
    {
        $job = db()->fetch('SELECT type FROM jobs WHERE id = ?', [$id]);
        db()->update('jobs', ['status' => 'completed', 'locked_at' => null, 'locked_by' => null, 'last_error' => null, 'updated_at' => now()], 'id = :id', ['id' => $id]);
        \App\Services\SystemEventLogger::record('queue', 'queue.job_completed', 'success', [
            'entity_type' => 'job',
            'entity_id' => $id,
            'details' => ['type' => $job['type'] ?? null],
        ]);
    }

    /** Mark failed; re-queue with backoff if attempts remain. */
    public static function fail(int $id, string $error): void
    {
        $job = db()->fetch('SELECT type, attempts, max_attempts FROM jobs WHERE id = ?', [$id]);
        if (!$job) {
            return;
        }
        $attempts = (int) $job['attempts'];
        $max = (int) $job['max_attempts'];
        if ($attempts < $max) {
            $delay = min(3600, 30 * (2 ** ($attempts - 1))); // 30s, 60s, 120s, ...
            db()->update('jobs', [
                'status' => 'queued',
                'run_at' => date('Y-m-d H:i:s', time() + $delay),
                'locked_at' => null,
                'locked_by' => null,
                'last_error' => mb_substr($error, 0, 1000),
                'updated_at' => now(),
            ], 'id = :id', ['id' => $id]);
        } else {
            db()->update('jobs', [
                'status' => 'failed',
                'locked_at' => null,
                'locked_by' => null,
                'last_error' => mb_substr($error, 0, 1000),
                'updated_at' => now(),
            ], 'id = :id', ['id' => $id]);
            Logger::error('Job permanently failed', ['id' => $id, 'error' => $error], 'queue');
        }
        \App\Services\SystemEventLogger::record('queue', $attempts < $max ? 'queue.job_retry_scheduled' : 'queue.job_failed', $attempts < $max ? 'warning' : 'failed', [
            'entity_type' => 'job',
            'entity_id' => $id,
            'details' => ['type' => $job['type'] ?? null, 'attempt' => $attempts, 'max_attempts' => $max, 'error' => $error],
        ]);
    }

    /** Re-queue a failed job (admin "retry" action). */
    public static function retry(int $id): void
    {
        db()->update('jobs', ['status' => 'queued', 'attempts' => 0, 'run_at' => now(), 'last_error' => null, 'updated_at' => now()], "id = :id AND status = 'failed'", ['id' => $id]);
    }

    /** Process up to $limit jobs. Returns [processed, failed]. */
    public static function process(int $limit = 5, string $workerId = 'worker'): array
    {
        $processed = $failed = 0;
        foreach (self::claim($limit, $workerId) as $job) {
            $handler = self::$handlers[$job['type']] ?? null;
            if (!$handler) {
                self::fail((int) $job['id'], "No handler registered for job type '{$job['type']}'.");
                $failed++;
                continue;
            }
            try {
                $handler($job);
                self::complete((int) $job['id']);
                $processed++;
            } catch (\Throwable $e) {
                self::fail((int) $job['id'], $e->getMessage());
                $failed++;
                Logger::error('Job failed', ['id' => $job['id'], 'type' => $job['type'], 'error' => $e->getMessage()], 'queue');
            }
        }
        return [$processed, $failed];
    }

    public static function stats(): array
    {
        return [
            'queued' => (int) db()->fetchColumn("SELECT COUNT(*) FROM jobs WHERE status = 'queued'"),
            'processing' => (int) db()->fetchColumn("SELECT COUNT(*) FROM jobs WHERE status = 'processing'"),
            'failed' => (int) db()->fetchColumn("SELECT COUNT(*) FROM jobs WHERE status = 'failed'"),
            'completed_24h' => (int) db()->fetchColumn("SELECT COUNT(*) FROM jobs WHERE status = 'completed' AND updated_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)"),
        ];
    }
}
