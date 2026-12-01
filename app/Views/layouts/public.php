<?php
use App\Core\Auth;
use App\Services\Site\SiteCms;
use App\Services\Site\SiteHosts;

$businessName = hostflow_installed() && \App\Core\Database::isConnected() ? setting('business_name') : 'Global Space Web Hosting';
$tagline = hostflow_installed() && \App\Core\Database::isConnected() ? (string) setting('site_tagline', '') : '';
$footerLine = hostflow_installed() && \App\Core\Database::isConnected() ? (string) setting('site_footer', '') : '';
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
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Sora:wght@600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('css/mockup-base.css') ?>">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<link rel="stylesheet" href="<?= asset('css/theme.css') ?>">
</head>
<body class="site-body">
<header class="public-top">
  <a class="brand" href="<?= url('/') ?>"><span class="logo-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="7" rx="1.5"/><rect x="3" y="13" width="18" height="7" rx="1.5"/><path d="M7 7.5h.01M7 16.5h.01"/></svg></span><span class="brand-text"><?= e($businessName) ?><?php if ($tagline): ?><small><?= e(mb_strtoupper($tagline)) ?></small><?php endif; ?></span></a>
  <input class="public-nav-toggle" id="public-nav-toggle" type="checkbox" aria-hidden="true">
  <label class="public-burger" for="public-nav-toggle" aria-label="Open menu">☰</label>
  <nav>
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
    <button type="button" class="theme-toggle ghost" aria-label="Toggle dark mode"></button>
    <?php if ($allowRegister && !Auth::check()): ?>
      <a class="btn primary small" href="<?= e($registerUrl) ?>">Create account</a>
    <?php endif; ?>
  </nav>
</header>
<main class="public-main">
  <?= view('components.flash', [], null) ?>
  <?= $content ?>
</main>
<footer class="public-foot">
  <div class="public-foot-inner">
    <div>
      <strong><?= e($businessName) ?></strong>
      <p><?= e($footerLine !== '' ? $footerLine : ($tagline ?: 'Hosting · Domains · VPS')) ?></p>
    </div>
    <nav>
      <?php foreach ($footerMenu as $item): ?>
        <a href="<?= e(public_href((string) $item['url'])) ?>"><?= e($item['label']) ?></a>
      <?php endforeach; ?>
      <a href="<?= e($clientLogin) ?>">Client Portal</a>
    </nav>
  </div>
</footer>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
