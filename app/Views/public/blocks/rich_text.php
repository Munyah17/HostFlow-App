<?php
use App\Services\Site\SiteCms;
$heading = (string) ($block['heading'] ?? '');
$body = (string) ($block['body'] ?? '');
?>
<section class="gs-sec<?= !empty($alt) ? ' alt' : '' ?>">
  <div class="gs-wrap">
    <?php if ($heading !== ''): ?>
      <div class="gs-sec-head"><h2><?= e($heading) ?></h2></div>
    <?php endif; ?>
    <?php if ($body !== ''): ?><div class="gs-prose"><?= SiteCms::formatBody($body) ?></div><?php endif; ?>
  </div>
</section>
