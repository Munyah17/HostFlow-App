/* VibeCoder chat — config is injected via #ai-form[data-ai] (JSON). */
(function () {
  var form = document.getElementById('ai-form');
  if (!form || !form.dataset.ai) { return; }
  var cfg;
  try { cfg = JSON.parse(form.dataset.ai); } catch (e) { return; }

  var providers = cfg.providers || [];
  var providerSelect = document.getElementById('ai-provider');
  var modelSelect = document.getElementById('ai-model');
  if (!providerSelect || !modelSelect) { return; }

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

  var input = document.getElementById('ai-input');
  var send = document.getElementById('ai-send');
  var box = document.getElementById('ai-messages');
  var convId = document.getElementById('ai-conv-id');
  var typing = document.getElementById('ai-typing');
  if (!form || !input || !box) { return; }

  function escapeHtml(s) {
    return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }
  function renderMd(text) {
    // Minimal markdown: code fences + inline code + bold + line breaks.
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
    fetch(cfg.chat, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
      body: new URLSearchParams({
        message: message,
        provider: providerSelect.value,
        model: modelSelect.value,
        conversation_id: convId.value,
        _csrf: cfg.csrf
      })
    }).then(function (r) { return r.json(); }).then(function (data) {
      typing.style.display = 'none';
      send.disabled = false;
      if (data.ok) {
        if (!convId.value) {
          convId.value = data.conversation_id;
          // Reload to show the conversation in the sidebar with proper title.
          setTimeout(function () { location.href = cfg.page + '?c=' + data.conversation_id; }, 400);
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
