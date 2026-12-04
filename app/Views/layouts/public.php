<?php
use App\Core\Auth;
use App\Services\Site\SiteCms;
use App\Services\Site\SiteHosts;

$businessName = hostflow_installed() && \App\Core\Database::isConnected() ? setting('business_name') : 'Global Space Web Hosting';
$tagline = hostflow_installed() && \App\Core\Database::isConnected() ? (string) setting('site_tagline', '') : '';
$footerLine = hostflow_installed() && \App\Core\Database::isConnected() ? (string) setting('site_footer', '') : '';
$businessPhone = hostflow_installed() && \App\Core\Database::isConnected() ? (string) setting('business_phone') : '';
$businessEmail = hostflow_installed() && \App\Core\Database::isConnected() ? (string) setting('business_email') : '';
$businessAddress = hostflow_installed() && \App\Core\Database::isConnected() ? (string) setting('business_address') : '';
$headerMenu = [];
$footerMenu = [];
try {
    $menus = SiteCms::menus();
    $headerMenu = $menus['header'] ?? [];
    $footerMenu = $menus['footer'] ?? [];
} catch (\Throwable) {
}
if (!$headerMenu) {
    $headerMenu = [
        ['label' => 'Hosting', 'url' => '/#plans'],
        ['label' => 'Contact', 'url' => '/contact'],
    ];
}
$clientLogin = SiteHosts::url('client', '/login');
$adminLogin = SiteHosts::url('admin', '/login');
$registerUrl = SiteHosts::url('client', '/register');
$allowRegister = hostflow_installed() && \App\Services\Settings::bool('allow_registration');
$path = \App\Core\Request::path();
$logoMark = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="7" rx="1.5"/><rect x="3" y="13" width="18" height="7" rx="1.5"/><path d="M7 7.5h.01M7 16.5h.01"/></svg>';
$burgerIcon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 6h16M4 12h16M4 18h16"/></svg>';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php if (!empty($metaDescription)): ?><meta name="description" content="<?= e($metaDescription) ?>"><?php endif; ?>
<title><?= e($title ?? 'Home') ?> — <?= e($businessName) ?></title>
<script src="<?= asset('js/theme.js') ?>"></script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;500;600;700&family=IBM+Plex+Sans:wght@400;500;600&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('css/mockup-base.css') ?>">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<link rel="stylesheet" href="<?= asset('css/theme.css') ?>">
<link rel="stylesheet" href="<?= asset('css/site.css') ?>">
</head>
<body class="site-body">
<header class="gs-nav">
  <input class="gs-nav-toggle" id="gs-nav-toggle" type="checkbox" aria-hidden="true">
  <div class="gs-wrap gs-nav-in">
    <a class="gs-brand" href="<?= url('/') ?>"><span class="gs-logo-mark" aria-hidden="true"><?= $logoMark ?></span><span class="gs-brand-text"><?= e($businessName) ?></span></a>
    <nav class="gs-nav-links" aria-label="Main">
      <?php foreach ($headerMenu as $item): ?>
        <?php $href = public_href((string) $item['url']); $active = $path === SiteCms::normalizePathForNav((string) $item['url']); ?>
        <a href="<?= e($href) ?>" class="<?= $active ? 'is-active' : '' ?>"><?= e($item['label']) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="gs-nav-right">
      <button type="button" class="theme-toggle gs-icon-btn" aria-label="Toggle dark mode"></button>
      <?php if (Auth::isClient()): ?>
        <a class="gs-btn gs-btn-ghost gs-btn-sm" href="<?= e(SiteHosts::url('client', '/client')) ?>">Client Portal</a>
      <?php else: ?>
        <a class="gs-btn gs-btn-ghost gs-btn-sm" href="<?= e($clientLogin) ?>">Client Portal</a>
      <?php endif; ?>
      <?php if ($allowRegister && !Auth::check()): ?>
        <a class="gs-btn gs-btn-primary gs-btn-sm gs-nav-signup" href="<?= e($registerUrl) ?>">Create account</a>
      <?php endif; ?>
      <label class="gs-icon-btn gs-burger" for="gs-nav-toggle" aria-label="Open menu" role="button" tabindex="0"><?= $burgerIcon ?></label>
    </div>
  </div>
  <nav class="gs-mnav" aria-label="Mobile">
    <?php foreach ($headerMenu as $item): ?>
      <?php $href = public_href((string) $item['url']); $active = $path === SiteCms::normalizePathForNav((string) $item['url']); ?>
      <a href="<?= e($href) ?>" class="<?= $active ? 'is-active' : '' ?>"><?= e($item['label']) ?></a>
    <?php endforeach; ?>
    <?php if (Auth::isStaff()): ?>
      <a href="<?= e($adminLogin) ?>">Admin</a>
    <?php elseif (Auth::isClient()): ?>
      <a href="<?= e(SiteHosts::url('client', '/client')) ?>">Client Portal</a>
    <?php else: ?>
      <a href="<?= e($clientLogin) ?>">Client Portal</a>
    <?php endif; ?>
    <?php if ($allowRegister && !Auth::check()): ?>
      <a href="<?= e($registerUrl) ?>">Create account</a>
    <?php endif; ?>
  </nav>
</header>
<main class="gs-main">
  <?= view('components.flash', [], null) ?>
  <?= $content ?>
</main>
<footer class="gs-foot">
  <div class="gs-wrap">
    <div class="gs-foot-grid">
      <div class="gs-foot-brand">
        <span class="gs-logo-mark" aria-hidden="true"><?= $logoMark ?></span>
        <span class="gs-brand-text"><?= e($businessName) ?></span>
        <p class="gs-foot-note"><?= e($footerLine !== '' ? $footerLine : ($tagline ?: 'cPanel hosting, domains, email and web design.')) ?></p>
        <?php if ($businessPhone || $businessEmail || $businessAddress): ?>
        <div class="gs-foot-contact">
          <?php if ($businessPhone): ?><a href="tel:<?= e(preg_replace('/[^+0-9]/', '', $businessPhone)) ?>"><?= e($businessPhone) ?></a><?php endif; ?>
          <?php if ($businessEmail): ?><a href="mailto:<?= e($businessEmail) ?>"><?= e($businessEmail) ?></a><?php endif; ?>
          <?php if ($businessAddress): ?><span><?= nl2br(e($businessAddress)) ?></span><?php endif; ?>
        </div>
        <?php endif; ?>
      </div>
      <div class="gs-foot-col">
        <h4>Explore</h4>
        <?php foreach ($footerMenu as $item): ?>
          <a href="<?= e(public_href((string) $item['url'])) ?>"><?= e($item['label']) ?></a>
        <?php endforeach; ?>
      </div>
      <div class="gs-foot-col">
        <h4>Account</h4>
        <a href="<?= e($clientLogin) ?>">Client Portal</a>
        <?php if ($allowRegister && !Auth::check()): ?><a href="<?= e($registerUrl) ?>">Create account</a><?php endif; ?>
        <?php if (Auth::isStaff()): ?><a href="<?= e($adminLogin) ?>">Admin</a><?php endif; ?>
      </div>
      <div class="gs-foot-col">
        <h4>Support</h4>
        <a href="<?= e(public_href('/contact')) ?>">Contact us</a>
        <a href="<?= e($clientLogin) ?>">Open a ticket</a>
      </div>
    </div>
    <div class="gs-foot-bottom">&copy; <?= date('Y') ?> <?= e($businessName) ?>. All rights reserved.</div>
  </div>
</footer>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
