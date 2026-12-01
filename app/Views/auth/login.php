<?php
use App\Services\Site\SiteHosts;
$portal = $portal ?? SiteHosts::role();
$allowRegister = $allowRegister ?? ($portal !== SiteHosts::ADMIN && \App\Services\Settings::bool('allow_registration'));
$sub = match ($portal) {
    SiteHosts::ADMIN => 'Staff portal for ' . setting('business_name') . '.',
    SiteHosts::CLIENT => 'Client Portal for ' . setting('business_name') . '.',
    default => 'Access your ' . setting('business_name') . ' account.',
};
?>
<h1><?= e($title ?? 'Sign in') ?></h1>
<p class="sub"><?= e($sub) ?></p>
<form method="post" action="<?= url('/login') ?>" novalidate>
  <?= csrf_field() ?>
  <label class="field">Email address
    <input type="email" name="email" value="<?= e(old('email')) ?>" required autocomplete="username" autofocus>
    <?= field_error('email') ?>
  </label>
  <label class="field">Password
    <input type="password" name="password" required autocomplete="current-password">
  </label>
  <button type="submit" class="btn primary">Sign in</button>
</form>
<div class="auth-links">
  <a href="<?= url('/forgot-password') ?>">Forgot your password?</a>
  <?php if ($allowRegister): ?><a href="<?= url('/register') ?>">Create an account</a><?php endif; ?>
  <a href="<?= e(SiteHosts::url('site', '/')) ?>">Back to website</a>
</div>
