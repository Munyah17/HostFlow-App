<?= view('components.heading', [
    'title' => 'Job Queue',
    'subtitle' => 'Background jobs processed by the worker (Fly.io / VPS / cron)',
    'actions' => '<form method="post" action="' . url('/queue/run-automation') . '" class="inline" data-confirm="Queue an automation run now?" data-confirm-style="primary">' . csrf_field() . '<button class="btn primary">Run automation now</button></form>',
], null) ?>

<div class="stats four">
  <div class="stat"><span>Queued</span><strong><?= (int) $stats['queued'] ?></strong><small>Waiting for the worker</small></div>
  <div class="stat"><span>Processing</span><strong><?= (int) $stats['processing'] ?></strong><small>Running right now</small></div>
  <div class="stat"><span>Failed</span><strong><?= (int) $stats['failed'] ?></strong><small>Needs attention</small></div>
  <div class="stat"><span>Completed (24h)</span><strong><?= (int) $stats['completed_24h'] ?></strong><small>Automation every <?= (int) $automationInterval ?> min</small></div>
</div>

<?php if ($stats['queued'] > 0 && $stats['processing'] === 0): ?>
  <div class="alert warning"><b>Jobs are queued but nothing is processing them.</b> Start the worker: <span class="mono">php bin/worker.php</span> (Fly.io, VPS, or cron <span class="mono">--once</span>). See <?= e($workerDoc) ?>.</div>
<?php endif; ?>

<div class="card">
  <div class="card-head"><h3>Jobs</h3>
    <form method="get" action="<?= url('/queue') ?>" class="inline">
      <select name="status" data-autosubmit>
        <option value="">All statuses</option>
        <?php foreach (['queued', 'processing', 'completed', 'failed'] as $st): ?><option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option><?php endforeach; ?>
      </select>
    </form>
  </div>
  <?php if (!$jobs): ?><div class="empty">No jobs found.</div><?php else: ?>
  <div class="table-scroll"><table>
    <thead><tr><th>ID</th><th>Type</th><th>Status</th><th>Attempts</th><th>Scheduled</th><th>Last error</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($jobs as $j): ?>
      <tr>
        <td class="mono">#<?= (int) $j['id'] ?></td>
        <td><?= e($j['type']) ?><br><small class="muted"><?= e($j['queue']) ?></small></td>
        <td><?= badge($j['status']) ?></td>
        <td><?= (int) $j['attempts'] ?>/<?= (int) $j['max_attempts'] ?></td>
        <td><small><?= datetime_fmt($j['run_at']) ?></small></td>
        <td class="wrap"><small class="muted"><?= e(str_limit($j['last_error'] ?? '', 80)) ?></small></td>
        <td class="text-right">
          <?php if ($j['status'] === 'failed'): ?>
            <form method="post" action="<?= url('/queue/' . $j['id'] . '/retry') ?>" class="inline"><?= csrf_field() ?><button class="btn small ghost">Retry</button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
  <p class="help">Jobs are created by the scheduler (automation, backups) and processed by <span class="mono">bin/worker.php</span>. Failed jobs retry automatically with backoff until max attempts, then stay here for manual retry.</p>
</div>
