<?= view('components.heading', [
    'title' => $m ? $m['subject'] : 'Message',
    'subtitle' => $m ? $m['from'] . ' · ' . datetime_fmt($m['date']) : '',
    'actions' => '<a class="btn ghost" href="' . e($back) . '">← Back to ' . e(\App\Services\Mail\Mailbox::label($folder)) . '</a>'
        . ($m ? ' <a class="btn primary" href="' . url('/mail/compose', ['to' => $m['from'], 'subject' => str_starts_with(strtolower($m['subject']), 're:') ? $m['subject'] : 'Re: ' . $m['subject'], 'folder' => $folder]) . '">Reply</a>' : ''),
], null) ?>

<?php if ($error !== null): ?>
  <div class="card"><div class="empty">Could not load this message: <?= e($error) ?></div></div>
<?php elseif ($m): ?>
<div class="card mail-message">
  <div class="mail-head">
    <div><strong>From:</strong> <?= e($m['from']) ?></div>
    <div><strong>To:</strong> <?= e($m['to']) ?><?= $m['cc'] !== '' ? ' · <strong>Cc:</strong> ' . e($m['cc']) : '' ?></div>
    <div class="muted"><small><?= e($m['date']) ?></small></div>
  </div>

  <?php if ($m['attachments']): ?>
  <div class="mail-attachments">
    <strong>Attachments</strong>
    <?php foreach ($m['attachments'] as $a): ?>
      <a class="mail-attachment" href="<?= url('/mail/attachment', ['folder' => $folder, 'id' => $m['id'], 'part' => $a['part']]) ?>">
        <?= e($a['filename']) ?> <small class="muted"><?= $a['size'] >= 1048576 ? round($a['size'] / 1048576, 1) . ' MB' : max(1, (int) round($a['size'] / 1024)) . ' KB' ?></small>
      </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="mail-body">
    <?php if ($m['html'] !== null): ?>
      <iframe class="mail-frame" sandbox srcdoc="<?= e($m['html']) ?>" title="Message body"></iframe>
    <?php elseif ($m['text'] !== null): ?>
      <pre class="mail-text"><?= e($m['text']) ?></pre>
    <?php else: ?>
      <div class="empty">This message has no readable body.</div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>
