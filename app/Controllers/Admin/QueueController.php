<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Services\Queue\JobQueue;
use App\Services\Settings;

final class QueueController extends Controller
{
    public function index(): string
    {
        $status = (string) Request::query('status', '');
        $where = ['1=1'];
        $params = [];
        if (in_array($status, ['queued', 'processing', 'completed', 'failed'], true)) {
            $where[] = 'status = ?';
            $params[] = $status;
        }
        $jobs = db()->fetchAll(
            'SELECT * FROM jobs WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT 200',
            $params
        );
        return $this->view('admin.queue.index', [
            'title' => 'Job Queue',
            'jobs' => $jobs,
            'status' => $status,
            'stats' => JobQueue::stats(),
            'automationInterval' => Settings::int('automation_interval_minutes') ?: 5,
            'workerDoc' => 'docs/WORKER.md',
        ]);
    }

    public function retry(int $id): never
    {
        JobQueue::retry($id);
        audit('queue.job_retried', 'job', $id);
        flash('success', 'Job re-queued.');
        redirect('/queue');
    }

    /** Enqueue an automation run on the worker (non-blocking). */
    public function runAutomation(): never
    {
        JobQueue::enqueue('automation.run', [], 'default', null, 1);
        audit('queue.automation_enqueued', 'system', null);
        flash('success', 'Automation run queued. The worker will pick it up within seconds.');
        redirect('/queue');
    }
}
