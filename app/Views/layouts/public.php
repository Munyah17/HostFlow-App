<?php
$businessName = hostflow_installed() && \App\Core\Database::isConnected() ? setting('business_name') : 'Global Space Web Hosting';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'Home') ?> — <?= e($businessName) ?></title>
<script src="<?= asset('js/theme.js') ?>"></script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Sora:wght@600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('css/mockup-base.css') ?>">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<link rel="stylesheet" href="<?= asset('css/theme.css') ?>">
</head>
<body>
<header class="public-top">
  <a class="brand" href="<?= url('/') ?>"><span class="logo-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="7" rx="1.5"/><rect x="3" y="13" width="18" height="7" rx="1.5"/><path d="M7 7.5h.01M7 16.5h.01"/></svg></span><span class="brand-text">HostFlow<small><?= e(mb_strtoupper((string) $businessName)) ?></small></span></a>
  <nav>
    <a href="<?= url('/') ?>#plans">Hosting</a>
    <a href="<?= url('/login') ?>">Client sign in</a>
    <button type="button" class="theme-toggle ghost" aria-label="Toggle dark mode"></button>
    <a class="btn primary small" href="<?= url('/register') ?>" >Create account</a>
  </nav>
</header>
<main class="public-main">
  <?= view('components.flash', [], null) ?>
  <?= $content ?>
</main>
<footer class="public-foot"><?= e($businessName) ?> · Powered by HostFlow</footer>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
