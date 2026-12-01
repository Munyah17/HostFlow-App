<?php
use App\Services\Site\SiteCms;
$p = SiteCms::payload($block);
$heading = (string) ($block['heading'] ?? '');
$body = (string) ($block['body'] ?? '');
$eyebrow = (string) ($p['eyebrow'] ?? '');
$primaryLabel = (string) ($p['primary_label'] ?? '');
$primaryUrl = (string) ($p['primary_url'] ?? '');
$secondaryLabel = (string) ($p['secondary_label'] ?? '');
$secondaryUrl = (string) ($p['secondary_url'] ?? '');
?>
<div class="public-hero">
  <?php if ($eyebrow !== ''): ?><div class="hero-eyebrow"><?= e($eyebrow) ?></div><?php endif; ?>
  <?php if ($heading !== ''): ?><h1><?= nl2br(e($heading)) ?></h1><?php endif; ?>
  <?php if ($body !== ''): ?><p><?= SiteCms::formatBody($body) ?></p><?php endif; ?>
  <?php if ($primaryLabel !== '' || $secondaryLabel !== ''): ?>
    <div class="actions">
      <?php if ($primaryLabel !== ''): ?><a class="btn primary" href="<?= e(public_href($primaryUrl ?: '#')) ?>"><?= e($primaryLabel) ?></a><?php endif; ?>
      <?php if ($secondaryLabel !== ''): ?><a class="btn ghost" href="<?= e(public_href($secondaryUrl ?: '#')) ?>"><?= e($secondaryLabel) ?></a><?php endif; ?>
    </div>
  <?php endif; ?>
</div>
