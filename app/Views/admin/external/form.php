<?= view('components.heading', [
    'title' => 'New external service subscription',
    'subtitle' => 'Bill a client for hosting that lives outside HostFlow',
    'actions' => '<a class="btn ghost" href="' . url('/external') . '">External services</a>',
], null) ?>

<div class="card card-narrow">
  <form method="post" action="<?= url('/external/create') ?>">
    <?= csrf_field() ?>
    <label class="field"><span>Customer *</span>
      <select name="customer_id" required>
        <option value="">Select a customer…</option>
        <?php foreach ($customers as $c): ?>
          <option value="<?= (int) $c['id'] ?>" <?= (string) old('customer_id') === (string) $c['id'] ? 'selected' : '' ?>><?= e(($c['business_name'] ?: $c['full_name']) . ' · ' . $c['email']) ?></option>
        <?php endforeach; ?>
      </select>
      <small class="muted">Not listed? <a href="<?= url('/customers/create') ?>">Add the customer first</a> — they get portal access to view and pay invoices.</small>
      <?= field_error('customer_id') ?>
    </label>
    <label class="field"><span>Domain *</span>
      <input type="text" name="domain" value="<?= e(old('domain')) ?>" placeholder="clientapp.co.zw" required maxlength="253">
      <small class="muted">The domain of the app/site you're billing for — shown on invoices.</small>
      <?= field_error('domain') ?>
    </label>
    <div class="form-grid">
      <label class="field"><span>Price *</span>
        <input type="number" name="price" value="<?= e(old('price')) ?>" min="0.01" step="0.01" placeholder="10.00" required>
        <?= field_error('price') ?>
      </label>
      <label class="field"><span>Billing cycle *</span>
        <select name="billing_cycle">
          <?php foreach ($cycles as $k => $label): ?><option value="<?= $k ?>" <?= old('billing_cycle', 'monthly') === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
        <?= field_error('billing_cycle') ?>
      </label>
    </div>
    <label class="field"><span>First/next due date *</span>
      <input type="date" name="next_due_date" value="<?= e(old('next_due_date', date('Y-m-d'))) ?>" required>
      <small class="muted">When the current billing period started (or starts). Renewal invoices are generated ahead of each following due date automatically.</small>
      <?= field_error('next_due_date') ?>
    </label>
    <label class="field"><span>Notes (staff only)</span>
      <textarea name="notes" rows="2" maxlength="2000" placeholder="e.g. App hosted on old cPanel at previous provider, $120/yr to me, billing client monthly"><?= e(old('notes')) ?></textarea>
      <?= field_error('notes') ?>
    </label>
    <label class="check">
      <input type="checkbox" name="bill_now" value="1" checked>
      <span>Generate the first invoice now and notify the customer</span>
    </label>
    <div class="actions">
      <button class="btn primary" type="submit">Create subscription</button>
      <a class="btn ghost" href="<?= url('/external') ?>">Cancel</a>
    </div>
  </form>
</div>
