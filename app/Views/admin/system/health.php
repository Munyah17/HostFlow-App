<?php
$stats = $health['eventStats'] ?? null;
$overallLabel = match ($health['overall']) {
    'success' => 'Operational',
    'warning' => 'Attention needed',
    default => 'Degraded',
};
?>
<?= view('components.heading', [
    'title' => 'System Health',
    'subtitle' => 'Live application, automation, integration and audit-log health · checked ' . datetime_fmt($health['generatedAt']),
    'actions' => '<a class="btn ghost" href="' . url('/activity-log') . '">Open activity log</a><a class="btn ghost" href="' . url('/settings/system') . '">System & updates</a>',
], null) ?>

<div class="stats four">
  <div class="stat"><span>Overall status</span><strong class="stat-badge"><?= badge($health['overall'], $overallLabel) ?></strong><small><?= count($health['checks']) ?> health checks</small></div>
  <div class="stat"><span>Events · 24h</span><strong><?= $stats ? number_format((int) ($stats['total'] ?? 0)) : '—' ?></strong><small><?= $stats ? (int) ($stats['failed'] ?? 0) . ' failed · ' . (int) ($stats['warnings'] ?? 0) . ' warnings' : 'Migration required' ?></small></div>
  <div class="stat"><span>External API calls · 24h</span><strong><?= $stats ? number_format((int) ($stats['api_calls'] ?? 0)) : '—' ?></strong><small><?= $stats ? (int) ($stats['api_issues'] ?? 0) . ' with warnings or failures' : 'No data yet' ?></small></div>
  <div class="stat"><span>Active sessions · 24h</span><strong><?= $stats ? number_format((int) ($stats['sessions'] ?? 0)) : '—' ?></strong><small><?= $stats ? 'Average request ' . (int) ($stats['avg_ms'] ?? 0) . ' ms' : 'No data yet' ?></small></div>
</div>

<div class="columns">
  <div class="card">
    <div class="card-head"><h3>Health checks</h3><p>Core services and operational dependencies</p></div>
    <div class="table-scroll"><table>
      <thead><tr><th>Component</th><th>Status</th><th>Detail</th></tr></thead>
      <tbody>
      <?php foreach ($health['checks'] as $check): ?>
        <tr>
          <td><b><?= e($check['label']) ?></b></td>
          <td><?= badge($check['status']) ?></td>
          <td class="wrap"><small><?= e($check['detail']) ?></small></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>

    <?php if ($health['pendingMigrations']): ?>
      <div class="alert warning mt-14"><b>Database update required.</b><p>Apply <?= count($health['pendingMigrations']) ?> pending migration(s) from System & updates so the unified event log can store every field.</p></div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-head"><h3>Provider APIs</h3><p>Hosting and integration endpoint checks</p></div>
    <?php if (!$health['providers']): ?>
      <div class="empty">No hosting providers configured.</div>
    <?php else: ?>
      <div class="events">
        <?php foreach ($health['providers'] as $provider): ?>
          <div>
            <b><?= e($provider['name']) ?> <span class="muted">· <?= e($provider['type']) ?></span></b>
            <small>
              <?= badge(($provider['last_check_ok'] === null || (bool) $provider['last_check_ok']) ? 'success' : 'failed', $provider['last_check_ok'] === null ? 'Not checked' : ((bool) $provider['last_check_ok'] ? 'Reachable' : 'Failing')) ?>
              <?= e($provider['hostname']) ?> · checked <?= $provider['last_checked_at'] ? e(datetime_fmt($provider['last_checked_at'])) : 'never' ?>
              <?= $provider['last_check_message'] ? '<br>' . e(str_limit($provider['last_check_message'], 130)) : '' ?>
            </small>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <p class="help"><a href="<?= url('/integrations') ?>">Manage integrations</a> to test provider connectivity or sync accounts.</p>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <div><h3>Recent warnings and failures</h3><p>Latest significant events from the unified audit log</p></div>
    <a class="btn small ghost" href="<?= url('/activity-log', ['status' => 'failed']) ?>">View failures</a>
  </div>
  <?php if (!$health['incidents']): ?>
    <div class="empty">No warnings or failures recorded.</div>
  <?php else: ?>
    <div class="table-scroll"><table>
      <thead><tr><th>Time</th><th>Category</th><th>Event</th><th>Status</th><th>User/session</th><th>Details</th></tr></thead>
      <tbody>
      <?php foreach ($health['incidents'] as $event): ?>
        <tr>
          <td><small><?= datetime_fmt($event['created_at']) ?></small></td>
          <td><small><?= e(\App\Services\SystemEventLogger::CATEGORIES[$event['category']] ?? ucfirst((string) $event['category'])) ?></small></td>
          <td><span class="mono"><?= e($event['action']) ?></span><?php if ($event['method'] || $event['path']): ?><br><small class="muted mono"><?= e(trim(($event['method'] ?: '') . ' ' . ($event['path'] ?? ''))) ?><?= $event['status_code'] ? ' · HTTP ' . (int) $event['status_code'] : '' ?></small><?php endif; ?></td>
          <td><?= badge($event['status']) ?></td>
          <td><small><?= e($event['user_name'] ?: 'System') ?><?php if ($event['session_hash']): ?><br><span class="mono muted"><?= e(substr((string) $event['session_hash'], 0, 12)) ?>…</span><?php endif; ?></small></td>
          <td class="wrap"><small class="muted"><?= e(str_limit($event['details'] ?? '', 140)) ?></small></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</div>
