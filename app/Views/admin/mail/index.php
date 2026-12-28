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
    <?php if (stripos($error, 'too many login') !== false): ?>
      <small class="muted">The mail server is rate-limiting logins — wait about a minute and refresh.</small>
    <?php else: ?>
      <small class="muted">Check the IMAP host, port and credentials under <a href="<?= url('/settings/email') ?>">Settings → Email</a>.</small>
    <?php endif; ?>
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
    <form class="filters" method="get" action="<?= url('/mail') ?>">
      <input type="hidden" name="folder" value="<?= e($folder) ?>">
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search <?= e(\App\Services\Mail\Mailbox::label($folder)) ?>…">
      <button class="btn ghost" type="submit">Search</button>
      <?php if ($q !== ''): ?><a class="btn ghost" href="<?= url('/mail', ['folder' => $folder]) ?>">Clear</a><?php endif; ?>
    </form>

    <?php if (!$messages): ?>
      <div class="empty"><?= $q !== '' ? 'No messages match “' . e($q) . '”.' : 'This folder is empty.' ?></div>
    <?php else: ?>
    <form method="post" action="<?= url('/mail/flags') ?>" id="mail-bulk">
      <?= csrf_field() ?>
      <input type="hidden" name="folder" value="<?= e($folder) ?>">
      <div class="mail-toolbar">
        <span class="muted" id="mail-sel-count"></span>
        <span class="spacer"></span>
        <button class="btn ghost small" type="submit" name="action" value="read" data-needs-selection disabled>Mark as read</button>
        <button class="btn ghost small" type="submit" name="action" value="unread" data-needs-selection disabled>Mark as unread</button>
      </div>
      <div class="table-scroll"><table>
        <thead><tr>
          <th style="width:28px"><input type="checkbox" id="mail-check-all" aria-label="Select all"></th>
          <th style="width:24px"></th><th>From</th><th>Subject</th><th>Date</th><th>Size</th>
        </tr></thead>
        <tbody>
        <?php foreach ($messages as $m): ?>
          <tr class="<?= $m['seen'] ? '' : 'mail-unread' ?>">
            <td><input type="checkbox" class="mail-check" name="ids[]" value="<?= (int) $m['id'] ?>" aria-label="Select message"></td>
            <td><?php if (!$m['seen']): ?><span class="mail-dot" title="Unread"></span><?php endif; ?></td>
            <td><a href="<?= url('/mail/message', ['folder' => $folder, 'id' => $m['id']]) ?>"><?= e(str_limit($m['from'], 32)) ?></a></td>
            <td class="wrap"><a href="<?= url('/mail/message', ['folder' => $folder, 'id' => $m['id']]) ?>"><?= e(str_limit($m['subject'], 80)) ?></a></td>
            <td><small class="muted" title="<?= e($m['date']) ?>"><?= e(date_fmt($m['date'])) ?></small></td>
            <td><small class="muted"><?= $m['size'] >= 1048576 ? round($m['size'] / 1048576, 1) . ' MB' : max(1, (int) round($m['size'] / 1024)) . ' KB' ?></small></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </form>

    <div class="mail-pager-row">
      <form method="post" action="<?= url('/mail/flags') ?>" data-confirm="Mark every message in <?= e(\App\Services\Mail\Mailbox::label($folder)) ?> as read?">
        <?= csrf_field() ?>
        <input type="hidden" name="folder" value="<?= e($folder) ?>">
        <input type="hidden" name="action" value="read_all">
        <button class="btn ghost small" type="submit">Mark all as read</button>
      </form>
      <?php
      $mq = ['folder' => $folder];
      if ($q !== '') { $mq['q'] = $q; }
      $plink = fn (int $n): string => url('/mail', $mq + ['page' => $n]);
      ?>
      <?php if ($p['pages'] > 1): ?>
      <nav class="pagination">
        <?php if ($p['page'] > 1): ?><a href="<?= e($plink(1)) ?>">« First</a><a href="<?= e($plink($p['page'] - 1)) ?>">‹ Prev</a><?php endif; ?>
        <span class="muted plain">Page <?= (int) $p['page'] ?> of <?= (int) $p['pages'] ?></span>
        <?php if ($p['page'] < $p['pages']): ?><a href="<?= e($plink($p['page'] + 1)) ?>">Next ›</a><a href="<?= e($plink($p['pages'])) ?>">Last »</a><?php endif; ?>
      </nav>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>
