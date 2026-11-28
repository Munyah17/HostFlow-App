<?php

declare(strict_types=1);

// Background worker — processes the jobs queue and schedules recurring work.
//
// Run on any always-on host (Fly.io, Railway, VPS, Docker):
//   php bin/worker.php            # foreground daemon
//   php bin/worker.php --once     # process due jobs once and exit (for cron fallback)
//   php bin/worker.php --max-jobs=50
//
// Fly.io: see Dockerfile + fly.toml at the repo root (worker process group).
// Generic: systemd unit example in docs/WORKER.md.

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/bootstrap.php';

use App\Services\Queue\JobHandlers;
use App\Services\Queue\JobQueue;

if (!hostflow_installed()) {
    fwrite(STDERR, "HostFlow is not installed.\n");
    exit(1);
}

$once = in_array('--once', $argv ?? [], true);
$maxJobs = 5;
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--max-jobs=')) {
        $maxJobs = max(1, (int) substr($arg, 11));
    }
}

// Single instance per host via file lock.
$lockFile = BASE_PATH . '/storage/cache/worker.lock';
@mkdir(dirname($lockFile), 0775, true);
$lock = fopen($lockFile, 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "Another worker is already running.\n");
    exit(0);
}

JobHandlers::register();

$workerId = 'worker-' . gethostname() . '-' . getmypid();
$running = true;
if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGTERM, function () use (&$running) { $running = false; });
    pcntl_signal(SIGINT, function () use (&$running) { $running = false; });
}

@set_time_limit(0);

$lastSchedule = 0;
echo "[{$workerId}] worker started" . ($once ? ' (single pass)' : '') . "\n";

while ($running) {
    try {
        // Scheduler tick at most once per 30s.
        if (time() - $lastSchedule >= 30) {
            JobHandlers::schedule();
            $lastSchedule = time();
        }
        [$processed, $failed] = JobQueue::process($maxJobs, $workerId);
        if ($processed || $failed) {
            echo "[{$workerId}] processed={$processed} failed={$failed}\n";
        }
        if ($once) {
            break;
        }
        if ($processed === 0 && $failed === 0) {
            sleep(5); // idle backoff
        } else {
            usleep(200000); // 0.2s between busy batches
        }
    } catch (\Throwable $e) {
        fwrite(STDERR, "[{$workerId}] loop error: " . $e->getMessage() . "\n");
        sleep(10);
    }
}

flock($lock, LOCK_UN);
fclose($lock);
echo "[{$workerId}] worker stopped\n";
exit(0);
