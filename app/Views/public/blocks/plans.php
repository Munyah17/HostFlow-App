<?php
use App\Services\Site\SiteCms;
$p = SiteCms::payload($block);
$planType = (string) ($p['plan_type'] ?? '');
$heading = (string) ($block['heading'] ?? 'Hosting plans');
$intro = (string) ($block['body'] ?? '');
$eyebrow = (string) ($p['eyebrow'] ?? '');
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
?>
<section class="gs-sec<?= !empty($alt) ? ' alt' : '' ?>" id="plans">
  <div class="gs-wrap">
    <?php if ($heading !== ''): ?>
      <div class="gs-sec-head">
        <?php if ($eyebrow !== ''): ?><span class="gs-eyebrow"><?= e($eyebrow) ?></span><?php endif; ?>
        <h2><?= e($heading) ?></h2>
        <?php if ($intro !== ''): ?><div class="gs-lede"><?= SiteCms::formatBody($intro) ?></div><?php endif; ?>
      </div>
    <?php endif; ?>
    <?php if (!$plans): ?>
      <div class="card"><div class="empty">Hosting plans will be listed here soon. Please check back.</div></div>
    <?php endif; ?>
    <?php foreach ($groups as [$type, $label, $list]): ?>
      <?php if (!$list) { continue; } ?>
      <?php if ($planType === ''): ?><h3 class="gs-group-h"><?= e($label) ?></h3><?php endif; ?>
      <div class="gs-plans<?= count($list) === 1 ? ' n1' : '' ?>">
        <?php foreach ($list as $plan): ?>
          <?= view('public.partials.plan-card', ['plan' => $plan, 'typeLabel' => $typeLabel[$plan['type']] ?? $plan['type']], null) ?>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>
</section>
