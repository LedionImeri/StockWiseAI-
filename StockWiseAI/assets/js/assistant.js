/* StockWise AI – Grok assistant chat UI. All AI calls go through api/ai.php (the API key never reaches the browser). */
(function () {
  'use strict';
  const app = document.getElementById('ai-app');
  if (!app) return;
  const { api, escapeHtml, timeAgo } = window.SW;
  const list = document.getElementById('conv-list');
  const box = document.getElementById('messages');
  const welcome = document.getElementById('welcome');
  const form = document.getElementById('chat-form');
  const input = document.getElementById('chat-input');
  const sendBtn = document.getElementById('send-btn');
  const title = document.getElementById('chat-title');
  const configured = app.dataset.configured === '1';
  let current = null;
  let busy = false;

  /* ---------- Minimal, safe Markdown renderer (input is escaped first) ---------- */
  function inline(s) {
    return s
      .replace(/`([^`]+)`/g, '<code>$1</code>')
      .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
      .replace(/(^|[^*])\*([^*\s][^*]*)\*/g, '$1<em>$2</em>');
  }
  function markdown(src) {
    const lines = escapeHtml(src).replace(/\r/g, '').split('\n');
    let html = '', i = 0;
    while (i < lines.length) {
      const line = lines[i];
      if (/^```/.test(line)) {
        let code = ''; i++;
        while (i < lines.length && !/^```/.test(lines[i])) { code += lines[i] + '\n'; i++; }
        html += '<pre><code>' + code + '</code></pre>'; i++; continue;
      }
      if (/^\s*\|.*\|\s*$/.test(line) && i + 1 < lines.length && /^\s*\|?\s*:?-{2,}/.test(lines[i + 1])) {
        const cells = (l) => l.trim().replace(/^\||\|$/g, '').split('|').map(c => inline(c.trim()));
        html += '<table><thead><tr>' + cells(line).map(c => '<th>' + c + '</th>').join('') + '</tr></thead><tbody>';
        i += 2;
        while (i < lines.length && /^\s*\|.*\|\s*$/.test(lines[i])) { html += '<tr>' + cells(lines[i]).map(c => '<td>' + c + '</td>').join('') + '</tr>'; i++; }
        html += '</tbody></table>'; continue;
      }
      const h = line.match(/^(#{1,4})\s+(.*)$/);
      if (h) { const lvl = Math.min(4, h[1].length + 1); html += `<h${lvl}>${inline(h[2])}</h${lvl}>`; i++; continue; }
      if (/^\s*(---|\*\*\*)\s*$/.test(line)) { html += '<hr>'; i++; continue; }
      if (/^\s*[-*•]\s+/.test(line)) {
        html += '<ul>';
        while (i < lines.length && /^\s*[-*•]\s+/.test(lines[i])) { html += '<li>' + inline(lines[i].replace(/^\s*[-*•]\s+/, '')) + '</li>'; i++; }
        html += '</ul>'; continue;
      }
      if (/^\s*\d+[.)]\s+/.test(line)) {
        html += '<ol>';
        while (i < lines.length && /^\s*\d+[.)]\s+/.test(lines[i])) { html += '<li>' + inline(lines[i].replace(/^\s*\d+[.)]\s+/, '')) + '</li>'; i++; }
        html += '</ol>'; continue;
      }
      if (line.trim() === '') { i++; continue; }
      let para = line; i++;
      while (i < lines.length && lines[i].trim() !== '' && !/^(#{1,4}\s|\s*[-*•]\s|\s*\d+[.)]\s|```|\s*\|)/.test(lines[i])) { para += '<br>' + lines[i]; i++; }
      html += '<p>' + inline(para) + '</p>';
    }
    return html;
  }

  function messageEl(m) {
    const div = document.createElement('div');
    div.className = 'msg msg-' + m.role;
    const av = m.role === 'user' ? '<span class="msg-av">You</span>' : '<span class="msg-av">AI</span>';
    let meta = '';
    if (m.role === 'assistant') {
      const tokens = m.completion_tokens ? ' · ' + m.completion_tokens + ' tokens' : '';
      const secs = m.duration_ms ? ' · ' + (m.duration_ms / 1000).toFixed(1) + ' s' : '';
      meta = '<div class="meta"><span>' + escapeHtml(m.model || 'Grok') + secs + tokens + '</span><button type="button" data-copy>Copy</button></div>';
    }
    div.innerHTML = av + '<div style="min-width:0"><div class="bubble">' + (m.role === 'user' ? escapeHtml(m.content) : markdown(m.content)) + '</div>' + meta + '</div>';
    const copy = div.querySelector('[data-copy]');
    if (copy) copy.addEventListener('click', () => { navigator.clipboard?.writeText(m.content); copy.textContent = 'Copied'; setTimeout(() => copy.textContent = 'Copy', 1500); });
    return div;
  }
  function scrollDown() { box.scrollTop = box.scrollHeight; }

  async function loadConversations() {
    const d = await api('api/ai.php?action=conversations');
    if (!d.ok) { list.innerHTML = '<div class="muted" style="padding:10px">' + escapeHtml(d.error) + '</div>'; return; }
    if (!d.items.length) { list.innerHTML = '<div class="muted" style="padding:10px 12px;font-size:12.5px">No conversations yet.</div>'; return; }
    list.innerHTML = d.items.map(c => '<div class="conv-item' + (c.id === current ? ' active' : '') + '" data-id="' + c.id + '"><span class="t" title="' + escapeHtml(c.title) + '">' + escapeHtml(c.title) + '</span><small class="muted">' + timeAgo(c.updated_at) + '</small><button class="del" data-del="' + c.id + '" title="Delete conversation" type="button">✕</button></div>').join('');
  }

  async function openConversation(id) {
    const d = await api('api/ai.php?action=messages&id=' + id);
    if (!d.ok) return;
    current = id;
    title.textContent = d.conversation.title;
    box.innerHTML = '';
    d.items.forEach(m => box.appendChild(messageEl(m)));
    scrollDown();
    loadConversations();
  }

  function newChat() {
    current = null;
    title.textContent = 'StockWise AI · powered by Grok';
    box.innerHTML = '';
    box.appendChild(welcome);
    loadConversations();
    input.focus();
  }

  async function send(text) {
    text = text.trim();
    if (!text || busy || !configured) return;
    busy = true; sendBtn.disabled = true;
    if (welcome.parentNode) welcome.remove();
    box.appendChild(messageEl({ role: 'user', content: text }));
    const typing = document.createElement('div');
    typing.className = 'msg msg-assistant';
    typing.innerHTML = '<span class="msg-av">AI</span><div class="bubble"><span class="typing"><i></i><i></i><i></i></span> <small class="muted">Grok is analysing the inventory…</small></div>';
    box.appendChild(typing); scrollDown();
    input.value = ''; autosize();
    const d = await api('api/ai.php?action=send', { method: 'POST', body: { conversation_id: current, message: text } });
    typing.remove();
    if (d.ok) {
      current = d.conversation_id;
      title.textContent = d.title;
      box.appendChild(messageEl(d.message));
      loadConversations();
    } else {
      const err = document.createElement('div');
      err.className = 'alert alert-error';
      err.innerHTML = '<span><strong>The AI request failed.</strong> ' + escapeHtml(d.error || 'Unknown error') + '</span><button class="btn btn-xs btn-secondary" type="button">Retry</button>';
      err.querySelector('button').addEventListener('click', () => { err.remove(); box.lastElementChild?.classList.contains('msg-user') && box.lastElementChild.remove(); send(text); });
      box.appendChild(err);
    }
    scrollDown();
    busy = false; sendBtn.disabled = false; input.focus();
  }

  function autosize() { input.style.height = 'auto'; input.style.height = Math.min(180, input.scrollHeight) + 'px'; }

  form.addEventListener('submit', (e) => { e.preventDefault(); send(input.value); });
  input.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(input.value); } });
  input.addEventListener('input', autosize);
  document.getElementById('new-chat').addEventListener('click', newChat);
  box.addEventListener('click', (e) => { const p = e.target.closest('[data-prompt]'); if (p && !p.disabled) send(p.dataset.prompt); });
  list.addEventListener('click', (e) => {
    const del = e.target.closest('[data-del]');
    if (del) {
      e.stopPropagation();
      window.SW.confirm('Delete this conversation permanently?', async () => {
        await api('api/ai.php?action=delete', { method: 'POST', body: { id: Number(del.dataset.del) } });
        if (Number(del.dataset.del) === current) newChat(); else loadConversations();
      }, 'Delete');
      return;
    }
    const item = e.target.closest('.conv-item');
    if (item) openConversation(Number(item.dataset.id));
  });

  loadConversations();
  if (app.dataset.preset && configured) send(app.dataset.preset);
})();
