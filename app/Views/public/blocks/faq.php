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
    <div class="gs-faq">
      <?php foreach ($items as $item): ?>
        <details>
          <summary><?= e($item['title']) ?></summary>
          <p><?= e($item['body']) ?></p>
        </details>
      <?php endforeach; ?>
    </div>
  </div>
</section>
