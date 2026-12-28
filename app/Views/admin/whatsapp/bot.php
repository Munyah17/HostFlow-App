<?php $isSuper = (auth_user()['role'] ?? '') === 'super_admin'; ?>
<?= view('components.heading', [
    'title' => 'WhatsApp Chatbot',
    'subtitle' => 'Configure and monitor the automated WhatsApp assistant',
    'actions' => '<a class="btn ghost" href="' . url('/whatsapp') . '">Open inbox</a>',
], null) ?>

<?php if (!$apiEnabled): ?>
  <div class="alert warning"><b>WhatsApp is not connected.</b> The bot cannot send or receive messages until the Meta Cloud API credentials are set — see the setup card below and enter the phone number ID and access token in <a href="<?= url('/settings/notifications') ?>">Settings → Notifications</a>.</div>
<?php elseif (!$botEnabled): ?>
  <div class="alert info">The chatbot is <b>disabled</b> — inbound messages are ignored. Enable it in the configuration below.</div>
<?php endif; ?>

<div class="stats four">
  <div class="stat"><span>Conversations</span><strong><?= (int) $stats['sessions'] ?></strong><small>Phone numbers seen</small></div>
  <div class="stat"><span>Messages</span><strong><?= (int) $stats['messages'] ?></strong><small>All time, in + out</small></div>
  <div class="stat"><span>Today</span><strong><?= (int) $stats['today'] ?></strong><small>Messages today</small></div>
  <div class="stat"><span>Active 24h</span><strong><?= (int) $stats['active24h'] ?></strong><small>Chats in the last day</small></div>
</div>

<div class="columns">
  <div class="card">
    <div class="card-head"><h3>Connection status</h3></div>
    <dl class="details">
      <div><dt>Meta Cloud API</dt><dd><?= $apiEnabled ? badge('active', 'Connected') : badge('suspended', 'Not configured') ?></dd></div>
      <div><dt>Chatbot</dt><dd><?= $botEnabled ? badge('active', 'Enabled') : badge('muted', 'Disabled') ?></dd></div>
      <div><dt>Business number</dt><dd><?= $businessNumber !== '' ? e($businessNumber) : '<span class="muted">not set</span>' ?></dd></div>
      <div><dt>Phone number ID</dt><dd><?= $phoneNumberId !== '' ? e($phoneNumberId) : '<span class="muted">not set</span>' ?></dd></div>
      <div><dt>Access token</dt><dd><?= $tokenSet ? badge('active', 'Saved') : badge('suspended', 'Missing') ?></dd></div>
      <div><dt>App secret</dt><dd><?= $appSecretSet ? badge('active', 'Saved') : badge('muted', 'Missing — signatures unverified') ?></dd></div>
      <div><dt>Admin PIN</dt><dd><?= $pinSet ? badge('active', 'Set') : badge('suspended', 'Not set — admin mode off') ?></dd></div>
    </dl>
  </div>

  <div class="card">
    <div class="card-head"><h3>Webhook setup (Meta for Developers)</h3></div>
    <p class="small">In your Meta app → <b>WhatsApp → Configuration</b>, set the callback URL and verify token below, then subscribe to the <b>messages</b> webhook field.</p>
    <dl class="details">
      <div><dt>Callback URL</dt><dd><code class="code-block"><?= e($webhookUrl) ?></code></dd></div>
      <div><dt>Verify token</dt><dd><?= $verifyToken !== '' ? '<code class="code-block">' . e($verifyToken) . '</code>' : '<span class="muted">not set — choose one below</span>' ?></dd></div>
    </dl>
    <h4>How the bot is reached</h4>
    <ol class="muted-list small">
      <li>Customer messages your business number on WhatsApp.</li>
      <li>Meta posts the message to the callback URL above.</li>
      <li>The bot answers automatically — services, invoices, domains, support.</li>
      <li>Staff type <b>admin</b> then their PIN to run operations from chat.</li>
    </ol>
  </div>
</div>

