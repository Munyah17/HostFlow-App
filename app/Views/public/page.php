<?php
use App\Services\Site\SiteCms;
$blocks = $page['blocks'] ?? [];
if (!$blocks): ?>
  <div class="card"><div class="empty">This page has no sections yet.</div></div>
<?php else: ?>
  <?php $i = 0; foreach ($blocks as $block): $i++; ?>
    <?php
      $type = (string) ($block['type'] ?? '');
      if (!isset(SiteCms::TYPES[$type])) {
          continue;
      }
      echo view('public.blocks.' . $type, ['block' => $block, 'page' => $page, 'alt' => ($i % 2 === 0)], null);
    ?>
  <?php endforeach; ?>
<?php endif; ?>
