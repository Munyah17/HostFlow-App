<?php
use App\Services\Site\SiteCms;
$p = SiteCms::payload($block);
$heading = (string) ($block['heading'] ?? '');
$body = (string) ($block['body'] ?? '');
$eyebrow = (string) ($p['eyebrow'] ?? '');
$primaryLabel = (string) ($p['primary_label'] ?? '');
$primaryUrl = (string) ($p['primary_url'] ?? '');
$secondaryLabel = (string) ($p['secondary_label'] ?? '');
$secondaryUrl = (string) ($p['secondary_url'] ?? '');
$siteHost = '';
$bw = trim((string) setting('business_website'));
if ($bw !== '') {
    $siteHost = (string) (parse_url(str_contains($bw, '://') ? $bw : 'https://' . $bw, PHP_URL_HOST) ?: $bw);
}
if ($siteHost === '') {
    $siteHost = 'yourbusiness.com';
}
?>
<section class="gs-hero">
  <svg class="gs-hero-arc" viewBox="0 0 1200 460" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
    <defs><linearGradient id="gs-ag" x1="0" x2="1">
      <stop offset="0" stop-color="#0E8FB0" stop-opacity="0"/>
      <stop offset=".5" stop-color="#0E8FB0" stop-opacity=".5"/>
      <stop offset="1" stop-color="#1D5FD6" stop-opacity="0"/></linearGradient></defs>
    <path d="M-60 410 Q 600 40 1260 410" fill="none" stroke="url(#gs-ag)" stroke-width="1.2"/>
    <path d="M-60 450 Q 600 130 1260 450" fill="none" stroke="url(#gs-ag)" stroke-width="1" opacity=".5"/>
  </svg>
  <div class="gs-wrap gs-hero-grid">
    <div class="gs-hero-left">
      <?php if ($eyebrow !== ''): ?><span class="gs-eyebrow"><?= e($eyebrow) ?></span><?php endif; ?>
      <?php if ($heading !== ''): ?><h1><?= nl2br(e($heading)) ?></h1><?php endif; ?>
      <?php if ($body !== ''): ?><div class="gs-lede"><?= SiteCms::formatBody($body) ?></div><?php endif; ?>
      <?php if ($primaryLabel !== '' || $secondaryLabel !== ''): ?>
        <div class="gs-hero-cta">
          <?php if ($primaryLabel !== ''): ?><a class="gs-btn gs-btn-primary" href="<?= e(public_href($primaryUrl ?: '#')) ?>"><?= e($primaryLabel) ?></a><?php endif; ?>
          <?php if ($secondaryLabel !== ''): ?><a class="gs-btn gs-btn-ghost" href="<?= e(public_href($secondaryUrl ?: '#')) ?>"><?= e($secondaryLabel) ?></a><?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
    <div class="gs-hero-visual" aria-hidden="true">
      <div class="gs-hv-card">
        <div class="gs-hv-head"><span class="gs-hv-dot"></span><span class="gs-hv-url"><?= e($siteHost) ?></span></div>
        <div class="gs-hv-grid">
          <div><b>cPanel</b><span>CONTROL</span></div>
          <div><b>SSL</b><span>SECURITY</span></div>
          <div><b>24/7</b><span>SUPPORT</span></div>
        </div>
        <div class="gs-hv-bars"><i style="height:35%"></i><i style="height:55%"></i><i style="height:40%"></i><i class="hi" style="height:75%"></i><i style="height:60%"></i><i class="hi" style="height:95%"></i><i style="height:70%"></i><i class="hi" style="height:88%"></i></div>
      </div>
      <span class="gs-hv-pill gs-hv-p1"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="m5 13 4 4L19 7"/></svg>Free SSL included</span>
      <span class="gs-hv-pill gs-hv-p2"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3 5 6v6c0 4 3 7 7 9 4-2 7-5 7-9V6l-7-3Z"/></svg>Local support</span>
    </div>
  </div>
</section>
