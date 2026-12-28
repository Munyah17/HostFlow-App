<?= view('components.heading', [
    'title' => 'Compose',
    'subtitle' => 'Send from ' . e(setting('mail_from_address', setting('smtp_username', 'the configured mailbox'))),
    'actions' => '<a class="btn ghost" href="' . url('/mail', ['folder' => $folder]) . '">Cancel</a>',
], null) ?>

<div class="card card-wide">
  <?php if (!$configured): ?>
    <div class="empty">Sending is not configured. Set the SMTP settings under <a href="<?= url('/settings/email') ?>">Settings → Email</a>.</div>
  <?php else: ?>
  <form method="post" action="<?= url('/mail/send') ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="form-grid">
      <label class="field"><span>To *</span>
        <input type="text" name="to" value="<?= e(old('to', $replyTo)) ?>" required maxlength="500" placeholder="name@example.com, other@example.com">
        <?= field_error('to') ?>
      </label>
      <label class="field"><span>Cc</span>
        <input type="text" name="cc" value="<?= e(old('cc')) ?>" maxlength="500">
        <?= field_error('cc') ?>
      </label>
      <label class="field"><span>Bcc</span>
        <input type="text" name="bcc" value="<?= e(old('bcc')) ?>" maxlength="500">
        <?= field_error('bcc') ?>
      </label>
      <label class="field"><span>Subject *</span>
        <input type="text" name="subject" value="<?= e(old('subject', $replySubject)) ?>" required maxlength="190">
        <?= field_error('subject') ?>
      </label>
      <label class="field full"><span>Format</span>
        <select name="format">
          <option value="html" <?= old('format', 'html') === 'html' ? 'selected' : '' ?>>HTML</option>
          <option value="text" <?= old('format') === 'text' ? 'selected' : '' ?>>Plain text</option>
        </select>
      </label>
      <label class="field full"><span>Message *</span>
        <textarea name="body" required maxlength="50000" style="min-height:260px"><?= e(old('body')) ?></textarea>
        <?= field_error('body') ?>
        <span class="help">HTML mode renders the message as rich email (basic tags like &lt;p&gt;, &lt;b&gt;, &lt;a&gt; work).</span>
      </label>
      <label class="field full"><span>Attachments</span>
        <input type="file" name="attachments[]" multiple>
        <span class="help">Up to 5 files, 15 MB each.</span>
      </label>
    </div>
    <div class="form-actions">
      <button type="submit" class="btn primary">Send</button>
      <a class="btn ghost" href="<?= url('/mail', ['folder' => $folder]) ?>">Discard</a>
    </div>
  </form>
  <?php endif; ?>
</div>
