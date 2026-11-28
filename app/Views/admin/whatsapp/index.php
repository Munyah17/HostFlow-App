<?= view('components.heading', [
    'title' => 'WhatsApp',
    'subtitle' => 'Chatbot conversations and manual replies',
], null) ?>

<?php if (!$apiEnabled): ?>
  <div class="alert warning"><b>WhatsApp is not configured.</b> Set the phone number ID and access token in <a href="<?= url('/settings/notifications') ?>">Settings → Notifications</a>.</div>
<?php elseif (!$botEnabled): ?>
  <div class="alert info">The chatbot is disabled — inbound messages are ignored. Enable it in <a href="<?= url('/settings/notifications') ?>">Settings → Notifications</a>.</div>
<?php endif; ?>

<div class="card">
  <?php if (!$sessions): ?>
    <div class="empty">No WhatsApp conversations yet. Once clients message your business number, they will appear here.</div>
  <?php else: ?>
  <div class="table-scroll"><table>
    <thead><tr><th>Phone</th><th>Customer</th><th>State</th><th>Messages</th><th>Last message</th><th>Updated</th></tr></thead>
    <tbody>
    <?php foreach ($sessions as $s): ?>
      <tr>
        <td><a href="<?= url('/whatsapp/' . rawurlencode($s['phone'])) ?>"><?= e($s['phone']) ?></a></td>
        <td><?= $s['customer_id'] ? '<a href="' . url('/customers/view/' . $s['customer_id']) . '">' . e($s['business_name'] ?: $s['full_name']) . '</a>' : '<small class="muted">not registered</small>' ?></td>
        <td><small><?= e($s['state']) ?></small></td>
        <td><?= (int) $s['msg_count'] ?></td>
        <td class="wrap"><small><?= $s['last_dir'] === 'in' ? '← ' : '→ ' ?><?= e(str_limit((string) $s['last_body'], 60)) ?></small></td>
        <td><small><?= datetime_fmt($s['last_message_at'] ?: $s['updated_at']) ?></small></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
