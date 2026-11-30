<?php
$actions = '<form method="post" action="' . url('/integrations/licenses/test') . '" class="inline">' . csrf_field() . '<button class="btn ghost" type="submit">Test connection</button></form>'
    . '<a class="btn ghost" href="' . url('/settings/manage2') . '">Credentials</a>'
    . '<a class="btn ghost" href="' . url('/integrations') . '">Servers</a>';
?>
<?= view('components.heading', [
    'title' => 'cPanel licenses',
    'subtitle' => 'Manage2 API — list, look up, reactivate and expire licenses',
    'actions' => $actions,
], null) ?>

<?php if ($error): ?>
  <div class="card"><p><?= e($error) ?></p>
    <?php if (!$configured): ?><p><a href="<?= url('/settings/manage2') ?>">Configure Manage2 credentials</a>. The HostFlow server’s public IP must be on Manage2 → Dashboard → Security → Add an Access IP.</p><?php endif; ?>
  </div>
<?php endif; ?>

<div class="card">
  <div class="card-head"><h3>Look up by IP</h3></div>
  <form method="post" action="<?= url('/integrations/licenses/lookup') ?>" class="filters">
    <?= csrf_field() ?>
    <input type="text" name="ip" placeholder="192.0.2.10" required>
    <button class="btn primary" type="submit">Lookup</button>
  </form>
</div>

<div class="card">
  <div class="card-head">
    <h3><?= $expired ? 'Expired licenses' : 'Active licenses' ?></h3>
    <div class="actions">
      <?php if ($expired): ?>
        <a class="btn small ghost" href="<?= url('/integrations/licenses') ?>">Show active</a>
      <?php else: ?>
        <a class="btn small ghost" href="<?= url('/integrations/licenses?expired=1') ?>">Show expired</a>
      <?php endif; ?>
    </div>
  </div>
  <?php if (!$licenses): ?>
    <div class="empty">No licenses returned.</div>
  <?php else: ?>
  <div class="table-scroll"><table>
    <thead><tr><th>ID</th><th>IP</th><th>Hostname</th><th>Package</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($licenses as $lic):
        $id = (string) ($lic['licenseid'] ?? '');
        $st = (int) ($lic['status'] ?? 0);
        $stLabel = $st === 1 ? 'active' : ($st === 2 ? 'expired' : ($st === 4 ? 'suspended' : (string) $st));
    ?>
      <tr>
        <td class="mono"><?= e($id) ?></td>
        <td class="mono"><?= e((string) ($lic['ip'] ?? '')) ?></td>
        <td><?= e((string) ($lic['hostname'] ?? '')) ?></td>
        <td><?= e((string) ($lic['package_name'] ?? $lic['packageid'] ?? '')) ?></td>
        <td><?= badge($stLabel) ?></td>
        <td class="text-right">
          <div class="actions end">
            <?php if ($expired): ?>
              <form method="post" action="<?= url('/integrations/licenses/reactivate') ?>" class="inline" data-confirm="Reactivate license <?= e($id) ?>? This bills Manage2." data-confirm-style="primary">
                <?= csrf_field() ?>
                <input type="hidden" name="liscid" value="<?= e($id) ?>">
                <button class="btn small ghost" type="submit">Reactivate</button>
              </form>
            <?php else: ?>
              <form method="post" action="<?= url('/integrations/licenses/expire') ?>" class="inline" data-confirm="Expire license <?= e($id) ?> on <?= e((string) ($lic['ip'] ?? '')) ?>? This deactivates the cPanel license.">
                <?= csrf_field() ?>
                <input type="hidden" name="liscid" value="<?= e($id) ?>">
                <input type="hidden" name="reason" value="Normal Cancellation - No Security Risk">
                <button class="btn small ghost" type="submit">Expire</button>
              </form>
            <?php endif; ?>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<?php if ($packages): ?>
<div class="card">
  <div class="card-head"><h3>Packages</h3></div>
  <div class="table-scroll"><table>
    <thead><tr><th>ID</th><th>Name</th><th>Product</th><th>Host</th></tr></thead>
    <tbody>
    <?php foreach ($packages as $pkg): ?>
      <tr>
        <td class="mono"><?= e((string) ($pkg['packageid'] ?? $pkg['id'] ?? '')) ?></td>
        <td><?= e((string) ($pkg['name'] ?? '')) ?></td>
        <td><?= e((string) ($pkg['product_name'] ?? '')) ?></td>
        <td><?= e((string) ($pkg['host_type'] ?? '')) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php endif; ?>
