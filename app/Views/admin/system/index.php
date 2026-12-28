<?= view('components.heading', [
    'title' => 'System & updates',
    'subtitle' => 'HostFlow v' . $version . ' · PHP ' . $php,
    'actions' => '<a class="btn ghost" href="' . url('/system-health') . '">System Health</a><a class="btn ghost" href="' . url('/settings') . '">Settings</a>',
], null) ?>

<div class="stats three">
  <div class="stat"><span>Current version</span><strong><?= e($version) ?></strong><small><?= $upgradedFrom ? 'Upgraded from ' . e($upgradedFrom) : 'Fresh install' ?></small></div>
  <div class="stat"><span>Pending migrations</span><strong><?= count($pending) ?></strong><small><?= $pending ? 'Update needed' : 'Database up to date' ?></small></div>
  <div class="stat"><span>Backups</span><strong><?= count($backups) ?></strong><small>Kept in storage/backups</small></div>
</div>

<div class="columns">
  <div class="card">
    <div class="card-head"><h3>Database migrations</h3></div>
    <div class="events">
      <?php if (!$pending): ?>
        <div><b>Database schema is in sync</b><small>No pending migrations. You can still run a sync check below.</small></div>
      <?php else: ?>
        <?php foreach ($pending as $m): ?><div><b class="mono"><?= e($m) ?></b><small>Pending</small></div><?php endforeach; ?>
      <?php endif; ?>
    </div>
    <div class="form-actions">
      <form method="post" action="<?= url('/settings/system/migrate') ?>" data-confirm="<?= $pending ? 'Apply ' . count($pending) . ' pending migration(s)? A backup is created first.' : 'Check database sync now? A backup is created first if migrations are needed.' ?>" data-confirm-style="primary"><?= csrf_field() ?><button class="btn primary"><?= $pending ? 'Run migrations' : 'Sync database' ?></button></form>
    </div>

    <h4>Update history</h4>
    <?php if (!$history): ?><div class="empty">No updates recorded.</div><?php else: ?>
    <div class="table-scroll"><table>
      <thead><tr><th>When</th><th>Version</th><th>Result</th><th>Message</th></tr></thead>
      <tbody>
      <?php foreach ($history as $h): ?>
        <tr><td><small><?= datetime_fmt($h['created_at']) ?></small></td><td><?= e(($h['from_version'] ?: 'install') . ' → ' . $h['to_version']) ?></td><td><?= badge($h['status']) ?></td><td class="wrap"><small><?= e(str_limit($h['message'], 100)) ?></small></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>

    <h4>Deployment sync</h4>
    <p class="small">GitHub Actions deploys pushed code as one release archive, then the deploy hook extracts it and runs database migrations automatically.</p>
    <p class="small"><?= badge('success', 'Archive deployment enabled') ?> <span class="muted">One-time deploy tokens are uploaded with each release<?= $deployHookConfigured ? '; static fallback token is configured' : '' ?>. Manual sync: GitHub → Actions → Deploy to cPanel → Run workflow.</span></p>
  </div>

  <div class="card">
    <div class="card-head"><h3>Backups</h3>
      <form method="post" action="<?= url('/settings/system/backup') ?>" class="inline" data-confirm="Create a database backup now?" data-confirm-style="primary"><?= csrf_field() ?><button class="btn small ghost">New backup</button></form>
    </div>
    <?php if (!$backups): ?><div class="empty">No backups yet.</div><?php else: ?>
    <div class="events">
      <?php foreach ($backups as $b): ?><div><b class="mono"><?= e($b['name']) ?></b><small><?= e(date('d M Y, H:i', (int) $b['time'])) ?> · <?= e(number_format($b['size'] / 1024, 0)) ?> KB</small></div><?php endforeach; ?>
    </div>
    <?php endif; ?>
    <p class="help"><a href="<?= url('/backups') ?>">Open the backup manager</a> for downloads, remote copies, retention and service exports.</p>

    <h4>Automation</h4>
    <p class="small">Schedule HostFlow automation in cPanel → Cron Jobs, every 5 minutes:</p>
    <p class="mono small code-block">*/5 * * * * php -q <?= e(BASE_PATH . '/cron/run.php') ?></p>
    <p class="small muted">Or run the always-on worker (Fly.io / VPS): <span class="mono">php bin/worker.php</span> — see docs/WORKER.md. The <a href="<?= url('/queue') ?>">job queue</a> shows what it is doing.</p>
  </div>
</div>
