<?php
use App\Core\Auth;

$typeLabels = ['web' => 'Web hosting', 'nodejs' => 'Node.js hosting', 'email' => 'Email hosting', 'vps' => 'VPS', 'app' => 'App hosting', 'external' => 'External service'];
$typeListUrls = ['web' => '/hosting', 'nodejs' => '/nodejs', 'email' => '/email-hosting', 'vps' => '/vps', 'app' => '/app-hosting', 'external' => '/external'];
$active = $s['status'] === 'active';
$suspended = $s['status'] === 'suspended';
$awaiting = in_array($s['status'], ['provisioning', 'provisioning_failed'], true);
$open = !in_array($s['status'], ['terminated', 'cancelled'], true);
$isVps = $s['type'] === 'vps';
?>
<?= view('components.heading', [
    'title' => $s['domain'],
    'subtitle' => ($typeLabels[$s['type']] ?? $s['type']) . ' · ' . $s['plan_name'] . ' · ' . ($s['business_name'] ?: $s['full_name']),
    'actions' => '<a class="btn ghost" href="' . url('/customers/view/' . $s['customer_id']) . '">Customer</a>'
        . '<a class="btn ghost" href="' . url($typeListUrls[$s['type']] ?? '/hosting') . '">All services</a>',
], null) ?>

<div class="stats three">
  <div class="stat"><span>Status</span><strong class="stat-badge"><?= badge($s['status']) ?></strong><small><?= $s['provider_status'] ? 'Server: ' . e($s['provider_status']) : 'Not provisioned' ?></small></div>
  <div class="stat"><span>Billing</span><strong><?= money($s['price']) ?></strong><small><?= e(cycle_label($s['billing_cycle'])) ?> · next due <?= date_fmt($s['next_due_date']) ?></small></div>
  <div class="stat"><span>Server sync</span><strong class="stat-badge"><?= badge($s['sync_status']) ?></strong><small><?= $s['last_synced_at'] ? 'Checked ' . datetime_fmt($s['last_synced_at']) : 'Never checked' ?></small></div>
</div>

<?php if ($s['last_error']): ?><div class="alert error"><b>Last error:</b> <?= e($s['last_error']) ?></div><?php endif; ?>
<?php if ($s['sync_message'] && $s['sync_status'] !== 'in_sync'): ?><div class="alert warning"><b>Sync:</b> <?= e($s['sync_message']) ?></div><?php endif; ?>
<?php if ($suspended): ?><div class="alert warning"><b>Suspended:</b> <?= e($s['suspension_reason']) ?> · <?= $s['suspension_type'] === 'billing' ? 'Overdue invoice' : 'Manual' ?> · <?= datetime_fmt($s['suspended_at']) ?></div><?php endif; ?>
<?php if ($s['status'] === 'cancellation_pending'): ?><div class="alert info">This service is set to terminate at the end of the paid period<?= $s['termination_flagged_at'] ? ' (' . date_fmt($s['termination_flagged_at']) . ')' : '' ?>.</div><?php endif; ?>

