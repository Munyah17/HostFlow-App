<?php
use App\Services\Site\SiteCms;
$heading = (string) ($block['heading'] ?? '');
$items = SiteCms::items($block);
?>
<section class="public-section">
  <?php if ($heading !== ''): ?><h2 class="section-h"><?= e($heading) ?></h2><?php endif; ?>
  <div class="steps-row">
    <?php foreach ($items as $i => $item): ?>
      <div class="step">
        <span class="num"><?= $i + 1 ?></span>
        <b><?= e($item['title']) ?></b>
        <?php if ($item['body'] !== ''): ?><span><?= e($item['body']) ?></span><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</section>