<div class="card">
  <div class="card-head"><h3>Chatbot configuration</h3><?php if (!$isSuper): ?><span class="badge muted">Super Admin only</span><?php endif; ?></div>
  <?php if ($isSuper): ?>
  <form method="post" action="<?= url('/whatsapp/bot/config') ?>" class="form-grid">
    <?= csrf_field() ?>
    <label class="check"><input type="checkbox" name="whatsapp_bot_enabled" value="1" <?= $botEnabled ? 'checked' : '' ?>> Enable the chatbot (auto-replies to inbound WhatsApp messages)</label>
    <div class="field"><label>WhatsApp business number (display)<input type="text" name="whatsapp_business_number" value="<?= e($businessNumber) ?>" placeholder="+263771234567" maxlength="30"></label></div>
    <div class="field"><label>Webhook verify token<input type="text" name="whatsapp_verify_token" value="<?= e($verifyToken) ?>" placeholder="Any random string you choose" maxlength="120"></label><small>Must match what you enter in the Meta webhook configuration.</small></div>
    <div class="field"><label>Admin PIN <small class="muted">(leave blank to keep current)</small><input type="password" name="whatsapp_admin_pin" autocomplete="new-password" minlength="4" placeholder="New PIN, min 4 characters"></label><small>Staff enter this in chat after typing <b>admin</b> to unlock admin mode. 5 wrong attempts locks the session.</small></div>
    <div class="form-actions"><button class="btn primary" type="submit">Save configuration</button></div>
  </form>
  <?php else: ?>
    <div class="empty small">Only Super Admins can change the chatbot configuration.</div>
  <?php endif; ?>
</div>

<div class="columns">
  <div class="card">
    <div class="card-head"><h3>What clients can do</h3></div>
    <ul class="muted-list small">
      <li>Register as a customer or get linked by phone number</li>
      <li>View hosting services, plans, status and due dates</li>
      <li>View domains and expiry dates</li>
      <li>View invoices, balances and payment status</li>
      <li>Renew services and domains</li>
      <li>Register a new domain — availability check, then payment link</li>
      <li>Open and track support tickets</li>
      <li>Check account balance and get a portal login link</li>
      <li>Reset their client portal password</li>
      <li>Escalate to a human — staff reply from the inbox</li>
    </ul>
  </div>
  <div class="card">
    <div class="card-head"><h3>What staff can do in admin mode</h3><?= $pinSet ? '' : '<span class="badge suspended">PIN not set</span>' ?></div>
    <ul class="muted-list small">
      <li>PIN-gated — staff phone numbers only, bcrypt-hashed PIN, 5-attempt lockout</li>
      <li>Dashboard: customers, services, unpaid totals, collections</li>
      <li>Find customers by name, email or phone</li>
      <li>View invoices; create invoices; record manual payments</li>
      <li>Suspend / unsuspend hosting services (synced to WHM)</li>
      <li>View and reply to support tickets — customer gets notified</li>
      <li>Review recent payments</li>
      <li>Triage Trust &amp; Safety abuse flags — resolve, dismiss, review</li>
      <li>Live WHM server account counts and suspended accounts</li>
    </ul>
    <p class="small muted">Every admin action is audit-logged with the staff member's identity. Clients can never reach admin mode — it requires a registered staff phone number <i>and</i> the PIN.</p>
  </div>
</div>

<?php if ($isSuper): ?>
<div class="card">
  <div class="card-head"><h3>Danger zone</h3></div>
  <p class="small muted">Resetting sessions clears every conversation state — clients and staff start fresh on their next message. The message history itself is kept.</p>
  <form method="post" action="<?= url('/whatsapp/bot/reset-sessions') ?>" data-confirm="Reset ALL WhatsApp bot sessions? Every conversation will restart from the main menu." data-confirm-type="RESET">
    <?= csrf_field() ?>
    <button class="btn danger" type="submit">Reset all sessions</button>
  </form>
</div>
<?php endif; ?>
