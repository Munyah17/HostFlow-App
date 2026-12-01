<?php
use App\Services\Site\SiteCms;
$p = SiteCms::payload($block);
$planType = (string) ($p['plan_type'] ?? '');
$heading = (string) ($block['heading'] ?? 'Hosting plans');
$intro = (string) ($block['body'] ?? '');
$plans = SiteCms::plans($planType !== '' ? $planType : null);
$groups = $planType !== ''
    ? [[$planType, $heading, $plans]]
    : [
        ['web', 'Web hosting', array_values(array_filter($plans, fn ($x) => $x['type'] === 'web'))],
        ['nodejs', 'Node.js hosting', array_values(array_filter($plans, fn ($x) => $x['type'] === 'nodejs'))],
        ['vps', 'VPS servers', array_values(array_filter($plans, fn ($x) => $x['type'] === 'vps'))],
        ['email', 'Email hosting', array_values(array_filter($plans, fn ($x) => $x['type'] === 'email'))],
    ];
$typeLabel = ['web' => 'Web hosting', 'nodejs' => 'Node.js hosting', 'email' => 'Email hosting', 'vps' => 'VPS'];
$from = function (array $plan): ?array {
    foreach (['monthly' => 'price_monthly', 'quarterly' => 'price_quarterly', 'semiannual' => 'price_semiannual', 'annual' => 'price_annual'] as $cycle => $col) {
        if ($plan[$col] !== null) {
            return ['cycle' => $cycle, 'price' => (float) $plan[$col]];
        }
    }
    return null;
};
$fromLabel = function (array $f): string {
    return $f['cycle'] === 'monthly'
        ? money($f['price']) . '<small class="muted">/mo</small>'
        : money($f['price']) . '<small class="muted">/' . e(str_replace('ly', '', cycle_label($f['cycle']))) . '</small>';
};
?>
<section class="public-section" id="plans">
  <?php if ($heading !== ''): ?><h2 class="section-h"><?= e($heading) ?></h2><?php endif; ?>
  <?php if ($intro !== ''): ?><div class="prose mb-12"><?= SiteCms::formatBody($intro) ?></div><?php endif; ?>
  <?php if (!$plans): ?>
    <div class="card"><div class="empty">Hosting plans will be listed here soon. Please check back.</div></div>
  <?php endif; ?>
  <?php foreach ($groups as [$type, $label, $list]): ?>
    <?php if (!$list) { continue; } ?>
    <?php if ($planType === ''): ?><h3 class="section-h"><?= e($label) ?></h3><?php endif; ?>
    <div class="plan-grid<?= count($list) >= 3 ? ' three' : '' ?>">
      <?php foreach ($list as $plan): ?>
        <?php $f = $from($plan); ?>
        <div class="plan">
          <div class="plan-top">
            <div>
              <h4><?= e($plan['name']) ?><?= $plan['tagline'] ? ' <span class="badge active">' . e($plan['tagline']) . '</span>' : '' ?></h4>
              <small class="muted"><?= e($typeLabel[$plan['type']] ?? $plan['type']) ?></small>
            </div>
            <strong><?= $f ? $fromLabel($f) : '' ?></strong>
          </div>
          <?php if ($plan['description']): ?><p class="small muted my-8"><?= e($plan['description']) ?></p><?php endif; ?>
          <ul>
            <?php if ($plan['storage_gb'] !== null): ?><li><?= e(rtrim(rtrim(number_format((float) $plan['storage_gb'], 2), '0'), '.')) ?> GB storage</li><?php endif; ?>
            <?php if ($plan['bandwidth_gb'] !== null): ?><li><?= e(rtrim(rtrim(number_format((float) $plan['bandwidth_gb'], 2), '0'), '.')) ?> GB bandwidth</li><?php endif; ?>
            <?php if ($plan['email_accounts'] !== null && (int) $plan['email_accounts'] > 0): ?><li><?= (int) $plan['email_accounts'] ?> email account(s)</li><?php endif; ?>
            <?php foreach (array_slice(array_filter(array_map('trim', explode("\n", (string) $plan['features']))), 0, 4) as $feat): ?><li><?= e($feat) ?></li><?php endforeach; ?>
          </ul>
          <a class="btn primary btn-block" href="<?= url('/order/' . (int) $plan['id']) ?>">Order now</a>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
</section>
