<?php $editing = $provider !== null; ?>
<?php $isApp = ($provider['type'] ?? old('type', 'cpanel_whm')) === 'vercel_supabase'; ?>
<?= view('components.heading', [
    'title' => $editing ? 'Edit hosting server' : 'Add hosting server',
    'subtitle' => $editing ? $provider['name'] : 'Connect a WHM/cPanel server for automatic provisioning',
    'actions' => '<a class="btn ghost" href="' . url('/integrations') . '">Cancel</a>',
], null) ?>

<div class="card card-narrow">
  <form method="post" action="<?= url($editing ? '/integrations/providers/update/' . $provider['id'] : '/integrations/providers') ?>">
    <?= csrf_field() ?>
    <div class="form-grid">
      <label class="field"><span>Server name *</span><input type="text" name="name" value="<?= e(old('name', $provider['name'] ?? '')) ?>" required maxlength="120" placeholder="e.g. Main WHM server"><?= field_error('name') ?></label>
      <label class="field"><span>Type *</span>
        <select name="type">
          <?php foreach ($types as $key => $t): ?><option value="<?= e($key) ?>" <?= old('type', $provider['type'] ?? 'cpanel_whm') === $key ? 'selected' : '' ?>><?= e($t['label']) ?></option><?php endforeach; ?>
        </select>
        <?= field_error('type') ?>
      </label>
      <label class="field cp-only"><span>Hostname *</span><input type="text" name="hostname" value="<?= e(old('hostname', $provider['hostname'] ?? '')) ?>" maxlength="190" placeholder="whm.example.com" <?= $isApp ? '' : 'required' ?>><?= field_error('hostname') ?></label>
      <label class="field cp-only"><span>Port *</span><input type="number" name="port" value="<?= e(old('port', $provider['port'] ?? 2087)) ?>" min="1" max="65535" <?= $isApp ? '' : 'required' ?>><?= field_error('port') ?></label>
      <label class="field cp-only"><span>WHM username *</span><input type="text" name="username" value="<?= e(old('username', $provider['username'] ?? '')) ?>" maxlength="100" autocomplete="off" <?= $isApp ? '' : 'required' ?>><?= field_error('username') ?></label>
      <label class="field cp-only"><span>API token <?= $editing ? '(leave blank to keep current)' : '*' ?></span><input type="password" name="api_token" value="" maxlength="500" autocomplete="new-password" <?= $editing || $isApp ? '' : 'required' ?>><?= field_error('api_token') ?><span class="help">WHM → Development → Manage API Tokens. Required ACLs: list-accts, acct-summary, create-acct, suspend-acct, upgrade-account, kill-acct, create-user-session, list-pkgs, add-pkg, edit-pkg, cpanel-api. If the token is IP-whitelisted, this HostFlow server’s public IP must be on that list.</span></label>
      <label class="field full app-only"><span>Credentials JSON <?= $editing ? '(leave blank to keep current)' : '*' ?></span><textarea name="credentials_json" rows="7" placeholder='{"vercel_token":"...","vercel_team_id":"team_...","supabase_token":"...","supabase_project_ref":"abcdefghij","max_slots":4}'></textarea><?= field_error('credentials_json') ?><span class="help">Vercel team access token, Supabase Management API token, and the ref of your shared Supabase Pro project. max_slots = how many client apps share it (default 4). Stored encrypted.</span></label>
      <label class="field full"><span>Nameservers (comma-separated, shown to clients)</span><input type="text" name="nameservers" value="<?= e(old('nameservers', $provider['nameservers'] ?? '')) ?>" maxlength="255" placeholder="ns1.example.com, ns2.example.com"><?= field_error('nameservers') ?></label>
      <label class="field"><span>Status *</span>
        <select name="status">
          <option value="active" <?= old('status', $provider['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active</option>
          <option value="disabled" <?= old('status', $provider['status'] ?? '') === 'disabled' ? 'selected' : '' ?>>Disabled</option>
        </select>
        <?= field_error('status') ?>
      </label>
      <label class="check end"><input type="checkbox" name="verify_ssl" value="1" <?= old('verify_ssl', $provider['verify_ssl'] ?? 1) ? 'checked' : '' ?>> Verify SSL certificate</label>
    </div>
    <div class="form-actions"><button type="submit" class="btn primary"><?= $editing ? 'Save changes' : 'Add server' ?></button></div>
  </form>
</div>
<?php if (!$isApp): ?><style>.app-only{display:none}</style><?php else: ?><style>.cp-only{display:none}</style><?php endif; ?>
<script>
(function(){
  var sel = document.querySelector('select[name="type"]');
  if (!sel) return;
  function sync(){
    var app = sel.value === 'vercel_supabase';
    document.querySelectorAll('.cp-only').forEach(function(el){ el.style.display = app ? 'none' : ''; });
    document.querySelectorAll('.app-only').forEach(function(el){ el.style.display = app ? '' : 'none'; });
    document.querySelectorAll('.cp-only input[required], .cp-only select[required]').forEach(function(el){ el.required = !app; });
  }
  sel.addEventListener('change', sync); sync();
})();
</script>
