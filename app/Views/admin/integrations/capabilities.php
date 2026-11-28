<?php
$statusBadge = fn (string $s): string => match ($s) {
    'yes' => badge('active', 'Available'),
    'no' => badge('cancelled', 'Not available'),
    default => badge('pending', 'Unknown'),
};
?>
<?= view('components.heading', [
    'title' => $provider['name'] . ' · capabilities',
    'subtitle' => $provider['hostname'] . ':' . (int) $provider['port'] . ' — what this server can host',
    'actions' => '<a class="btn ghost" href="' . url('/integrations') . '">Back to integrations</a>',
], null) ?>

<?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>

<?php if ($caps): ?>
<div class="card">
  <div class="card-head"><h3>Detected capabilities</h3><small class="muted">Scanned just now</small></div>
  <div class="table-scroll"><table>
    <thead><tr><th>Capability</th><th>Status</th><th>Details</th></tr></thead>
    <tbody>
    <?php foreach ($caps as $cap): ?>
      <tr>
        <td><b><?= e($cap['label']) ?></b></td>
        <td><?= $statusBadge($cap['status']) ?></td>
        <td class="wrap"><small><?= e($cap['detail']) ?></small></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>

<div class="card">
  <div class="card-head"><h3>What you can sell on this server</h3></div>
  <div class="table-scroll"><table>
    <thead><tr><th>Product</th><th>Fit</th><th>Notes</th></tr></thead>
    <tbody>
    <?php foreach ($fit as $key => $f): ?>
      <tr>
        <td><b><?= e($f['label']) ?></b></td>
        <td><?= $f['ok'] ? badge('active', 'Yes') : badge('cancelled', 'No') ?></td>
        <td class="wrap"><small><?= e($f['note']) ?></small></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="help">"Unknown" means the probe was inconclusive (WHM ACLs or CloudLinux variants differ per host) — verify in cPanel → Software before selling that product type.</p>
</div>
<?php else: ?>
<div class="card"><div class="empty">Scan failed — check the connection test first.</div></div>
<?php endif; ?>
