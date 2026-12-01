<?php
use App\Services\Site\SiteCms;
$heading = (string) ($block['heading'] ?? '');
$items = SiteCms::items($block);
?>
<section class="public-section">
  <?php if ($heading !== ''): ?><h2 class="section-h"><?= e($heading) ?></h2><?php endif; ?>
  <div class="feature-grid">
    <?php foreach ($items as $item): ?>
      <div class="feature-card">
        <h3><?= e($item['title']) ?></h3>
        <?php if ($item['body'] !== ''): ?><p><?= e($item['body']) ?></p><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</section>
