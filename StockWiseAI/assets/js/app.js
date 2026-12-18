/* StockWise AI – shared UI behaviour (vanilla JS, no libraries). */
(function () {
  'use strict';
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => Array.from(el.querySelectorAll(s));
  const csrf = () => $('meta[name="csrf-token"]')?.content || '';
  const base = () => $('meta[name="base-url"]')?.content || '';

  /** fetch wrapper for the internal JSON API (sends the CSRF header). */
  async function api(path, options = {}) {
    const opts = Object.assign({ method: 'GET', headers: {} }, options);
    opts.headers['Accept'] = 'application/json';
    opts.headers['X-CSRF-Token'] = csrf();
    if (opts.body && typeof opts.body !== 'string') {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(opts.body);
    }
    const res = await fetch(base() + '/' + path.replace(/^\//, ''), opts);
    let data;
    try { data = await res.json(); } catch (e) { data = { ok: false, error: 'Unexpected server response (' + res.status + ').' }; }
    if (!res.ok && data.ok !== false) data.ok = false;
    return data;
  }
  function escapeHtml(s) {
    return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }
  function timeAgo(iso) {
    const d = new Date(iso.replace(' ', 'T'));
    const s = Math.floor((Date.now() - d.getTime()) / 1000);
    if (s < 60) return 'just now';
    if (s < 3600) return Math.floor(s / 60) + ' min ago';
    if (s < 86400) return Math.floor(s / 3600) + ' h ago';
    return Math.floor(s / 86400) + ' d ago';
  }
  window.SW = { api, escapeHtml, timeAgo, $, $$ };

  // ---------- Theme ----------
  function setTheme(mode) {
    document.documentElement.setAttribute('data-theme', mode);
    localStorage.setItem('sw-theme', mode);
    document.dispatchEvent(new CustomEvent('themechange'));
    api('api/profile.php?action=theme', { method: 'POST', body: { theme: mode } });
  }

  // ---------- Dropdowns ----------
  function closeDropdowns(except) {
    $$('.dropdown.open').forEach(d => { if (d !== except) d.classList.remove('open'); });
  }

  // ---------- Notifications ----------
  const notifIcons = { low_stock: ['tone-warning', '!'], out_of_stock: ['tone-danger', '×'], restocked: ['tone-success', '✓'], system: ['tone-primary', 'i'] };
  async function loadNotifications() {
    const list = $('#notif-list');
    if (!list) return;
    const data = await api('api/notifications.php');
    if (!data.ok) { list.innerHTML = '<div class="notif-empty">' + escapeHtml(data.error) + '</div>'; return; }
    updateBadge(data.unread);
    if (!data.items.length) { list.innerHTML = '<div class="notif-empty">You are all caught up 🎉</div>'; return; }
    list.innerHTML = data.items.map(n => {
      const [tone, sym] = notifIcons[n.type] || notifIcons.system;
      return '<div class="notif-item' + (n.is_read ? '' : ' unread') + '" data-id="' + n.id + '" data-product="' + (n.product_id || '') + '">' +
        '<span class="notif-ic ' + tone + '"><b>' + sym + '</b></span><div><strong>' + escapeHtml(n.title) + '</strong><p>' + escapeHtml(n.message) + '</p><small>' + timeAgo(n.created_at) + '</small></div></div>';
    }).join('');
  }
  function updateBadge(count) {
    let badge = $('#notif-badge');
    const btn = $('[data-action="toggle-notifications"]');
    if (!btn) return;
    if (count > 0) {
      if (!badge) { badge = document.createElement('span'); badge.className = 'icon-badge'; badge.id = 'notif-badge'; btn.appendChild(badge); }
      badge.textContent = count > 99 ? '99+' : count;
    } else if (badge) badge.remove();
  }

  // ---------- Confirm modal (for destructive actions) ----------
  let pendingForm = null;
  function confirmAction(text, onOk, okLabel) {
    const modal = $('#confirm-modal');
    $('#confirm-text').textContent = text;
    $('#confirm-ok').textContent = okLabel || 'Confirm';
    modal.hidden = false;
    $('#confirm-ok').onclick = () => { modal.hidden = true; onOk(); };
  }
  window.SW.confirm = confirmAction;

  // ---------- Global click handling ----------
  document.addEventListener('click', (e) => {
    const t = e.target.closest('[data-action]');
    if (!e.target.closest('.dropdown')) closeDropdowns();
    if (!t) {
      const ni = e.target.closest('.notif-item');
      if (ni) {
        api('api/notifications.php?action=read', { method: 'POST', body: { id: Number(ni.dataset.id) } });
        if (ni.dataset.product) location.href = base() + '/product.php?id=' + ni.dataset.product;
        else ni.classList.remove('unread');
      }
      return;
    }
    const a = t.dataset.action;
    if (a === 'toggle-theme') {
      setTheme(document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
    } else if (a === 'toggle-dropdown' || a === 'toggle-notifications') {
      const dd = t.closest('.dropdown');
      closeDropdowns(dd);
      dd.classList.toggle('open');
      if (a === 'toggle-notifications' && dd.classList.contains('open')) loadNotifications();
    } else if (a === 'mark-all-read') {
      api('api/notifications.php?action=read-all', { method: 'POST', body: {} }).then(loadNotifications);
    } else if (a === 'toggle-sidebar') {
      document.body.classList.toggle('sidebar-open');
    } else if (a === 'close-sidebar') {
      document.body.classList.remove('sidebar-open');
    } else if (a === 'dismiss') {
      t.closest('.alert')?.remove();
    } else if (a === 'close-modal') {
      t.closest('.modal').hidden = true;
    } else if (a === 'open-modal') {
      e.preventDefault();
      openFormModal(t);
    }
  });

  // Forms with data-confirm ask before submitting (delete buttons etc.)
  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (form.dataset.confirm && form !== pendingForm) {
      e.preventDefault();
      confirmAction(form.dataset.confirm, () => { pendingForm = form; form.submit(); }, form.dataset.confirmLabel);
      return;
    }
    const btn = form.querySelector('button[type="submit"]:not([data-no-busy])');
    if (btn && !form.dataset.confirm) { setTimeout(() => { btn.disabled = true; btn.dataset.label = btn.innerHTML; btn.innerHTML = 'Saving…'; }, 0); }
  });

  /** Generic create/edit modal: fills inputs from the trigger's data-record JSON. */
  function openFormModal(trigger) {
    const modal = document.getElementById(trigger.dataset.target);
    if (!modal) return;
    const form = modal.querySelector('form');
    form.reset();
    const record = trigger.dataset.record ? JSON.parse(trigger.dataset.record) : null;
    modal.querySelector('[data-modal-title]').textContent = record ? (trigger.dataset.editTitle || 'Edit') : (trigger.dataset.createTitle || 'Create');
    $$('input, select, textarea', form).forEach(el => {
      if (!el.name || el.name === '_csrf' || el.name === 'action') return;
      if (record && Object.prototype.hasOwnProperty.call(record, el.name)) {
        if (el.type === 'checkbox') el.checked = Number(record[el.name]) === 1;
        else el.value = record[el.name] ?? '';
      } else if (el.name === 'id') el.value = '';
      else if (el.type === 'checkbox') el.checked = el.defaultChecked;
      else if (el.dataset.default !== undefined) el.value = el.dataset.default;
    });
    modal.hidden = false;
    setTimeout(() => form.querySelector('input:not([type="hidden"]), select, textarea')?.focus(), 50);
  }

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') { $$('.modal').forEach(m => m.hidden = true); closeDropdowns(); document.body.classList.remove('sidebar-open'); }
    if (e.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) {
      const s = $('.global-search input'); if (s) { e.preventDefault(); s.focus(); }
    }
  });
  $$('.modal').forEach(m => m.addEventListener('click', (e) => { if (e.target === m) m.hidden = true; }));

  // Auto-submit filter selects
  $$('[data-autosubmit]').forEach(el => el.addEventListener('change', () => el.form.submit()));

  // Re-open a modal after a server-side validation error
  const reopen = document.body.querySelector('[data-reopen-modal]');
  if (reopen) { const m = document.getElementById(reopen.dataset.reopenModal); if (m) m.hidden = false; }

  // ---------- Stock operation forms: live availability preview ----------
  const opForm = $('form[data-stock-form]');
  if (opForm) {
    const mode = opForm.dataset.stockForm; // receive | issue | transfer
    const product = $('[name="product_id"]', opForm);
    const wh = $('[name="warehouse_id"], [name="from_warehouse_id"]', opForm);
    const toWh = $('[name="to_warehouse_id"]', opForm);
    const qty = $('[name="quantity"]', opForm);
    const cost = $('[name="unit_cost"]', opForm);
    const supplier = $('[name="supplier_id"]', opForm);
    const preview = $('#stock-preview');
    let stock = null;
    async function refresh() {
      if (!product.value) { preview.classList.remove('show'); stock = null; return; }
      const data = await api('api/stock.php?product_id=' + encodeURIComponent(product.value));
      if (!data.ok) return;
      stock = data;
      if (cost && !cost.dataset.touched) cost.value = data.product.cost_price;
      if (supplier && !supplier.dataset.touched && data.product.supplier_id) supplier.value = data.product.supplier_id;
      render();
    }
    function render() {
      if (!stock) return;
      const q = parseInt(qty.value || '0', 10) || 0;
      const p = stock.product;
      const level = (id) => (stock.warehouses.find(w => String(w.id) === String(id)) || { quantity: 0 }).quantity;
      let html = '<div class="row"><span>Product</span><strong>' + escapeHtml(p.sku) + ' · ' + escapeHtml(p.name) + '</strong></div>';
      html += '<div class="row"><span>Total on hand (all warehouses)</span><strong>' + stock.total + ' ' + escapeHtml(p.unit) + '</strong></div>';
      html += '<div class="row"><span>Minimum stock level</span><strong>' + p.min_stock + '</strong></div>';
      if (wh && wh.value) {
        const cur = level(wh.value);
        html += '<div class="row"><span>Available in selected ' + (mode === 'transfer' ? 'source' : 'warehouse') + '</span><strong>' + cur + '</strong></div>';
        if (q > 0) {
          const after = mode === 'receive' ? cur + q : cur - q;
          html += '<div class="row"><span>Balance after this operation</span><strong class="' + (after < 0 ? 'warn' : '') + '">' + after + '</strong></div>';
          if (after < 0) html += '<div class="warn">⚠ Not enough stock — the server will reject this operation.</div>';
          else if (mode !== 'receive' && stock.total - q <= p.min_stock) html += '<div class="text-warning">This will put the product at or below its minimum level — a low-stock alert will be raised.</div>';
        }
        if (mode !== 'receive') qty.max = cur;
      }
      if (toWh && toWh.value) html += '<div class="row"><span>Destination currently holds</span><strong>' + level(toWh.value) + '</strong></div>';
      preview.innerHTML = html;
      preview.classList.add('show');
    }
    [cost, supplier].forEach(el => el && el.addEventListener('input', () => el.dataset.touched = '1'));
    product.addEventListener('change', refresh);
    [wh, toWh, qty].forEach(el => el && el.addEventListener('input', render));
    [wh, toWh].forEach(el => el && el.addEventListener('change', render));
    if (product.value) refresh();
  }

  // Poll notification count every 60 s
  if ($('[data-action="toggle-notifications"]')) {
    setInterval(async () => { const d = await api('api/notifications.php?action=count'); if (d.ok) updateBadge(d.unread); }, 60000);
  }
})();
