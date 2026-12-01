<?php
use App\Services\Site\SiteCms;
$heading = (string) ($block['heading'] ?? '');
$items = SiteCms::items($block);
?>
<section class="public-section">
  <?php if ($heading !== ''): ?><h2 class="section-h"><?= e($heading) ?></h2><?php endif; ?>
  <div class="faq-list">
    <?php foreach ($items as $item): ?>
      <details>
        <summary><?= e($item['title']) ?></summary>
        <p><?= e($item['body']) ?></p>
      </details>
    <?php endforeach; ?>
  </div>
</section>
