<?php
use App\Services\Site\SiteCms;
$heading = (string) ($block['heading'] ?? 'Send a message');
$body = (string) ($block['body'] ?? '');
$phone = (string) setting('business_phone');
$email = (string) setting('business_email');
$address = (string) setting('business_address');
$icons = [
    'mail' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>',
    'phone' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 13a8 8 0 0 1 16 0v4a2 2 0 0 1-2 2h-2v-5h4M6 14H4v5h2Z"/></svg>',
    'pin' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 21s-7-5.5-7-11a7 7 0 0 1 14 0c0 5.5-7 11-7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>',
];
?>
<section class="gs-sec<?= !empty($alt) ? ' alt' : '' ?>">
  <div class="gs-wrap">
    <?php if ($heading !== ''): ?>
      <div class="gs-sec-head"><h2><?= e($heading) ?></h2></div>
    <?php endif; ?>
    <?php if ($body !== ''): ?><div class="gs-prose" style="margin-bottom:26px"><?= SiteCms::formatBody($body) ?></div><?php endif; ?>
    <div class="gs-contact-grid">
      <form method="post" action="<?= url('/contact') ?>" class="card gs-card-form">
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
      <aside class="card gs-card-form">
        <h3>Reach us directly</h3>
        <?php if ($email): ?><div class="gs-contact-item"><div class="gs-ico"><?= $icons['mail'] ?></div><div><h4>Email</h4><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a></div></div><?php endif; ?>
        <?php if ($phone): ?><div class="gs-contact-item"><div class="gs-ico"><?= $icons['phone'] ?></div><div><h4>Phone / WhatsApp</h4><a href="tel:<?= e(preg_replace('/[^+0-9]/', '', $phone)) ?>"><?= e($phone) ?></a></div></div><?php endif; ?>
        <?php if ($address): ?><div class="gs-contact-item"><div class="gs-ico"><?= $icons['pin'] ?></div><div><h4>Address</h4><p><?= nl2br(e($address)) ?></p></div></div><?php endif; ?>
        <p style="margin-top:14px"><a class="btn ghost small" href="<?= e(\App\Services\Site\SiteHosts::url('client', '/login')) ?>">Client Portal</a></p>
      </aside>
    </div>
  </div>
</section>
