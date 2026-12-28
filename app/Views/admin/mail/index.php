<?= view('components.heading', [
    'title' => 'Mail',
    'subtitle' => 'Company mailbox — send and receive',
    'actions' => '<a class="btn primary" href="' . url('/mail/compose') . '">+ Compose</a>',
], null) ?>

<?php if (!$configured): ?>
  <div class="card"><div class="empty">
    Mailbox is not configured. Fill in the SMTP/IMAP settings under
    <a href="<?= url('/settings/email') ?>">Settings → Email</a>,
    and make sure the PHP <code>imap</code> extension is enabled on the server.
  </div></div>
<?php elseif ($error !== null): ?>
  <div class="card"><div class="empty">
    Could not connect to the mailbox:<br><strong><?= e($error) ?></strong><br>
    <small class="muted">Check the IMAP host, port and credentials under <a href="<?= url('/settings/email') ?>">Settings → Email</a>.</small>
  </div></div>
<?php else: ?>
<div class="card mail-wrap">
  <aside class="mail-folders">
    <?php foreach ($folders as $f): ?>
      <a class="mail-folder<?= $f === $folder ? ' active' : '' ?>" href="<?= url('/mail', ['folder' => $f]) ?>">
        <span class="mail-folder-name"><?= e(\App\Services\Mail\Mailbox::label($f)) ?></span>
        <?php if (!empty($unread[$f])): ?><span class="badge"><?= (int) $unread[$f] ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
    <?php if (!$folders): ?><div class="empty">No folders found.</div><?php endif; ?>
  </aside>

  <div class="mail-main">
    <form class="filters flush" method="get" action="<?= url('/mail') ?>">
      <input type="hidden" name="folder" value="<?= e($folder) ?>">
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search <?= e(\App\Services\Mail\Mailbox::label($folder)) ?>…">
      <button class="btn ghost" type="submit">Search</button>
      <?php if ($q !== ''): ?><a class="btn ghost" href="<?= url('/mail', ['folder' => $folder]) ?>">Clear</a><?php endif; ?>
    </form>

    <?php if (!$messages): ?>
      <div class="empty"><?= $q !== '' ? 'No messages match “' . e($q) . '”.' : 'This folder is empty.' ?></div>
    <?php else: ?>
    <div class="table-scroll"><table>
      <thead><tr><th style="width:24px"></th><th>From</th><th>Subject</th><th>Date</th><th>Size</th></tr></thead>
      <tbody>
      <?php foreach ($messages as $m): ?>
        <tr class="<?= $m['seen'] ? '' : 'mail-unread' ?>">
          <td><?php if (!$m['seen']): ?><span class="mail-dot" title="Unread"></span><?php endif; ?></td>
          <td><a href="<?= url('/mail/message', ['folder' => $folder, 'id' => $m['id']]) ?>"><?= e(str_limit($m['from'], 32)) ?></a></td>
          <td class="wrap"><a href="<?= url('/mail/message', ['folder' => $folder, 'id' => $m['id']]) ?>"><?= e(str_limit($m['subject'], 80)) ?></a></td>
          <td><small class="muted" title="<?= e($m['date']) ?>"><?= e(date_fmt($m['date'])) ?></small></td>
          <td><small class="muted"><?= $m['size'] >= 1048576 ? round($m['size'] / 1048576, 1) . ' MB' : max(1, (int) round($m['size'] / 1024)) . ' KB' ?></small></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= view('components.pagination', ['p' => $p], null) ?>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>
