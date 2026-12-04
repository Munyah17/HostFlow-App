<?php
// Shared public plan card (G-Space style). Expects $plan (hosting_plans row) and $typeLabel (string).
$from = function (array $plan): ?array {
    foreach (['monthly' => 'price_monthly', 'quarterly' => 'price_quarterly', 'semiannual' => 'price_semiannual', 'annual' => 'price_annual'] as $cycle => $col) {
        if ($plan[$col] !== null) {
            return ['cycle' => $cycle, 'price' => (float) $plan[$col]];
        }
    }
    return null;
};
$f = $from($plan);
$priceHtml = '';
if ($f) {
    $priceHtml = $f['cycle'] === 'monthly'
        ? money($f['price']) . '<small> /mo</small>'
        : money($f['price']) . '<small> /' . e(str_replace('ly', '', cycle_label($f['cycle']))) . '</small>';
}
$popular = trim((string) ($plan['tagline'] ?? '')) !== '';
$check = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="m5 13 4 4L19 7"/></svg>';
$points = [];
if ($plan['storage_gb'] !== null) {
    $points[] = e(rtrim(rtrim(number_format((float) $plan['storage_gb'], 2), '0'), '.')) . ' GB storage';
}
if ($plan['bandwidth_gb'] !== null) {
    $points[] = e(rtrim(rtrim(number_format((float) $plan['bandwidth_gb'], 2), '0'), '.')) . ' GB bandwidth';
}
if ($plan['email_accounts'] !== null && (int) $plan['email_accounts'] > 0) {
    $points[] = (int) $plan['email_accounts'] . ' email account(s)';
}
foreach (array_filter(array_map('trim', explode("\n", (string) $plan['features']))) as $feat) {
    $points[] = e($feat);
}
$visible = array_slice($points, 0, 5);
$hiddenCount = count($points) - count($visible);
?>
<div class="gs-plan<?= $popular ? ' pop' : '' ?>">
  <?php if ($popular): ?><div class="gs-ribbon"><?= e($plan['tagline']) ?></div><?php endif; ?>
  <h3><?= e($plan['name']) ?></h3>
  <div class="gs-sub"><?= e($typeLabel) ?></div>
  <?php if ($plan['description']): ?><div class="gs-desc"><?= e($plan['description']) ?></div><?php endif; ?>
  <div class="gs-price"><?= $priceHtml ?></div>
  <ul>
    <?php foreach ($visible as $point): ?><li><?= $check ?><?= $point ?></li><?php endforeach; ?>
  </ul>
  <?php if ($hiddenCount > 0): ?>
    <a class="gs-plan-more" href="<?= url('/order/' . (int) $plan['id']) ?>">View all <?= count($points) ?> features</a>
  <?php endif; ?>
  <a class="gs-btn <?= $popular ? 'gs-btn-primary' : 'gs-btn-ghost' ?> gs-btn-block" href="<?= url('/order/' . (int) $plan['id']) ?>">Order now</a>
</div>
