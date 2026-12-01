<?php
use App\Services\Site\SiteCms;
$heading = (string) ($block['heading'] ?? '');
$body = (string) ($block['body'] ?? '');
?>
<section class="public-section site-prose">
  <?php if ($heading !== ''): ?><h2 class="section-h"><?= e($heading) ?></h2><?php endif; ?>
  <?php if ($body !== ''): ?><div class="prose"><?= SiteCms::formatBody($body) ?></div><?php endif; ?>
</section>
