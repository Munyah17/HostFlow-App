<?php
$base = url('/accounts');
$sortLink = function (string $col, string $label) use ($sort, $dir, $provider, $q, $filter) {
    $nd = $sort === $col ? ($dir === 'asc' ? 'desc' : 'asc') : 'asc';
    $arrow = $sort === $col ? ($dir === 'asc' ? ' ▲' : ' ▼') : '';
    return '<a href="' . e(url('/accounts', ['provider_id' => $provider['id'] ?? 0, 'q' => $q, 'f' => $filter, 'sort' => $col, 'dir' => $nd])) . '">' . e($label) . $arrow . '</a>';
};
$fmtBytes = function (?int $bytes): string {
    if ($bytes === null) return '—';
    if ($bytes >= 1073741824) return round($bytes / 1073741824, 1) . ' GB';
    if ($bytes >= 1048576) return round($bytes / 1048576, 1) . ' MB';
    return round($bytes / 1024) . ' KB';
};
$act = fn (string $username, string $action) => url('/accounts/' . $provider['id'] . '/' . $username . '/' . $action);
?>
<?= view('components.heading', [
    'title' => 'Server accounts',
    'subtitle' => $provider ? 'cPanel accounts on ' . $provider['hostname'] . ' · managed through WHM API' : 'No cPanel provider configured',
    'actions' => $provider ? '<a class="btn ghost" href="' . url('/integrations/providers/' . $provider['id'] . '/accounts') . '">Link & import</a>' : '',
], null) ?>

<?php if (!$providers): ?>
  <div class="card"><div class="empty">No cPanel/WHM provider yet. <a href="<?= url('/integrations/providers/create') ?>">Add a hosting server</a> first.</div></div>
<?php elseif (!$provider): ?>
  <div class="card"><div class="empty">Select a provider.</div></div>
<?php else: ?>