<div class="columns">
  <div class="card">
    <div class="card-head"><h3>Service details</h3></div>
    <dl class="details">
      <div><dt>Domain</dt><dd><?= e($s['domain']) ?></dd></div>
      <div><dt>Plan</dt><dd><?= e($s['plan_name']) ?><?= $s['provider_package'] ? ' <small class="muted">(' . e($s['provider_package']) . ')</small>' : '' ?></dd></div>
      <div><dt>Customer</dt><dd><a href="<?= url('/customers/view/' . $s['customer_id']) ?>"><?= e($s['business_name'] ?: $s['full_name']) ?></a></dd></div>
      <div><dt>Provider</dt><dd><?= e($s['provider_name'] ?: 'None assigned') ?><?= $s['provider_username'] ? ' · <span class="mono">' . e($s['provider_username']) . '</span>' : '' ?></dd></div>
      <div><dt>Activated</dt><dd><?= date_fmt($s['activation_date']) ?></dd></div>
      <div><dt>Next due</dt><dd><?= date_fmt($s['next_due_date']) ?></dd></div>
      <div><dt>Disk usage</dt><dd><?= $s['disk_used_mb'] !== null ? e(number_format((float) $s['disk_used_mb'], 0)) . ' / ' . ($s['disk_limit_mb'] !== null ? e(number_format((float) $s['disk_limit_mb'], 0)) : '∞') . ' MB' : '—' ?></dd></div>
      <div><dt>Domain expiry</dt><dd><?= date_fmt($s['domain_expiry_date']) ?><?= $s['domain_registrar'] ? ' <small class="muted">(' . e($s['domain_registrar']) . ')</small>' : '' ?></dd></div>
    </dl>
    <?php if ($s['notes']): ?><h4>Staff notes</h4><p class="small prewrap"><?= e($s['notes']) ?></p><?php endif; ?>

    <h4>Actions</h4>
    <div class="actions">
      <?php if ($awaiting): ?>
        <form method="post" action="<?= url('/hosting/' . $s['id'] . '/provision') ?>" class="inline" data-confirm="Create the hosting account on the server now?" data-confirm-style="primary"><?= csrf_field() ?><button class="btn primary">Provision now</button></form>
      <?php endif; ?>
      <?php if ($suspended): ?>
        <form method="post" action="<?= url('/hosting/' . $s['id'] . '/unsuspend') ?>" class="inline" data-confirm="Reactivate this service on the server?" data-confirm-style="primary"><?= csrf_field() ?><button class="btn primary">Unsuspend</button></form>
      <?php endif; ?>
      <?php if ($active && $s['provider_username']): ?>
        <form method="post" action="<?= url('/hosting/' . $s['id'] . '/login') ?>" class="inline" target="_blank"><?= csrf_field() ?><button class="btn ghost">Log in to panel</button></form>
      <?php endif; ?>
      <?php if ($active && $s['type'] !== 'external'): ?>
        <form method="post" action="<?= url('/hosting/' . $s['id'] . '/suspend') ?>" class="inline" data-confirm="Suspend this account? Enter the reason below first." data-confirm-type="suspend" data-confirm-button="Suspend"><?= csrf_field() ?><input type="hidden" name="reason" value="Suspended by staff"><button class="btn danger">Suspend</button></form>
      <?php endif; ?>
      <details class="more-actions">
        <summary class="btn ghost">More actions ▾</summary>
        <div class="menu">
          <?php if ($s['provider_username']): ?>
            <form method="post" action="<?= url('/hosting/' . $s['id'] . '/sync') ?>"><?= csrf_field() ?><button type="submit">Sync with server</button></form>
          <?php endif; ?>
          <?php if (in_array($s['status'], ['active', 'suspended'], true)): ?>
            <form method="post" action="<?= url('/hosting/' . $s['id'] . '/renew') ?>" data-confirm="Generate the renewal invoice now?" data-confirm-style="primary"><?= csrf_field() ?><button type="submit">Invoice renewal</button></form>
          <?php endif; ?>
          <?php if ($open): ?>
            <hr>
            <?php if ($s['status'] !== 'cancellation_pending'): ?>
              <form method="post" action="<?= url('/hosting/' . $s['id'] . '/cancel') ?>" data-confirm="<?= in_array($s['status'], ['active', 'suspended'], true) ? 'Cancel at the end of the paid period? The account stays up until then.' : 'Cancel this service? It was never provisioned.' ?>"><?= csrf_field() ?><button type="submit" class="danger"><?= in_array($s['status'], ['active', 'suspended'], true) ? 'Cancel at period end' : 'Cancel service' ?></button></form>
            <?php endif; ?>
            <?php if (Auth::isSuper()): ?>
              <form method="post" action="<?= url('/hosting/' . $s['id'] . '/terminate') ?>" data-confirm="Permanently delete this hosting account and its data on the server? This cannot be undone." data-confirm-type="<?= e($s['domain']) ?>" data-confirm-button="Terminate"><?= csrf_field() ?><button type="submit" class="danger">Terminate…</button></form>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </details>
    </div>

    <?php if ($active && $altPlans): ?>
    <details class="fold mt-14">
      <summary>Change plan</summary>
      <form method="post" action="<?= url('/hosting/' . $s['id'] . '/change-plan') ?>" class="inline-form mt-10" data-confirm="Change the plan? Upgrades create a pro-rata invoice; downgrades apply at the next renewal." data-confirm-style="primary">
        <?= csrf_field() ?>
        <select name="plan_id" required>
          <?php foreach ($altPlans as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?>
        </select>
        <button class="btn ghost" type="submit">Change</button>
      </form>
    </details>
    <?php endif; ?>

    <?php if (!$s['provider_username'] && $providers && !$isVps && $s['type'] !== 'external'): ?>
    <details class="fold mt-14">
      <summary>Link an existing server account</summary>
      <form method="post" action="<?= url('/hosting/' . $s['id'] . '/link') ?>" class="inline-form mt-10">
        <?= csrf_field() ?>
        <select name="provider_id" required><option value="">Provider…</option><?php foreach ($providers as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select>
        <input type="text" name="username" placeholder="cPanel username" required maxlength="16">
        <button class="btn ghost" type="submit">Link</button>
      </form>
      <?= field_error('username') ?>
    </details>
    <?php endif; ?>
  </div>

  <div class="card">
    <details class="fold">
      <summary><h3 class="fold-title">Edit details</h3></summary>
      <div class="mt-14">
    <form method="post" action="<?= url('/hosting/update/' . $s['id']) ?>">
      <?= csrf_field() ?>
      <label class="field"><span>Domain</span><input type="text" name="domain" value="<?= e($s['domain']) ?>" required maxlength="253"><?= field_error('domain') ?></label>
      <div class="form-grid">
        <label class="field"><span>Price</span><input type="number" name="price" value="<?= e($s['price']) ?>" min="0" step="0.01" required><?= field_error('price') ?></label>
        <label class="field"><span>Billing cycle</span>
          <select name="billing_cycle">
            <?php foreach (\App\Services\BillingCycle::LABELS as $key => $label): ?><option value="<?= $key ?>" <?= $s['billing_cycle'] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
          </select>
          <?= field_error('billing_cycle') ?>
        </label>
        <label class="field"><span>Next due date</span><input type="date" name="next_due_date" value="<?= e($s['next_due_date']) ?>"><?= field_error('next_due_date') ?></label>
        <label class="field"><span>Domain expiry</span><input type="date" name="domain_expiry_date" value="<?= e($s['domain_expiry_date']) ?>"><?= field_error('domain_expiry_date') ?></label>
      </div>
      <label class="field"><span>Domain registrar</span><input type="text" name="domain_registrar" value="<?= e($s['domain_registrar']) ?>" maxlength="120"><?= field_error('domain_registrar') ?></label>
      <label class="field"><span>Notes (staff only)</span><textarea name="notes" maxlength="5000"><?= e($s['notes']) ?></textarea><?= field_error('notes') ?></label>
      <div class="form-actions"><button type="submit" class="btn primary">Save</button></div>
    </form>
      </div>
    </details>
  </div>
</div>

<?php if ($isVps): ?>
<div class="card">
  <div class="card-head"><h3>VPS connection details</h3>
    <?php if ($awaiting || $s['status'] === 'pending_payment'): ?>
      <form method="post" action="<?= url('/hosting/' . $s['id'] . '/vps-provision') ?>" class="inline" data-confirm="Mark this VPS as provisioned? The customer will see these connection details immediately." data-confirm-style="primary"><?= csrf_field() ?><button class="btn small primary">Mark provisioned</button></form>
    <?php endif; ?>
  </div>
  <?php if ($s['vps_ip']): ?>
    <dl class="details">
      <div><dt>IP address</dt><dd class="mono"><?= e($s['vps_ip']) ?></dd></div>
      <div><dt>Username</dt><dd class="mono"><?= e($s['vps_username'] ?: 'root') ?></dd></div>
      <div><dt>Password</dt><dd class="mono">•••••••• (stored encrypted)</dd></div>
      <div><dt>OS</dt><dd><?= e($s['vps_os'] ?: '—') ?></dd></div>
      <div><dt>Provider</dt><dd><?= e($s['vps_provider_name'] ?: '—') ?></dd></div>
    </dl>
    <?php if ($s['vps_notes']): ?><p class="small prewrap"><?= e($s['vps_notes']) ?></p><?php endif; ?>
    <details class="fold mt-14">
      <summary>Update connection details</summary>
      <form method="post" action="<?= url('/hosting/' . $s['id'] . '/vps-details') ?>" class="form-grid mt-10">
        <?= csrf_field() ?>
        <label class="field"><span>IP address</span><input type="text" name="vps_ip" value="<?= e($s['vps_ip']) ?>" maxlength="45"></label>
        <label class="field"><span>Username</span><input type="text" name="vps_username" value="<?= e($s['vps_username']) ?>" maxlength="64"></label>
        <label class="field"><span>New password (leave blank to keep)</span><input type="password" name="vps_password" maxlength="200" autocomplete="new-password"></label>
        <label class="field"><span>OS</span><input type="text" name="vps_os" value="<?= e($s['vps_os']) ?>" maxlength="60" placeholder="Ubuntu 24.04"></label>
        <label class="field"><span>Provider name</span><input type="text" name="vps_provider_name" value="<?= e($s['vps_provider_name']) ?>" maxlength="120" placeholder="Hetzner, Vultr…"></label>
        <label class="field"><span>Notes</span><input type="text" name="vps_notes" value="<?= e($s['vps_notes']) ?>" maxlength="2000"></label>
        <div class="form-actions"><button type="submit" class="btn ghost">Save details</button></div>
      </form>
    </details>
  <?php else: ?>
    <div class="empty">No connection details yet. Create the server at your VPS provider, then use "Mark provisioned" to enter the IP and credentials.</div>
    <details class="fold mt-14">
      <summary>Enter connection details</summary>
      <form method="post" action="<?= url('/hosting/' . $s['id'] . '/vps-provision') ?>" class="form-grid mt-10">
        <?= csrf_field() ?>
        <label class="field"><span>IP address *</span><input type="text" name="vps_ip" required maxlength="45" placeholder="203.0.113.10"></label>
        <label class="field"><span>Username</span><input type="text" name="vps_username" value="root" maxlength="64"></label>
        <label class="field"><span>Password *</span><input type="password" name="vps_password" required maxlength="200" autocomplete="new-password"></label>
        <label class="field"><span>OS</span><input type="text" name="vps_os" maxlength="60" placeholder="Ubuntu 24.04"></label>
        <label class="field"><span>Provider name</span><input type="text" name="vps_provider_name" maxlength="120" placeholder="Hetzner, Vultr…"></label>
        <label class="field"><span>Notes</span><input type="text" name="vps_notes" maxlength="2000"></label>
        <div class="form-actions"><button type="submit" class="btn primary">Mark provisioned</button></div>
      </form>
    </details>
  <?php endif; ?>
  <p class="help">VPS services are provisioned manually. Suspend/unsuspend/terminate update HostFlow only — act at your VPS provider too (staff are alerted automatically).</p>
</div>
<?php endif; ?>

<?php if ($s['type'] === 'app'): ?>
<div class="card">
  <div class="card-head"><h3>App deployment</h3></div>
  <?php if ($s['provider_username']): ?>
    <dl class="details">
      <div><dt>App slug</dt><dd class="mono"><?= e($s['provider_username']) ?></dd></div>
      <div><dt>Database size</dt><dd><?= $appSchemaMb !== null ? e(number_format($appSchemaMb, 1)) . ' MB' : '—' ?> <small class="muted">of 2 GB slot</small></dd></div>
      <div><dt>Live URL</dt><dd class="mono"><?= e($s['provider_username']) ?>.vercel.app</dd></div>
    </dl>
    <h4 class="mt-14">Custom domains</h4>
    <?php if ($appDomains): ?>
      <ul class="small">
        <?php foreach ($appDomains as $d): ?>
          <li class="mono"><?= e($d) ?>
            <form method="post" action="<?= url('/hosting/' . $s['id'] . '/app-domain/remove') ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="domain" value="<?= e($d) ?>"><button class="btn small ghost" type="submit">Remove</button></form>
          </li>
        <?php endforeach; ?>
      </ul>
      <p class="help">After attaching, point the domain's DNS at Vercel (A record → 76.76.21.21, or CNAME → cname.vercel-dns.com) to verify.</p>
    <?php else: ?>
      <p class="small muted">No custom domains yet — the app is reachable at <?= e($s['provider_username']) ?>.vercel.app</p>
    <?php endif; ?>
    <form method="post" action="<?= url('/hosting/' . $s['id'] . '/app-domain') ?>" class="inline-form mt-10">
      <?= csrf_field() ?>
      <input type="text" name="domain" placeholder="app.client.co.zw" required maxlength="253">
      <button class="btn ghost" type="submit">Attach domain</button>
    </form>
  <?php else: ?>
    <div class="empty">Not provisioned yet — the app slug, Vercel project and Supabase schema are created when the service is provisioned.</div>
  <?php endif; ?>
  <p class="help">Suspend pauses the Vercel deployment (data retained); terminate deletes the project and drops the database schema.</p>
</div>
<?php endif; ?>

<div class="columns">
  <div class="card">
    <div class="card-head"><h3>Billing history</h3></div>
    <?php if (!$items): ?><div class="empty">No invoice items for this service.</div><?php else: ?>
    <div class="table-scroll"><table>
      <thead><tr><th>Invoice</th><th>Item</th><th class="text-right">Amount</th><th>Period</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($items as $it): ?>
        <tr>
          <td><a href="<?= url('/billing/invoices/view/' . $it['invoice_id']) ?>"><?= e($it['number']) ?></a></td>
          <td class="wrap"><?= e(str_limit($it['description'], 60)) ?><br><small class="muted"><?= e(status_label($it['item_type'])) ?></small></td>
          <td class="text-right"><?= money($it['amount']) ?></td>
          <td><small><?= $it['period_start'] ? date_fmt($it['period_start']) . ' → ' . date_fmt($it['period_end']) : '—' ?></small></td>
          <td><?= badge($it['invoice_status']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
  <div class="card">
    <div class="card-head"><h3>Activity</h3></div>
    <?php if (!$logs): ?><div class="empty">No activity recorded.</div><?php else: ?>
    <div class="events">
      <?php foreach ($logs as $l): ?><div><b><?= e($l['action']) ?> <?= badge($l['status']) ?></b><small><?= datetime_fmt($l['created_at']) ?> · <?= e(str_limit($l['message'], 120)) ?></small></div><?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>
