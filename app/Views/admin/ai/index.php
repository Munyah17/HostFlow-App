<?= view('components.heading', [
    'title' => 'AI usage',
    'subtitle' => 'VibeCoder usage across all clients (last 30 days)',
    'actions' => '<a class="btn ghost" href="' . url('/settings/ai') . '">AI settings</a>',
], null) ?>

<div class="stats four">
  <div class="stat"><span>Requests today</span><strong><?= number_format((int) $today['requests']) ?></strong><small><?= number_format((int) $today['tokens'] / 1000, 1) ?>k tokens</small></div>
  <div class="stat"><span>Requests (30d)</span><strong><?= number_format((int) $stats['requests']) ?></strong><small><?= number_format(((int) $stats['tokens_in'] + (int) $stats['tokens_out']) / 1000, 1) ?>k tokens</small></div>
  <div class="stat"><span>Active customers</span><strong><?= (int) $stats['customers'] ?></strong><small>Used AI in 30 days</small></div>
  <div class="stat"><span>BYOK keys</span><strong><?= array_sum(array_map(fn ($k) => (int) $k['n'], array_filter($keys, fn ($k) => $k['status'] === 'active'))) ?></strong><small>active customer keys</small></div>
</div>

<div class="columns">
  <div class="card">
    <div class="card-head"><h3>By customer</h3></div>
    <?php if (!$byCustomer): ?><div class="empty">No AI usage yet.</div><?php else: ?>
    <div class="table-scroll"><table>
      <thead><tr><th>Customer</th><th>Providers</th><th class="text-right">Requests</th><th class="text-right">Tokens</th></tr></thead>
      <tbody>
      <?php foreach ($byCustomer as $c): ?>
        <tr>
          <td><a href="<?= url('/customers/view/' . $c['id']) ?>"><?= e($c['business_name'] ?: $c['full_name']) ?></a><br><small class="muted"><?= e($c['email']) ?></small></td>
          <td><?= (int) $c['providers'] ?></td>
          <td class="text-right"><?= number_format((int) $c['requests']) ?></td>
          <td class="text-right"><?= number_format((int) $c['tokens'] / 1000, 1) ?>k</td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
  <div class="card">
    <div class="card-head"><h3>By model</h3></div>
    <?php if (!$byModel): ?><div class="empty">No usage yet.</div><?php else: ?>
    <div class="table-scroll"><table>
      <thead><tr><th>Provider</th><th>Model</th><th class="text-right">Requests</th><th class="text-right">Tokens</th></tr></thead>
      <tbody>
      <?php foreach ($byModel as $m): ?>
        <tr><td><?= e($m['provider']) ?></td><td class="wrap"><?= e($m['model']) ?></td><td class="text-right"><?= number_format((int) $m['requests']) ?></td><td class="text-right"><?= number_format((int) $m['tokens'] / 1000, 1) ?>k</td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
    <h4>BYOK keys by status</h4>
    <?php if (!$keys): ?><div class="empty">No customer keys yet.</div><?php else: ?>
    <div class="events">
      <?php foreach ($keys as $k): ?><div><b><?= e($k['provider']) ?></b> · <?= e($k['status']) ?><small><?= (int) $k['n'] ?> key(s)</small></div><?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>
