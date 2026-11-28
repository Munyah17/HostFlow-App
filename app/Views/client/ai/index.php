<?php
$providersJson = json_encode(array_map(fn ($p) => ['id' => $p['id'], 'label' => $p['label'], 'platform' => $p['platform'], 'models' => $p['models']], $providers));
$byokPresets = array_diff_key($presets, ['anthropic' => true]); // anthropic handled separately below
?>
<?= view('components.heading', [
    'title' => 'VibeCoder',
    'subtitle' => 'AI coding assistant — free open models included, or bring your own API key for premium models',
], null) ?>

<div class="columns" style="grid-template-columns: 240px 1fr;">
  <div class="card">
    <div class="card-head"><h3>Conversations</h3></div>
    <?php if (!$conversations): ?><div class="empty">No conversations yet.</div><?php else: ?>
    <div class="events">
      <?php foreach ($conversations as $c): ?>
        <div style="display:flex;justify-content:space-between;gap:6px;align-items:center">
          <a href="<?= url('/client/ai?c=' . (int) $c['id']) ?>" style="flex:1;min-width:0"><b><?= e(str_limit($c['title'], 30)) ?></b><br><small class="muted"><?= e($c['provider']) ?> · <?= datetime_fmt($c['updated_at']) ?></small></a>
          <form method="post" action="<?= url('/client/ai/conversations/' . (int) $c['id'] . '/delete') ?>" data-confirm="Delete this conversation?" data-confirm-style="danger"><?= csrf_field() ?><button class="btn small danger" title="Delete">×</button></form>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="mt-14">
      <h4>Today</h4>
      <?php if (!$usageToday): ?><div class="empty">No AI usage yet today.</div><?php else: ?>
      <div class="events">
        <?php foreach ($usageToday as $u): ?><div><b><?= e($u['model']) ?></b><small><?= (int) $u['requests'] ?> request(s) · <?= number_format(((int) $u['tokens_in'] + (int) $u['tokens_out']) / 1000, 1) ?>k tokens</small></div><?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="card">
    <div class="card-head">
      <h3><?= $conversation ? e(str_limit($conversation['title'], 50)) : 'New conversation' ?></h3>
      <form method="get" action="<?= url('/client/ai') ?>" class="inline">
        <select name="provider" id="ai-provider" data-autosubmit>
          <?php foreach ($providers as $p): ?><option value="<?= e($p['id']) ?>"><?= e($p['label']) ?></option><?php endforeach; ?>
        </select>
        <select name="model" id="ai-model"></select>
      </form>
    </div>

    <?php if (!$providers): ?>
      <div class="alert warning">No AI providers available. The free assistant is not configured yet — add your own API key below to start vibecoding.</div>
    <?php endif; ?>

    <div id="ai-messages" style="max-height:420px;overflow-y:auto;display:flex;flex-direction:column;gap:10px;padding:6px 2px">
      <?php foreach ($messages as $m): ?>
        <div class="ai-msg ai-<?= e($m['role']) ?>" style="padding:10px 14px;border-radius:10px;max-width:85%;white-space:pre-wrap;word-break:break-word;<?= $m['role'] === 'user' ? 'align-self:flex-end;background:var(--primary,#2563eb);color:#fff;' : 'align-self:flex-start;background:var(--bg-soft,#f1f5f9);' ?>"><?= e($m['content']) ?></div>
      <?php endforeach; ?>
      <div id="ai-typing" style="display:none" class="ai-msg" style="align-self:flex-start;padding:10px 14px;border-radius:10px;background:var(--bg-soft,#f1f5f9)">Thinking…</div>
    </div>

    <form id="ai-form" class="inline-form mt-14" style="flex-wrap:nowrap">
      <?= csrf_field() ?>
      <input type="hidden" name="conversation_id" id="ai-conv-id" value="<?= (int) ($conversation['id'] ?? 0) ?>">
      <textarea name="message" id="ai-input" rows="2" placeholder="Ask VibeCoder to build, debug or explain code…" required style="flex:1;resize:vertical"></textarea>
      <button type="submit" class="btn primary" id="ai-send">Send</button>
    </form>
    <p class="help">Free tier: <?= (int) setting('ai_free_daily_messages', 30) ?> messages/day on Groq open models. BYOK keys (below) are unlimited and use your own provider quota.</p>
  </div>
</div>

