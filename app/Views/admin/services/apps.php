<?php
$statuses = ['pending_payment', 'provisioning', 'active', 'suspended', 'provisioning_failed', 'cancellation_pending', 'terminated', 'cancelled'];
$base = '/app-hosting';
?>
<?= view('components.heading', [
    'title' => 'App hosting',
    'subtitle' => 'Managed apps on shared Vercel + Supabase infrastructure',
    'actions' => '<a class="btn primary" href="' . url('/hosting/create') . '">+ Add service</a>',
], null) ?>

<?php if (!$slotCards): ?>
<div class="alert info">No Vercel + Supabase provider configured yet. <a href="<?= url('/integrations/providers/create') ?>">Add one under Integrations</a> — type "Vercel + Supabase (app hosting)", paste your credentials JSON, then map your app plan to it.</div>
<?php else: ?>
<?php foreach ($slotCards as $sc): $pr = $sc['provider']; $free = max(0, $sc['max'] - $sc['used']); ?>
<div class="card">
  <div class="card-head">
    <h3><?= e($pr['name']) ?></h3>
    <?= $pr['last_check_ok'] === null ? '<span class="muted small">Not tested</span>' : ($pr['last_check_ok'] ? badge('active', 'Connected') : badge('failed', 'Error')) ?>
    <span class="spacer"></span>
    <form method="post" action="<?= url('/integrations/providers/' . $pr['id'] . '/test') ?>" class="inline"><?= csrf_field() ?><button class="btn small ghost" type="submit">Test connection</button></form>
    <a class="btn small ghost" href="<?= url('/integrations/providers/edit/' . $pr['id']) ?>">Configure</a>
  </div>
  <div class="stats three">
    <div class="stat"><span>Slots used</span><strong><?= $sc['used'] ?> / <?= $sc['max'] ?></strong><small><?= $free === 0 ? 'All slots in use' : $free . ' slot(s) free' ?></small></div>
    <div class="stat"><span>Connection</span><strong class="stat-badge"><?= $pr['status'] === 'active' ? badge('active') : badge('disabled') ?></strong><small><?= $pr['last_checked_at'] ? 'Checked ' . datetime_fmt($pr['last_checked_at']) : 'Never tested' ?></small></div>
    <div class="stat"><span>Infrastructure</span><strong>Vercel + Supabase</strong><small><?= e($pr['last_check_message'] ?: 'Shared project · schema per app') ?></small></div>
  </div>
</div>
<?php endforeach; ?>
<?php endif; ?>

<div class="stats three">
  <div class="stat"><a href="<?= url($base, ['status' => 'active']) ?>"><span>Active apps</span><strong><?= (int) $stats['active'] ?></strong><small>Live on Vercel</small></a></div>
  <div class="stat"><a href="<?= url($base, ['status' => 'suspended']) ?>"><span>Suspended</span><strong><?= (int) $stats['suspended'] ?></strong><small>Paused projects</small></a></div>
  <div class="stat"><a href="<?= url($base, ['status' => 'provisioning_failed']) ?>"><span>Awaiting provisioning</span><strong><?= (int) $stats['pending'] ?></strong><small>Paid or failed</small></a></div>
</div>

<div class="card">
  <form class="filters" method="get" action="<?= url($base) ?>">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search domain, customer or app slug…">
    <select name="status" data-autosubmit>
      <option value="">All statuses</option>
      <?php foreach ($statuses as $st): ?><option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= e(status_label($st)) ?></option><?php endforeach; ?>
    </select>
    <button class="btn ghost" type="submit">Search</button>
  </form>

  <?php if (!$services): ?>
    <div class="empty">No app services found.<?= $q || $status ? ' <a href="' . url($base) . '">Clear filters</a>.' : ' <a href="' . url('/hosting/create') . '">Add the first app service</a>.' ?></div>
  <?php else: ?>
  <div class="table-scroll"><table>
    <thead><tr><th>App</th><th>Customer</th><th>Plan</th><th class="text-right">Price</th><th>DB size</th><th>Next due</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($services as $s): ?>
      <tr>
        <td><a href="<?= url('/hosting/view/' . $s['id']) ?>"><?= e($s['domain']) ?></a><?php if ($s['provider_username']): ?><br><small class="muted mono"><?= e($s['provider_username']) ?></small><?php endif; ?></td>
        <td><a href="<?= url('/customers/view/' . $s['customer_id']) ?>"><?= e($s['business_name'] ?: $s['full_name']) ?></a></td>
        <td><?= e($s['plan_name']) ?><?php if ($s['provider_name']): ?><br><small class="muted"><?= e($s['provider_name']) ?></small><?php endif; ?></td>
        <td class="text-right"><?= money($s['price']) ?> <small class="muted">/ <?= e(cycle_label($s['billing_cycle'])) ?></small></td>
        <td class="text-right"><?php $mb = $sizes[$s['id']] ?? null; ?><?= $mb !== null ? e(number_format($mb, 1)) . ' MB' : '<span class="muted">—</span>' ?><?php if ($mb !== null): ?><br><small class="muted">of 2 GB slot</small><?php endif; ?></td>
        <td><?= date_fmt($s['next_due_date']) ?></td>
        <td><?= badge($s['status']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= view('components.pagination', ['p' => $p], null) ?>
  <?php endif; ?>
</div>
