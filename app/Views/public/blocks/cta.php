<?php
use App\Services\Site\SiteCms;
$p = SiteCms::payload($block);
$heading = (string) ($block['heading'] ?? '');
$body = (string) ($block['body'] ?? '');
$label = (string) ($p['button_label'] ?? $p['primary_label'] ?? 'Get started');
$url = (string) ($p['button_url'] ?? $p['primary_url'] ?? '/register');
?>
<section class="site-cta">
  <?php if ($heading !== ''): ?><h2><?= e($heading) ?></h2><?php endif; ?>
  <?php if ($body !== ''): ?><p><?= SiteCms::formatBody($body) ?></p><?php endif; ?>
  <a class="btn primary" href="<?= e(public_href($url)) ?>"><?= e($label) ?></a>
</section>