<?php if (count($providers) > 1): ?>
<div class="card"><form class="filters" method="get" action="<?= e($base) ?>">
  <select name="provider_id" data-autosubmit>
    <?php foreach ($providers as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === (int) $provider['id'] ? 'selected' : '' ?>><?= e($p['name']) ?> (<?= e($p['hostname']) ?>)</option><?php endforeach; ?>
  </select>
</form></div>
<?php endif; ?>

<?php if ($error): ?>
  <div class="alert error"><b>Could not list accounts:</b> <?= e($error) ?>
    <p>Check the API token and <a href="<?= url('/integrations/providers/' . $provider['id'] . '/edit') ?>">provider settings</a>.</p>
  </div>
<?php else: ?>

<div class="card">
  <form class="filters" method="get" action="<?= e($base) ?>">
    <input type="hidden" name="provider_id" value="<?= (int) $provider['id'] ?>">
    <?php if ($sort !== 'domain' || $dir !== 'asc'): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><input type="hidden" name="dir" value="<?= e($dir) ?>"><?php endif; ?>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search domain, username, email, package or IP…">
    <select name="f" data-autosubmit>
      <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>All accounts</option>
      <option value="active" <?= $filter === 'active' ? 'selected' : '' ?>>Active only</option>
      <option value="suspended" <?= $filter === 'suspended' ? 'selected' : '' ?>>Suspended only</option>
    </select>
    <button class="btn ghost" type="submit">Search</button>
  </form>

  <?php if (!$accounts): ?>
    <div class="empty"><?= $q || $filter !== 'all' ? 'No accounts match.' : 'No accounts on this server.' ?></div>
  <?php else: ?>
  <div class="table-scroll"><table>
    <thead><tr>
      <th><?= $sortLink('domain', 'Domain') ?></th>
      <th><?= $sortLink('username', 'Username') ?></th>
      <th>Email</th>
      <th><?= $sortLink('package', 'Package') ?></th>
      <th>IP</th>
      <th class="text-right">Disk</th>
      <th class="text-right">BW</th>
      <th><?= $sortLink('created_at', 'Created') ?></th>
      <th>Status</th>
      <th>HostFlow</th>
      <th></th>
    </tr></thead>
    <tbody>
    <?php foreach ($accounts as $a):
      $u = (string) $a['username'];
      $l = $linked[strtolower($u)] ?? null;
      $b = $bw[strtolower($u)] ?? null;
    ?>
      <tr class="<?= !empty($a['suspended']) ? 'row-suspended' : '' ?>">
        <td class="wrap"><a href="http://<?= e($a['domain']) ?>/" target="_blank" rel="noopener"><?= e($a['domain']) ?></a><?php if (!empty($a['temporary'])): ?> <?= badge('muted', 'temp') ?><?php endif; ?><?php if (!empty($a['is_locked'])): ?> <?= badge('suspended', 'locked') ?><?php endif; ?></td>
        <td><span class="mono"><?= e($u) ?></span><?php if (!empty($a['noshell'])): ?> <small class="muted" title="No shell access">🔒</small><?php endif; ?></td>
        <td><small class="muted"><?= e(str_limit((string) ($a['email'] ?? ''), 28)) ?></small></td>
        <td><?= e($a['package']) ?></td>
        <td><small class="muted"><?= e($a['ip'] ?? '') ?></small></td>
        <td class="text-right"><small><?= isset($a['disk_used_mb']) ? e(number_format((float) $a['disk_used_mb'], 0)) . ' / ' . ($a['disk_limit_mb'] !== null ? e(number_format((float) $a['disk_limit_mb'], 0)) . ' MB' : '∞') : '—' ?></small></td>
        <td class="text-right"><small><?= $b ? e($fmtBytes($b['used_bytes'])) . ($b['limit_bytes'] ? ' / ' . e($fmtBytes($b['limit_bytes'])) : '') : '<span class="muted">—</span>' ?></small></td>
        <td><small class="muted"><?= e(date_fmt($a['created_at'] ?? null)) ?></small></td>
        <td><?= !empty($a['suspended']) ? badge('suspended') . ($a['suspend_reason'] ? '<br><small class="muted">' . e(str_limit($a['suspend_reason'], 40)) . '</small>' : '') : badge('active') ?></td>
        <td><?= $l ? '<a href="' . url('/hosting/view/' . $l['id']) . '">' . e($l['domain']) . '</a> ' . badge($l['status']) : '<span class="muted">—</span>' ?></td>
        <td class="text-right">
          <div class="acct-actions">
            <form method="post" action="<?= e($act($u, 'login')) ?>" class="inline"><?= csrf_field() ?><button class="btn ghost small" type="submit" title="Open cPanel">cPanel</button></form>
            <?php if (!empty($a['suspended'])): ?>
              <form method="post" action="<?= e($act($u, 'unsuspend')) ?>" class="inline"><?= csrf_field() ?><button class="btn small" type="submit">Unsuspend</button></form>
            <?php else: ?>
              <form method="post" action="<?= e($act($u, 'suspend')) ?>" class="inline row-form" data-confirm="Suspend '{$u}'? Their sites go offline."><?= csrf_field() ?><input type="text" name="reason" placeholder="Reason (optional)" class="acct-reason"><button class="btn small" type="submit">Suspend</button></form>
            <?php endif; ?>
            <details class="more-actions">
              <summary class="btn ghost small">Actions ▾</summary>
              <div class="menu">
                <?php if ($packages): ?>
                <form method="post" action="<?= e($act($u, 'package')) ?>" class="inline-form">
                  <?= csrf_field() ?>
                  <label>Change package<select name="package" required>
                    <?php foreach ($packages as $pkg): ?><option value="<?= e($pkg) ?>" <?= $pkg === $a['package'] ? 'selected' : '' ?>><?= e($pkg) ?></option><?php endforeach; ?>
                  </select></label>
                  <button type="submit">Apply</button>
                </form>
                <?php endif; ?>
                <form method="post" action="<?= e($act($u, 'reset-password')) ?>" data-confirm="Reset the password for '{$u}'? A new random password will be shown once."><?= csrf_field() ?><button type="submit">Reset password</button></form>
                <form method="post" action="<?= e($act($u, 'force-password')) ?>" data-confirm="Require '{$u}' to set a new password at next login?"><?= csrf_field() ?><button type="submit">Force password change</button></form>
                <hr>
                <form method="post" action="<?= e($act($u, 'terminate')) ?>" data-confirm="Permanently delete the cPanel account '{$u}' and ALL its data? This cannot be undone." data-confirm-type="<?= e($u) ?>"><?= csrf_field() ?><button type="submit" class="danger">Terminate…</button></form>
              </div>
            </details>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= view('components.pagination', ['p' => $p], null) ?>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php endif; ?>
