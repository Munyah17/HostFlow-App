<?php
use App\Services\Site\SiteCms;
$heading = (string) ($block['heading'] ?? 'Send a message');
$body = (string) ($block['body'] ?? '');
$phone = (string) setting('business_phone');
$email = (string) setting('business_email');
$address = (string) setting('business_address');
?>
<section class="public-section contact-grid">
  <div>
    <?php if ($heading !== ''): ?><h2 class="section-h"><?= e($heading) ?></h2><?php endif; ?>
    <?php if ($body !== ''): ?><div class="prose mb-12"><?= SiteCms::formatBody($body) ?></div><?php endif; ?>
    <form method="post" action="<?= url('/contact') ?>" class="card">
      <?= csrf_field() ?>
      <label class="field"><span>Name *</span>
        <input type="text" name="name" value="<?= e(old('name')) ?>" required maxlength="150">
        <?= field_error('name') ?>
      </label>
      <label class="field"><span>Email *</span>
        <input type="email" name="email" value="<?= e(old('email')) ?>" required maxlength="190">
        <?= field_error('email') ?>
      </label>
      <label class="field"><span>Phone</span>
        <input type="tel" name="phone" value="<?= e(old('phone')) ?>" maxlength="40">
      </label>
      <label class="field"><span>Subject</span>
        <input type="text" name="subject" value="<?= e(old('subject')) ?>" maxlength="190">
      </label>
      <label class="field"><span>Message *</span>
        <textarea name="message" required maxlength="5000" class="ta-sm"><?= e(old('message')) ?></textarea>
        <?= field_error('message') ?>
      </label>
      <button type="submit" class="btn primary">Send message</button>
    </form>
  </div>
  <aside class="card contact-aside">
    <h3>Reach us directly</h3>
    <?php if ($email): ?><p><strong>Email</strong><br><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a></p><?php endif; ?>
    <?php if ($phone): ?><p><strong>Phone / WhatsApp</strong><br><?= e($phone) ?></p><?php endif; ?>
    <?php if ($address): ?><p><strong>Address</strong><br><?= nl2br(e($address)) ?></p><?php endif; ?>
    <p><a class="btn ghost small" href="<?= e(\App\Services\Site\SiteHosts::url('client', '/login')) ?>">Client Portal</a></p>
  </aside>
</section>
