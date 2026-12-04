<?php
$typeLabel = ['web' => 'Web hosting', 'nodejs' => 'Node.js hosting', 'email' => 'Email hosting', 'vps' => 'VPS'];
$groups = [
    ['web', 'Web hosting', array_values(array_filter($plans, fn ($p) => $p['type'] === 'web'))],
    ['nodejs', 'Node.js hosting', array_values(array_filter($plans, fn ($p) => $p['type'] === 'nodejs'))],
    ['vps', 'VPS servers', array_values(array_filter($plans, fn ($p) => $p['type'] === 'vps'))],
    ['email', 'Email hosting', array_values(array_filter($plans, fn ($p) => $p['type'] === 'email'))],
];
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
      <span class="gs-eyebrow">Hosting · Domains · VPS</span>
      <h1>Fast, reliable hosting<br>for your business</h1>
      <div class="gs-lede"><?= e(setting('business_name')) ?> — cPanel hosting with instant activation, secure online payments and automatic renewals.</div>
      <div class="gs-hero-cta"><a class="gs-btn gs-btn-primary" href="#plans">View plans</a><a class="gs-btn gs-btn-ghost" href="<?= url('/login') ?>">Client Portal</a></div>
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

<section class="gs-sec">
  <div class="gs-wrap">
    <div class="gs-sec-head"><h2>Online in four steps</h2></div>
    <div class="gs-steps">
      <div class="gs-step"><span class="gs-num">01</span><h3>Choose a plan</h3><p>Pick the hosting package that fits your project.</p></div>
      <div class="gs-step"><span class="gs-num">02</span><h3>Pay securely</h3><p>Pay online instantly by card or mobile money.</p></div>
      <div class="gs-step"><span class="gs-num">03</span><h3>Instant activation</h3><p>Your cPanel account is created automatically as soon as payment clears.</p></div>
      <div class="gs-step"><span class="gs-num">04</span><h3>Stay online</h3><p>Renewal invoices are generated automatically — never lose your site.</p></div>
    </div>
  </div>
</section>

<section class="gs-sec alt" id="plans">
  <div class="gs-wrap">
    <div class="gs-sec-head"><span class="gs-eyebrow">cPanel Web Hosting</span><h2>Simple plans, powerful hosting.</h2><div class="gs-lede">Every plan runs on SSD storage with cPanel, free SSL and premium email delivery. Upgrade any time.</div></div>
    <?php if (!$plans): ?>
      <div class="card"><div class="empty">Hosting plans will be listed here soon. Please check back.</div></div>
    <?php endif; ?>
    <?php foreach ($groups as [$type, $label, $list]): ?>
      <?php if (!$list) { continue; } ?>
      <h3 class="gs-group-h"><?= e($label) ?></h3>
      <div class="gs-plans<?= count($list) === 1 ? ' n1' : '' ?>">
        <?php foreach ($list as $p): ?>
          <?= view('public.partials.plan-card', ['plan' => $p, 'typeLabel' => $typeLabel[$p['type']] ?? $p['type']], null) ?>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<section class="gs-sec">
  <div class="gs-wrap">
    <div class="gs-cta-final">
      <span class="gs-eyebrow">Get online today</span>
      <h2>Ready to launch your website?</h2>
      <div class="gs-lede">Pick a plan, grab your domain and you could be live within the hour.</div>
      <div class="gs-btns">
        <a class="gs-btn gs-btn-primary" href="<?= url('/register') ?>">Create your account</a>
        <a class="gs-btn gs-btn-ghost" href="#plans">View plans</a>
      </div>
    </div>
  </div>
</section>
