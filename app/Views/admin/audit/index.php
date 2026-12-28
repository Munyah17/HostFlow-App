<?= view('components.heading', [
    'title' => 'Activity log',
    'subtitle' => 'Unified audit of user actions, requests, sessions, automation, webhooks and external API calls',
    'actions' => '<a class="btn ghost" href="' . url('/system-health') . '">System Health</a>',
], null) ?>

<?php if (!$schemaReady): ?>
  <div class="alert warning"><b>Full event logging needs a database update.</b><p>The legacy activity log is still available below. Apply the pending migration from <a href="<?= url('/settings/system') ?>">System & updates</a> to enable categories, statuses, sessions, response codes, durations and external API events.</p></div>
<?php endif; ?>

<?php if ($summary): ?>
<div class="stats four">
  <div class="stat"><span>Events · last 24h</span><strong><?= number_format((int) ($summary['total'] ?? 0)) ?></strong><small>All categories</small></div>
  <div class="stat"><span>Failures</span><strong><?= number_format((int) ($summary['failed'] ?? 0)) ?></strong><small><?= number_format((int) ($summary['warnings'] ?? 0)) ?> warnings</small></div>
  <div class="stat"><span>External API calls</span><strong><?= number_format((int) ($summary['api_calls'] ?? 0)) ?></strong><small>Integrations and payment gateways</small></div>
  <div class="stat"><span>Active sessions</span><strong><?= number_format((int) ($summary['sessions'] ?? 0)) ?></strong><small>Distinct signed-in/browser sessions</small></div>
</div>

