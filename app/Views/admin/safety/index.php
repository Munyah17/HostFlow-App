<?php
$f = $filters;
$typeLabel = fn (string $t) => $types[$t] ?? ucfirst(str_replace('_', ' ', $t));
$sevBadge = fn (string $s) => match ($s) {
    'critical', 'high' => badge('overdue', ucfirst($s)),
    'medium' => badge('pending', 'Medium'),
    default => badge('muted', 'Low'),
};
$statusBadge = fn (string $s) => badge($s === 'under_review' ? 'provisioning' : $s);
$act = fn (int $id, string $action) => url('/trust-safety/' . $id . '/' . $action);
?>
<?= view('components.heading', [
    'title' => 'Trust & Safety',
    'subtitle' => 'Abuse reports — malware, spyware, trojans, phishing, adult content and other violations',
    'actions' => '<a class="btn ghost" href="' . url('/customers') . '">Customers</a>',
], null) ?>

<div class="stats four">
  <div class="stat"><span>Open flags</span><strong><?= (int) $stats['open'] ?></strong><small>Awaiting action</small></div>
  <div class="stat"><a href="<?= e(url('/trust-safety', ['severity' => 'critical', 'status' => 'open'])) ?>"><span>Critical</span><strong><?= (int) $stats['critical'] ?></strong><small>Open or in review</small></a></div>
  <div class="stat"><span>Under review</span><strong><?= (int) $stats['review'] ?></strong><small>Being investigated</small></div>
  <div class="stat"><span>Resolved · 30d</span><strong><?= (int) $stats['resolved30'] ?></strong><small>Closed or dismissed</small></div>
</div>

