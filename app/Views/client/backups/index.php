<?= view('components.heading', [
    'title' => 'Backups',
    'subtitle' => 'Download a copy of your hosting data anytime',
    'actions' => '<a class="btn ghost" href="' . url('/client/migrate') . '">Migrate out guide</a>',
], null) ?>

<div class="card">
  <div class="card-head"><h3>Create a data export</h3></div>
  <p class="small muted">Exports include your service details, invoices, payments and domain information as a JSON file. Choose a service:</p>
  <form method="post" action="<?= url('/client/backups') ?>" class="inline-form">
    <?= csrf_field() ?>
    <select name="service_id" required>
      <option value="">Select a service…</option>
      <?php foreach ($services as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['domain']) ?> (<?= e(['web' => 'Web', 'nodejs' => 'Node.js', 'vps' => 'VPS', 'email' => 'Email'][$s['type']] ?? $s['type']) ?>)</option><?php endforeach; ?>
    </select>
    <button type="submit" class="btn primary">Create export</button>
  </form>
  <?php if (!$services): ?><div class="empty">You have no active services to export.</div><?php endif; ?>
</div>

<div class="card">
  <div class="card-head"><h3>Your exports</h3></div>
  <?php if (!$backups): ?><div class="empty">No exports yet. Create one above.</div><?php else: ?>
  <div class="table-scroll"><table>
    <thead><tr><th>Created</th><th>Service</th><th>Label</th><th>Size</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($backups as $b): ?>
      <tr>
        <td><small><?= datetime_fmt($b['created_at']) ?></small></td>
        <td><?= e($b['service_domain'] ?: '—') ?></td>
        <td class="wrap"><?= e($b['label']) ?></td>
        <td class="text-right"><?= $b['size_bytes'] ? e(number_format($b['size_bytes'] / 1024, 1)) . ' KB' : '—' ?></td>
        <td class="text-right"><a class="btn small primary" href="<?= url('/client/backups/' . $b['id'] . '/download') ?>">Download</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
  <p class="help">Exports are generated on demand and contain only your own account data. For full server-level backups, contact support.</p>
</div>