<div class="card">
  <div class="card-head"><h3>Recent activity summary</h3><p>Newest eight events across the whole system</p></div>
  <?php if (!$recent): ?>
    <div class="empty">No activity recorded yet.</div>
  <?php else: ?>
    <div class="events activity-summary">
      <?php foreach ($recent as $event): ?>
        <div>
          <b>
            <?= badge($event['status'] ?? 'success') ?>
            <span class="mono"><?= e($event['action']) ?></span>
          </b>
          <small>
            <?= e(datetime_fmt($event['created_at'])) ?> · <?= e($categories[$event['category'] ?? 'audit'] ?? ucfirst((string) ($event['category'] ?? 'audit'))) ?> · <?= e($event['user_name'] ?: 'System') ?>
            <?php if (($event['method'] ?? null) || ($event['path'] ?? null)): ?> · <span class="mono"><?= e(trim(($event['method'] ?? '') . ' ' . ($event['path'] ?? ''))) ?></span><?php endif; ?>
            <?php if ($event['status_code'] ?? null): ?> · HTTP <?= (int) $event['status_code'] ?><?php endif; ?>
          </small>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-head">
    <div><h3>Full audit log</h3><p>Search and filter the complete event history</p></div>
    <?php if ($q || $entity || $category || $status || $from || $to): ?><a class="btn small ghost" href="<?= url('/activity-log') ?>">Clear filters</a><?php endif; ?>
  </div>

  <form class="filters audit-filters" method="get" action="<?= url('/activity-log') ?>">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search action, user, details, path, IP or session…" aria-label="Search event logs">
    <select name="category" data-autosubmit aria-label="Category" <?= !$schemaReady ? 'disabled' : '' ?>>
      <option value="">All categories</option>
      <?php foreach ($categories as $key => $label): ?>
        <option value="<?= e($key) ?>" <?= $category === $key ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="status" data-autosubmit aria-label="Status" <?= !$schemaReady ? 'disabled' : '' ?>>
      <option value="">All statuses</option>
      <?php foreach ($statuses as $st): ?>
        <option value="<?= e($st) ?>" <?= $status === $st ? 'selected' : '' ?>><?= e(status_label($st)) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="entity" data-autosubmit aria-label="Entity">
      <option value="">All entities</option>
      <?php foreach ($entityTypes as $en): ?>
        <option value="<?= e($en) ?>" <?= $entity === $en ? 'selected' : '' ?>><?= e(ucfirst(str_replace('_', ' ', $en))) ?></option>
      <?php endforeach; ?>
    </select>
    <label class="filter-date"><span>From</span><input type="datetime-local" name="from" value="<?= e($from) ?>" aria-label="From date and time"></label>
    <label class="filter-date"><span>To</span><input type="datetime-local" name="to" value="<?= e($to) ?>" aria-label="To date and time"></label>
    <button class="btn ghost" type="submit">Filter</button>
  </form>

  <?php if (!$logs): ?>
    <div class="empty">No events match these filters.<?= $q || $entity || $category || $status || $from || $to ? ' <a href="' . url('/activity-log') . '">Clear filters</a>.' : '' ?></div>
  <?php else: ?>
  <div class="table-scroll"><table class="audit-table">
    <thead><tr><th>Time</th><th>Actor / session</th><th>Category</th><th>Event / request</th><th>Status</th><th>Entity</th><th>Details</th><th>IP / agent</th></tr></thead>
    <tbody>
    <?php foreach ($logs as $l): ?>
      <?php
        $eventCategory = (string) ($l['category'] ?? 'audit');
        $eventStatus = (string) ($l['status'] ?? 'success');
        $details = (string) ($l['details'] ?? '');
        $sessionHash = (string) ($l['session_hash'] ?? '');
      ?>
      <tr>
        <td><small><?= datetime_fmt($l['created_at']) ?></small></td>
        <td>
          <?= e($l['user_name'] ?: 'System') ?>
          <?php if ($sessionHash): ?><br><small class="muted mono" title="Hashed session identifier"><?= e(substr($sessionHash, 0, 14)) ?>…</small><?php endif; ?>
        </td>
        <td><small><?= e($categories[$eventCategory] ?? ucfirst($eventCategory)) ?></small></td>
        <td class="wrap">
          <span class="mono"><?= e($l['action']) ?></span>
          <?php if (($l['method'] ?? null) || ($l['path'] ?? null)): ?>
            <br><small class="muted mono"><?= e(trim((string) ($l['method'] ?? '') . ' ' . (string) ($l['path'] ?? ''))) ?></small>
          <?php endif; ?>
          <?php if (($l['status_code'] ?? null) || ($l['duration_ms'] ?? null) !== null): ?>
            <br><small class="muted"><?= ($l['status_code'] ?? null) ? 'HTTP ' . (int) $l['status_code'] : '' ?><?= ($l['status_code'] ?? null) && ($l['duration_ms'] ?? null) !== null ? ' · ' : '' ?><?= ($l['duration_ms'] ?? null) !== null ? (int) $l['duration_ms'] . ' ms' : '' ?></small>
          <?php endif; ?>
        </td>
        <td><?= badge($eventStatus) ?></td>
        <td><small><?= ($l['entity_type'] ?? null) ? e($l['entity_type']) . ($l['entity_id'] ? ' #' . (int) $l['entity_id'] : '') : '—' ?></small></td>
        <td class="wrap audit-details">
          <?php if ($details === ''): ?>
            <small class="muted">—</small>
          <?php elseif (mb_strlen($details) <= 130): ?>
            <small class="muted"><?= e($details) ?></small>
          <?php else: ?>
            <details class="log-detail"><summary><small class="muted"><?= e(str_limit($details, 130)) ?></small></summary><pre><?= e($details) ?></pre></details>
          <?php endif; ?>
        </td>
        <td>
          <small class="muted mono"><?= e($l['ip'] ?: '') ?></small>
          <?php if ($l['user_agent'] ?? null): ?><br><small class="muted" title="<?= e($l['user_agent']) ?>"><?= e(str_limit($l['user_agent'], 34)) ?></small><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= view('components.pagination', ['p' => $p], null) ?>
  <?php endif; ?>
</div>