<div class="card">
  <details class="fold">
    <summary><b>Report abuse</b></summary>
    <form method="post" action="<?= url('/trust-safety') ?>" class="mt-10">
      <?= csrf_field() ?>
      <div class="form-grid three">
        <label class="field"><span>Customer *</span>
          <select name="customer_id" required>
            <option value="">Select a customer…</option>
            <?php foreach ($customers as $c): ?>
              <option value="<?= (int) $c['id'] ?>" <?= $presetCustomer === (int) $c['id'] ? 'selected' : '' ?>><?= e(($c['business_name'] ?: $c['full_name']) . ' · ' . $c['email']) ?></option>
            <?php endforeach; ?>
          </select>
          <?= field_error('customer_id') ?>
        </label>
        <label class="field"><span>Flag type *</span>
          <select name="flag_type" required>
            <?php foreach ($types as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
          </select>
          <?= field_error('flag_type') ?>
        </label>
        <label class="field"><span>Severity *</span>
          <select name="severity" required>
            <option value="low">Low</option>
            <option value="medium" selected>Medium</option>
            <option value="high">High</option>
            <option value="critical">Critical</option>
          </select>
          <?= field_error('severity') ?>
        </label>
        <label class="field"><span>Related service (optional)</span>
          <select name="service_id">
            <option value="">— None —</option>
            <?php foreach ($services as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['domain'] . ' — ' . ($s['business_name'] ?: $s['full_name'])) ?></option><?php endforeach; ?>
          </select>
          <?= field_error('service_id') ?>
        </label>
        <label class="field"><span>Evidence URL (optional)</span><input type="url" name="evidence_url" maxlength="500" placeholder="https://…"><?= field_error('evidence_url') ?></label>
        <label class="field"><span>Title *</span><input type="text" name="title" required maxlength="190" placeholder="e.g. Malware detected on example.co.zw"><?= field_error('title') ?></label>
        <label class="field full"><span>Details</span><textarea name="details" rows="3" maxlength="5000" placeholder="What was found, where, who reported it, URLs involved…"><?= e(old('details')) ?></textarea><?= field_error('details') ?></label>
      </div>
      <div class="form-actions"><button type="submit" class="btn primary">Record flag</button></div>
    </form>
  </details>
</div>

<div class="card">
  <form class="filters" method="get" action="<?= url('/trust-safety') ?>">
    <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Search customer, title…">
    <select name="status">
      <option value="">All statuses</option>
      <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= $f['status'] === $s ? 'selected' : '' ?>><?= e(ucfirst(str_replace('_', ' ', $s))) ?></option><?php endforeach; ?>
    </select>
    <select name="type">
      <option value="">All types</option>
      <?php foreach ($types as $k => $label): ?><option value="<?= e($k) ?>" <?= $f['type'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
    <select name="severity">
      <option value="">All severities</option>
      <?php foreach ($severities as $s): ?><option value="<?= e($s) ?>" <?= $f['severity'] === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option><?php endforeach; ?>
    </select>
    <button class="btn ghost" type="submit">Filter</button>
    <?php if ($f['status'] || $f['type'] || $f['severity'] || $f['q']): ?><a class="btn ghost" href="<?= url('/trust-safety') ?>">Reset</a><?php endif; ?>
    <span class="muted small"><?= (int) $p['total'] ?> flag<?= $p['total'] === 1 ? '' : 's' ?></span>
  </form>

  <?php if (!$flags): ?>
    <div class="empty">No abuse flags<?= $f['status'] || $f['type'] || $f['severity'] || $f['q'] ? ' match the current filters' : ' yet — report the first one above' ?>.</div>
  <?php else: ?>
  <div class="table-scroll"><table class="compact">
    <thead><tr>
      <th>Customer</th>
      <th>Type</th>
      <th>Severity</th>
      <th>Title</th>
      <th>Service</th>
      <th>Status</th>
      <th>Reported</th>
      <th class="text-right">Actions</th>
    </tr></thead>
    <tbody>
    <?php foreach ($flags as $fl):
      $cid = (int) $fl['customer_id'];
      $closed = in_array($fl['status'], ['resolved', 'dismissed'], true);
    ?>
      <tr>
        <td>
          <a href="<?= url('/customers/view/' . $cid) ?>"><?= e($fl['business_name'] ?: $fl['full_name']) ?></a>
          <br><small class="muted"><?= e(str_limit((string) $fl['customer_email'], 30)) ?></small>
          <?php if ($fl['customer_status'] === 'disabled'): ?> <?= badge('disabled', 'disabled') ?><?php endif; ?>
        </td>
        <td><span class="badge muted"><?= e($typeLabel((string) $fl['flag_type'])) ?></span></td>
        <td><?= $sevBadge((string) $fl['severity']) ?></td>
        <td class="wrap">
          <b><?= e($fl['title']) ?></b>
          <?php if ($fl['details']): ?><br><small class="muted"><?= e(str_limit($fl['details'], 120)) ?></small><?php endif; ?>
          <?php if ($fl['evidence_url']): ?><br><a class="small" href="<?= e($fl['evidence_url']) ?>" target="_blank" rel="noopener noreferrer">Evidence &#8599;</a><?php endif; ?>
          <?php if ($fl['resolution_note']): ?><br><small class="muted">Resolution: <?= e(str_limit($fl['resolution_note'], 80)) ?></small><?php endif; ?>
        </td>
        <td><?= $fl['service_domain'] ? '<a href="' . url('/customers/view/' . $cid . '?tab=services') . '">' . e($fl['service_domain']) . '</a>' : '<span class="muted">—</span>' ?></td>
        <td><?= $statusBadge((string) $fl['status']) ?><?php if ($closed && $fl['resolved_at']): ?><br><small class="muted"><?= e(date_fmt($fl['resolved_at'])) ?></small><?php endif; ?></td>
        <td><small class="muted"><?= e(date_fmt($fl['created_at'])) ?></small></td>
        <td class="text-right">
          <div class="acct-actions">
            <?php if (!$closed): ?>
              <form method="post" action="<?= e($act((int) $fl['id'], 'status')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="status" value="<?= $fl['status'] === 'open' ? 'under_review' : 'open' ?>"><button class="btn ghost small" type="submit"><?= $fl['status'] === 'open' ? 'Review' : 'Reopen' ?></button></form>
              <details class="more-actions">
                <summary class="btn ghost small">Resolve &#9662;</summary>
                <div class="menu">
                  <form method="post" action="<?= e($act((int) $fl['id'], 'status')) ?>"><?= csrf_field() ?><input type="hidden" name="status" value="resolved"><label>Note (optional)<input type="text" name="resolution_note" maxlength="500" placeholder="Action taken…"></label><button type="submit">Mark resolved</button></form>
                  <form method="post" action="<?= e($act((int) $fl['id'], 'status')) ?>" data-confirm="Dismiss this flag? The report stays on record."><?= csrf_field() ?><input type="hidden" name="status" value="dismissed"><button type="submit">Dismiss…</button></form>
                  <hr>
                  <form method="post" action="<?= e($act((int) $fl['id'], 'delete')) ?>" data-confirm="Permanently delete this abuse flag?" data-confirm-style="danger"><?= csrf_field() ?><button type="submit" class="danger">Delete flag…</button></form>
                </div>
              </details>
            <?php else: ?>
              <form method="post" action="<?= e($act((int) $fl['id'], 'status')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="status" value="open"><button class="btn ghost small" type="submit">Reopen</button></form>
              <form method="post" action="<?= e($act((int) $fl['id'], 'delete')) ?>" data-confirm="Permanently delete this abuse flag?" data-confirm-style="danger"><?= csrf_field() ?><button class="btn ghost small danger" type="submit">Delete</button></form>
            <?php endif; ?>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= view('components.pagination', ['p' => $p], null) ?>
  <?php endif; ?>
</div>
