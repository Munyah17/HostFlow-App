<?= view('components.heading', [
    'title' => 'Website enquiries',
    'subtitle' => count($inquiries) . ' latest messages',
    'actions' => '<a class="btn ghost" href="' . url('/website') . '">Website</a>',
], null) ?>

<div class="card">
  <?php if (!$inquiries): ?>
    <div class="empty">No enquiries yet. The contact page form writes them here.</div>
  <?php else: ?>
  <div class="table-scroll"><table>
    <thead><tr><th>When</th><th>From</th><th>Subject</th><th>Message</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($inquiries as $row): ?>
      <tr>
        <td><?= e(datetime_fmt($row['created_at'])) ?></td>
        <td>
          <?= e($row['name']) ?><br>
          <small class="muted"><a href="mailto:<?= e($row['email']) ?>"><?= e($row['email']) ?></a><?php if ($row['phone']): ?> · <?= e($row['phone']) ?><?php endif; ?></small>
        </td>
        <td><?= e($row['subject'] ?: '—') ?></td>
        <td class="wrap"><?= e(str_limit($row['message'], 180)) ?></td>
        <td>
          <form method="post" action="<?= url('/website/inquiries/' . $row['id'] . '/delete') ?>" data-confirm="Delete this enquiry?">
            <?= csrf_field() ?>
            <button class="btn ghost small" type="submit">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
