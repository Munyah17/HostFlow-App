<?= view('components.heading', [
    'title' => 'External services',
    'subtitle' => 'Billing for services hosted outside HostFlow — invoiced, reminded and collected here, provisioned nowhere',
    'actions' => '<a class="btn primary" href="' . url('/external/create') . '">+ New subscription</a>',
], null) ?>

<div class="alert info">
  <b>What is this?</b> Services that live outside HostFlow's control — client apps you built before HostFlow, hosting you manage elsewhere.
  HostFlow handles the money side only: renewal invoices, due &amp; overdue reminders, online and cash payments, local suspension flags for non-payment.
  <b>Nothing is provisioned, synced or suspended on any server</b> — enforcement in the real world stays manual.
</div>

<div class="stats four">
  <div class="stat"><span>Active subscriptions</span><strong><?= (int) ($stats['active'] ?? 0) ?></strong><small><?= (int) ($stats['suspended'] ?? 0) ?> suspended</small></div>
  <div class="stat"><span>Monthly recurring</span><strong><?= money($stats['mrr'] ?? 0) ?></strong><small>Normalised across cycles</small></div>
  <div class="stat"><span>Outstanding</span><strong><?= money($stats['outstanding'] ?? 0) ?></strong><small>Unpaid + overdue invoices</small></div>
  <div class="stat"><span>Total subscriptions</span><strong><?= (int) ($stats['total'] ?? 0) ?></strong><small>Including suspended</small></div>
</div>

<div class="card">
  <div class="card-head"><h3>Subscriptions</h3></div>
  <?php if (!$services): ?>
    <div class="empty">No external service subscriptions yet. <a href="<?= url('/external/create') ?>">Add your first one</a> — pick the customer, set the price and HostFlow takes over the chasing.</div>
  <?php else: ?>
  <div class="table-scroll boxed">
    <table class="table data compact">
      <thead>
        <tr><th>Domain</th><th>Customer</th><th>Price</th><th>Cycle</th><th>Next due</th><th>Outstanding</th><th>Status</th><th class="actions-col">Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($services as $s): ?>
        <tr class="<?= $s['status'] === 'suspended' ? 'row-suspended' : '' ?>">
          <td><a href="<?= url('/hosting/' . $s['id']) ?>"><b><?= e($s['domain']) ?></b></a></td>
          <td><a href="<?= url('/customers/view/' . $s['customer_id']) ?>"><?= e($s['business_name'] ?: $s['full_name']) ?></a><br><small class="muted"><?= e($s['email']) ?></small></td>
          <td><?= money($s['price']) ?></td>
          <td><?= e(cycle_label($s['billing_cycle'])) ?></td>
          <td><?= $s['status'] === 'terminated' ? '—' : date_fmt($s['next_due_date']) ?></td>
          <td>
            <?php if ((float) $s['outstanding'] > 0): ?>
              <b<?= (int) $s['overdue_count'] > 0 ? ' style="color:#c54455"' : '' ?>><?= money($s['outstanding']) ?></b>
              <?= (int) $s['overdue_count'] > 0 ? '<br><small class="muted">' . (int) $s['overdue_count'] . ' overdue</small>' : '' ?>
            <?php else: ?>
              <span class="muted">—</span>
            <?php endif; ?>
          </td>
          <td><?= badge($s['status']) ?></td>
          <td>
            <?php if ($s['status'] !== 'terminated'): ?>
            <details class="more-actions">
              <summary class="btn ghost small">Actions ▾</summary>
              <div class="menu wide">
                <?php if (in_array($s['status'], ['active', 'suspended'], true)): ?>
                  <form method="post" action="<?= url('/external/' . $s['id'] . '/invoice') ?>" data-confirm="Generate the current period's invoice now and notify the customer?" data-confirm-style="primary"><?= csrf_field() ?><button type="submit">Invoice now</button></form>
                  <hr>
                  <form method="post" action="<?= url('/external/' . $s['id'] . '/update') ?>" class="menu-form">
                    <?= csrf_field() ?>
                    <label>Price <input type="number" name="price" value="<?= e($s['price']) ?>" min="0.01" step="0.01" required></label>
                    <label>Cycle
                      <select name="billing_cycle">
                        <?php foreach (\App\Services\BillingCycle::LABELS as $k => $label): ?><option value="<?= $k ?>" <?= $s['billing_cycle'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                      </select>
                    </label>
                    <label>Next due <input type="date" name="next_due_date" value="<?= e($s['next_due_date']) ?>" required></label>
                    <label>Notes <input type="text" name="notes" value="<?= e($s['notes']) ?>" maxlength="2000"></label>
                    <button type="submit" class="btn small primary">Save terms</button>
                  </form>
                  <hr>
                <?php endif; ?>
                <form method="post" action="<?= url('/external/' . $s['id'] . '/terminate') ?>" data-confirm="End this subscription? Unpaid invoices for it are cancelled (written off) and reminders stop. Nothing happens to the actual hosting — wind it down yourself wherever it lives." data-confirm-type="<?= e($s['domain']) ?>" data-confirm-button="Terminate"><?= csrf_field() ?><button type="submit" class="danger">Terminate…</button></form>
              </div>
            </details>
            <?php else: ?>
              <small class="muted"><?= date_fmt($s['terminated_at']) ?></small>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<div class="card">
  <div class="card-head"><h3>How billing works here</h3></div>
  <dl class="details">
    <div><dt>Renewal invoices</dt><dd>Generated automatically ahead of each due date (per Settings → Automation), emailed to the customer with a payment link.</dd></div>
    <div><dt>Reminders</dt><dd>The usual before-due, on-due and overdue reminders go out by email/WhatsApp — you never chase manually again.</dd></div>
    <div><dt>Payments</dt><dd>Clients pay online (Paynow/Stripe) or you record cash transfers under Billing → Payments. Either way the invoice settles and the subscription rolls forward.</dd></div>
    <div><dt>Non-payment</dt><dd>Overdue reminders keep going out — that is all. External subscriptions are <b>never suspended, never warned of deletion, never deleted</b>. The suspension and deletion pipeline applies to HostFlow-managed hosting only; enforcement here stays entirely your manual decision.</dd></div>
    <div><dt>Isolation</dt><dd>These subscriptions never touch WHM, providers, sync or provisioning. They don't appear in Web Hosting lists or List Accounts. They exist purely so your whole office runs on one system — invoicing, reminders and collection, nothing more.</dd></div>
  </dl>
</div>
