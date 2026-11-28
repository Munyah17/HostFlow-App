<?= view('components.heading', [
    'title' => 'Backups',
    'subtitle' => 'Database dumps and service data exports',
    'actions' => '<form method="post" action="' . url('/backups/create') . '" class="inline" data-confirm="Create a full database backup now?" data-confirm-style="primary">' . csrf_field() . '<button class="btn primary">New database backup</button></form>',
], null) ?>

<div class="stats three">
  <div class="stat"><span>Schedule</span><strong><?= $scheduleEnabled ? e(ucfirst($scheduleFrequency)) . ' backups' : 'Off' ?></strong><small><?= $scheduleEnabled ? 'Automatic via worker' : 'Enable in Settings → Backups' ?></small></div>
  <div class="stat"><span>Retention</span><strong><?= (int) $retention ?></strong><small>Most recent database backups kept</small></div>
  <div class="stat"><span>Remote storage</span><strong class="stat-badge"><?= $remoteConfigured ? badge('active', 'S3 enabled') : badge('muted', 'Not configured') ?></strong><small><?= $remoteEnabled ? 'Copies uploaded automatically' : 'Configure in Settings → Backups' ?></small></div>
</div>

<div class="card">
  <div class="card-head"><h3>All backups</h3>
    <form method="get" action="<?= url('/backups') ?>" class="inline">
      <select name="type" data-autosubmit>
        <option value="">All types</option>
        <option value="database" <?= $type === 'database' ? 'selected' : '' ?>>Database</option>
        <option value="service" <?= $type === 'service' ? 'selected' : '' ?>>Service exports</option>
      </select>
    </form>
  </div>
  <?php if (!$backups): ?><div class="empty">No backups yet. Create one above or enable the schedule.</div><?php else: ?>
  <div class="table-scroll"><table>
    <thead><tr><th>When</th><th>Type</th><th>Label</th><th>Customer / service</th><th>Size</th><th>Status</th><th>Remote</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($backups as $b): ?>
      <tr>
        <td><small><?= datetime_fmt($b['created_at']) ?></small></td>
        <td><?= badge($b['type'] === 'database' ? 'info' : 'pending', $b['type'] === 'database' ? 'Database' : 'Service') ?></td>
        <td class="wrap"><?= e($b['label']) ?><?= $b['error'] ? '<br><small class="muted">' . e(str_limit($b['error'], 80)) . '</small>' : '' ?></td>
        <td class="wrap"><small><?= e($b['customer_business'] ?: $b['customer_name'] ?: '—') ?><?= $b['service_domain'] ? '<br>' . e($b['service_domain']) : '' ?></small></td>
        <td class="text-right"><?= $b['size_bytes'] ? e(number_format($b['size_bytes'] / 1024, 0)) . ' KB' : '—' ?></td>
        <td><?= badge($b['status']) ?></td>
        <td><?= $b['remote_status'] === 'uploaded' ? badge('active', 'Uploaded') : ($b['remote_status'] === 'failed' ? badge('failed', 'Failed') : '<span class="muted">—</span>') ?></td>
        <td class="text-right">
          <?php if ($b['status'] === 'completed'): ?><a class="btn small ghost" href="<?= url('/backups/' . $b['id'] . '/download') ?>">Download</a><?php endif; ?>
          <form method="post" action="<?= url('/backups/' . $b['id'] . '/delete') ?>" class="inline" data-confirm="Delete this backup? This cannot be undone." data-confirm-style="danger"><?= csrf_field() ?><button class="btn small danger">Delete</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
  <p class="help">Database backups contain <b>all</b> customer data — keep them off-server (S3 remote copy or regular downloads). Restore with <span class="mono">php bin/restore.php storage/backups/&lt;file&gt;.sql.gz</span> (see docs).</p>
</div>
