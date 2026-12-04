<?php
use App\Services\Site\SiteCms;
$heading = (string) ($block['heading'] ?? '');
$items = SiteCms::items($block);
?>
<section class="gs-sec<?= !empty($alt) ? ' alt' : '' ?>">
  <div class="gs-wrap">
    <?php if ($heading !== ''): ?>
      <div class="gs-sec-head"><h2><?= e($heading) ?></h2></div>
    <?php endif; ?>
    <div class="gs-steps">
      <?php foreach ($items as $i => $item): ?>
        <div class="gs-step">
          <span class="gs-num"><?= str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) ?></span>
          <h3><?= e($item['title']) ?></h3>
          <?php if ($item['body'] !== ''): ?><p><?= e($item['body']) ?></p><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
