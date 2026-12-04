<?php
use App\Services\Site\SiteCms;
$heading = (string) ($block['heading'] ?? '');
$eyebrow = (string) (SiteCms::payload($block)['eyebrow'] ?? '');
$items = SiteCms::items($block);
$icons = [
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="4" width="18" height="7" rx="1.5"/><rect x="3" y="13" width="18" height="7" rx="1.5"/><path d="M7 7.5h.01M7 16.5h.01"/></svg>',
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 3 5 6v6c0 4 3 7 7 9 4-2 7-5 7-9V6l-7-3Z"/><path d="m9 12 2 2 4-4"/></svg>',
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg>',
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/></svg>',
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 12a8 8 0 0 1 8-8v3M20 12a8 8 0 0 1-8 8v-3"/><path d="m9 7-3 3 3 3M15 17l3-3-3-3"/></svg>',
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 13a8 8 0 0 1 16 0v4a2 2 0 0 1-2 2h-2v-5h4M6 14H4v5h2Z"/></svg>',
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="12" r="9"/><path d="M3.5 12h17M12 3a14 14 0 0 1 0 18 14 14 0 0 1 0-18Z"/></svg>',
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>',
];
?>
<section class="gs-sec<?= !empty($alt) ? ' alt' : '' ?>">
  <div class="gs-wrap">
    <?php if ($heading !== ''): ?>
      <div class="gs-sec-head">
        <?php if ($eyebrow !== ''): ?><span class="gs-eyebrow"><?= e($eyebrow) ?></span><?php endif; ?>
        <h2><?= e($heading) ?></h2>
      </div>
    <?php endif; ?>
    <div class="gs-feats">
      <?php foreach ($items as $i => $item): ?>
        <div class="gs-feat<?= $i % 2 === 1 ? ' cool' : '' ?>">
          <div class="gs-ico"><?= $icons[$i % count($icons)] ?></div>
          <h3><?= e($item['title']) ?></h3>
          <?php if ($item['body'] !== ''): ?><p><?= e($item['body']) ?></p><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
