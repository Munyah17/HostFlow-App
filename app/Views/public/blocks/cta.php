<?php
use App\Services\Site\SiteCms;
$p = SiteCms::payload($block);
$heading = (string) ($block['heading'] ?? '');
$body = (string) ($block['body'] ?? '');
$label = (string) ($p['button_label'] ?? $p['primary_label'] ?? 'Get started');
$url = (string) ($p['button_url'] ?? $p['primary_url'] ?? '/register');
?>
<section class="gs-sec<?= !empty($alt) ? ' alt' : '' ?>">
  <div class="gs-wrap">
    <div class="gs-band">
      <div>
        <?php if ($heading !== ''): ?><h2><?= e($heading) ?></h2><?php endif; ?>
        <?php if ($body !== ''): ?><div class="gs-lede"><?= SiteCms::formatBody($body) ?></div><?php endif; ?>
      </div>
      <a class="gs-btn gs-btn-primary" href="<?= e(public_href($url)) ?>"><?= e($label) ?></a>
    </div>
  </div>
</section>
