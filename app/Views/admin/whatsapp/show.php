<?php
$stateLabels = ['idle' => 'Main menu', 'register_name' => 'Registering (name)', 'register_email' => 'Registering (email)', 'domain_name' => 'Registering a domain', 'domain_years' => 'Choosing years', 'domain_confirm' => 'Confirming order', 'ticket_subject' => 'New ticket (subject)', 'ticket_message' => 'New ticket (message)'];
?>
<?= view('components.heading', [
    'title' => $phone,
    'subtitle' => ($customer ? e($customer['business_name'] ?: $customer['full_name']) . ' · ' : 'Not registered · ') . 'Bot state: ' . e($stateLabels[$session['state']] ?? $session['state']),
    'actions' => '<a class="btn ghost" href="' . url('/whatsapp') . '">All conversations</a>',
], null) ?>

<div class="columns">
  <div class="card">
    <div class="card-head"><h3>Conversation</h3></div>
    <div style="max-height:60vh;overflow-y:auto;display:flex;flex-direction:column;gap:8px;padding:4px 0">
      <?php foreach ($messages as $m):
        $out = $m['direction'] === 'out';
        $staff = $m['sender'] === 'staff';
        $bg = $out ? ($staff ? '#dbeafe' : '#dcfce7') : '#f3f4f6';
        $align = $out ? 'margin-left:auto' : 'margin-right:auto';
      ?>
        <div style="max-width:75%;<?= $align ?>;background:<?= $bg ?>;border-radius:10px;padding:8px 12px;font-size:14px;white-space:pre-wrap;word-break:break-word">
          <?= e($m['body'] ?? '[' . $m['type'] . ']') ?>
          <div style="font-size:11px;color:#6b7280;margin-top:4px"><?= $out ? ($staff ? 'Staff' : 'Bot') : 'Customer' ?> · <?= datetime_fmt($m['created_at']) ?></div>
        </div>
      <?php endforeach; ?>
      <?php if (!$messages): ?><div class="empty">No messages yet.</div><?php endif; ?>
    </div>
  </div>

  <div class="card">
    <div class="card-head"><h3>Reply as staff</h3></div>
    <?php if (!$apiEnabled): ?>
      <div class="alert warning">WhatsApp is not configured — replies cannot be sent.</div>
    <?php else: ?>
    <form method="post" action="<?= url('/whatsapp/' . rawurlencode($phone) . '/reply') ?>">
      <?= csrf_field() ?>
      <label class="field"><span>Message</span>
        <textarea name="message" rows="5" maxlength="4000" required placeholder="Type a reply…"></textarea>
      </label>
      <p class="small muted">Sent directly to the customer's WhatsApp. The chatbot will keep handling new messages.</p>
      <div class="form-actions"><button type="submit" class="btn primary">Send via WhatsApp</button></div>
    </form>
    <?php endif; ?>

    <?php if ($customer): ?>
      <h4>Customer</h4>
      <dl class="details">
        <div><dt>Name</dt><dd><a href="<?= url('/customers/view/' . $customer['id']) ?>"><?= e($customer['business_name'] ?: $customer['full_name']) ?></a></dd></div>
        <div><dt>Email</dt><dd><?= e($customer['email']) ?></dd></div>
        <div><dt>Status</dt><dd><?= badge($customer['status']) ?></dd></div>
      </dl>
    <?php endif; ?>
  </div>
</div>