<div class="card">
  <div class="card-head"><h3>Your AI keys (BYOK)</h3></div>
  <p class="small muted">Bring your own API key for premium models — Claude, GPT, DeepSeek, Kimi and more. Keys are encrypted at rest and never shared.</p>
  <?php if ($keys): ?>
  <div class="table-scroll"><table>
    <thead><tr><th>Provider</th><th>Label</th><th>Status</th><th>Last tested</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($keys as $k): ?>
      <tr>
        <td><?= e($k['provider']) ?></td>
        <td><?= e($k['label'] ?: '—') ?></td>
        <td><?= badge($k['status'] === 'active' ? 'active' : 'failed', $k['status']) ?><?= $k['last_error'] ? '<br><small class="muted">' . e(str_limit($k['last_error'], 80)) . '</small>' : '' ?></td>
        <td><small><?= $k['last_tested_at'] ? datetime_fmt($k['last_tested_at']) : '—' ?></small></td>
        <td class="text-right"><form method="post" action="<?= url('/client/ai/keys/' . (int) $k['id'] . '/delete') ?>" class="inline" data-confirm="Remove this API key?" data-confirm-style="danger"><?= csrf_field() ?><button class="btn small danger">Remove</button></form></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php else: ?><div class="empty">No API keys yet.</div><?php endif; ?>

  <details class="fold mt-14">
    <summary>Add an API key</summary>
    <form method="post" action="<?= url('/client/ai/keys') ?>" class="form-grid mt-10">
      <?= csrf_field() ?>
      <label class="field"><span>Provider *</span>
        <select name="provider" required>
          <?php foreach ($presets as $id => $preset): ?><option value="<?= e($id) ?>"><?= e($preset['label']) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>Label</span><input type="text" name="label" maxlength="120" placeholder="e.g. Work key"></label>
      <label class="field full"><span>API key *</span><input type="password" name="api_key" required maxlength="500" autocomplete="off" placeholder="sk-…"></label>
      <label class="field full"><span>Base URL (optional, OpenAI-compatible only)</span><input type="text" name="base_url" maxlength="255" placeholder="https://api.openai.com/v1"></label>
      <div class="form-actions"><button type="submit" class="btn primary">Save &amp; verify key</button></div>
    </form>
    <p class="help">Get keys at: <a href="https://console.groq.com/keys" target="_blank" rel="noopener">Groq</a> · <a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener">OpenAI</a> · <a href="https://platform.deepseek.com/api_keys" target="_blank" rel="noopener">DeepSeek</a> · <a href="https://platform.moonshot.ai/console/api-keys" target="_blank" rel="noopener">Kimi</a> · <a href="https://openrouter.ai/keys" target="_blank" rel="noopener">OpenRouter</a> · <a href="https://console.anthropic.com/settings/keys" target="_blank" rel="noopener">Anthropic</a></p>
  </details>
</div>

<script>
(function () {
  var providers = <?= $providersJson ?>;
  var providerSelect = document.getElementById('ai-provider');
  var modelSelect = document.getElementById('ai-model');
  function fillModels() {
    var p = providers.find(function (x) { return x.id === providerSelect.value; });
    modelSelect.innerHTML = '';
    if (!p) { return; }
    var ids = Object.keys(p.models || {});
    if (!ids.length) {
      var opt = document.createElement('option');
      opt.value = ''; opt.textContent = 'Default model';
      modelSelect.appendChild(opt);
      return;
    }
    ids.forEach(function (id) {
      var opt = document.createElement('option');
      opt.value = id; opt.textContent = p.models[id];
      modelSelect.appendChild(opt);
    });
  }
  providerSelect.addEventListener('change', fillModels);
  fillModels();

  var form = document.getElementById('ai-form');
  var input = document.getElementById('ai-input');
  var send = document.getElementById('ai-send');
  var box = document.getElementById('ai-messages');
  var convId = document.getElementById('ai-conv-id');
  var typing = document.getElementById('ai-typing');

  function escapeHtml(s) {
    return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }
  function renderMd(text) {
    // Minimal markdown: code fences + inline code + line breaks.
    var html = escapeHtml(text);
    html = html.replace(/```(\w*)\n([\s\S]*?)```/g, function (m, lang, code) { return '<pre style="background:#0f172a;color:#e2e8f0;padding:10px;border-radius:8px;overflow-x:auto;font-size:12px"><code>' + code.replace(/\n$/, '') + '</code></pre>'; });
    html = html.replace(/`([^`\n]+)`/g, '<code style="background:rgba(0,0,0,.08);padding:1px 5px;border-radius:4px;font-size:12px">$1</code>');
    html = html.replace(/\*\*([^*]+)\*\*/g, '<b>$1</b>');
    return html;
  }
  function addMsg(role, content) {
    var div = document.createElement('div');
    div.className = 'ai-msg';
    div.style.cssText = 'padding:10px 14px;border-radius:10px;max-width:85%;white-space:normal;word-break:break-word;' + (role === 'user' ? 'align-self:flex-end;background:var(--primary,#2563eb);color:#fff;' : 'align-self:flex-start;background:var(--bg-soft,#f1f5f9);');
    div.innerHTML = role === 'user' ? escapeHtml(content) : renderMd(content);
    box.insertBefore(div, typing);
    box.scrollTop = box.scrollHeight;
    return div;
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var message = input.value.trim();
    if (!message) { return; }
    addMsg('user', message);
    input.value = '';
    send.disabled = true;
    typing.style.display = 'block';
    box.scrollTop = box.scrollHeight;
    fetch('<?= url('/client/ai/chat') ?>', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
      body: new URLSearchParams({
        message: message,
        provider: providerSelect.value,
        model: modelSelect.value,
        conversation_id: convId.value,
        _csrf: '<?= \App\Core\Csrf::token() ?>'
      })
    }).then(function (r) { return r.json(); }).then(function (data) {
      typing.style.display = 'none';
      send.disabled = false;
      if (data.ok) {
        if (!convId.value) {
          convId.value = data.conversation_id;
          // Reload to show the conversation in the sidebar with proper title.
          setTimeout(function () { location.href = '<?= url('/client/ai') ?>?c=' + data.conversation_id; }, 400);
        }
        addMsg('assistant', data.content);
      } else {
        addMsg('assistant', '⚠ ' + (data.error || 'Something went wrong.'));
      }
    }).catch(function () {
      typing.style.display = 'none';
      send.disabled = false;
      addMsg('assistant', '⚠ Network error — please try again.');
    });
  });
  box.scrollTop = box.scrollHeight;
})();
</script>
