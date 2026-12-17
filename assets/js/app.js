/* ==========================================================================
   EduSphere CMS — core front-end behaviour
   ========================================================================== */
(function () {
  'use strict';

  const meta = (n) => (document.querySelector(`meta[name="${n}"]`) || {}).content || '';
  const CMS = (window.CMS = window.CMS || {});
  CMS.base = meta('base-url');
  CMS.csrf = meta('csrf-token');
  CMS.url = (p) => CMS.base + '/' + String(p).replace(/^\//, '');
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  CMS.$ = $; CMS.$$ = $$;

  CMS.escape = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  CMS.icons = (root) => { if (window.lucide) window.lucide.createIcons({ attrs: { 'stroke-width': 2 }, nameAttr: 'data-lucide', root: root || document }); };

  /* ------------------------------------------------------------ API -- */
  CMS.api = async function (path, opts = {}) {
    const headers = { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': CMS.csrf, Accept: 'application/json' };
    let body;
    if (opts.data instanceof FormData) body = opts.data;
    else if (opts.data) { body = new URLSearchParams(opts.data); }
    const res = await fetch(CMS.url(path), { method: opts.method || (body ? 'POST' : 'GET'), headers, body, credentials: 'same-origin' });
    let json = {};
    try { json = await res.json(); } catch (e) { json = { ok: false, message: 'Unexpected server response.' }; }
    if (!res.ok && json.ok === undefined) json.ok = false;
    if (res.status === 401) { CMS.toast(json.message || 'Please sign in again.', 'warning'); }
    return json;
  };

  /* --------------------------------------------------------- Toasts -- */
  const toastIcons = { success: 'circle-check', error: 'circle-x', warning: 'triangle-alert', info: 'info' };
  CMS.toast = function (message, type = 'info', timeout = 4500) {
    const stack = $('#toastStack');
    if (!stack) return alert(message);
    const el = document.createElement('div');
    el.className = `toast toast-${type}`;
    el.setAttribute('role', type === 'error' ? 'alert' : 'status');
    el.innerHTML = `<span class="t-icon"><i data-lucide="${toastIcons[type] || 'info'}"></i></span><div class="t-msg">${CMS.escape(message)}</div><button class="t-close" aria-label="Dismiss"><i data-lucide="x"></i></button>`;
    stack.appendChild(el);
    CMS.icons(el);
    const close = () => { el.classList.add('hide'); setTimeout(() => el.remove(), 300); };
    el.querySelector('.t-close').addEventListener('click', close);
    if (timeout) setTimeout(close, timeout);
  };

  /* --------------------------------------------------------- Modals -- */
  let lastFocus = null;
  CMS.openModal = function (sel, data) {
    const m = typeof sel === 'string' ? $(sel) : sel;
    if (!m) return;
    if (data) CMS.fillForm(m, data);
    lastFocus = document.activeElement;
    m.hidden = false;
    m.classList.add('open');
    document.body.classList.add('modal-open');
    const f = m.querySelector('input:not([type=hidden]):not([disabled]), select, textarea, button.btn-primary');
    if (f) setTimeout(() => f.focus(), 60);
  };
  CMS.closeModal = function (m) {
    if (!m) return;
    m.hidden = true;
    m.classList.remove('open');
    if (!$$('.modal.open').length) document.body.classList.remove('modal-open');
    if (lastFocus) lastFocus.focus();
  };
  CMS.fillForm = function (root, data) {
    Object.entries(data).forEach(([k, v]) => {
      if (k === '_title') { const t = root.querySelector('[data-modal-title]'); if (t) t.textContent = v; return; }
      if (k === '_submit') { const b = root.querySelector('[data-modal-submit]'); if (b) b.textContent = v; return; }
      const els = root.querySelectorAll(`[name="${k}"]`);
      els.forEach((el) => {
        if (el.type === 'checkbox') el.checked = !!Number(v) || v === true || v === 'on';
        else if (el.type === 'radio') el.checked = String(el.value) === String(v);
        else if (el.type !== 'file') el.value = v ?? '';
        el.dispatchEvent(new Event('change', { bubbles: true }));
      });
    });
  };
  document.addEventListener('click', (e) => {
    const opener = e.target.closest('[data-modal-open]');
    if (opener) {
      e.preventDefault();
      const target = $(opener.getAttribute('data-modal-open'));
      if (!target) return;
      const form = target.querySelector('form');
      if (opener.hasAttribute('data-reset') && form) form.reset();
      let data = null;
      if (opener.dataset.fill) { try { data = JSON.parse(opener.dataset.fill); } catch (err) { data = null; } }
      CMS.openModal(target, data);
      return;
    }
    if (e.target.closest('[data-modal-close]') || e.target.classList.contains('modal')) {
      const m = e.target.closest('.modal');
      if (m && m.id !== 'confirmModal') CMS.closeModal(m);
    }
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') { const open = $$('.modal.open').pop(); if (open) { if (open.id === 'confirmModal') confirmResolve(false); else CMS.closeModal(open); } }
  });

  /* -------------------------------------------------------- Confirm -- */
  let confirmCb = null;
  function confirmResolve(ok) {
    const m = $('#confirmModal');
    CMS.closeModal(m);
    const cb = confirmCb; confirmCb = null;
    if (cb) cb(ok);
  }
  CMS.confirm = function (text, opts = {}) {
    return new Promise((resolve) => {
      const m = $('#confirmModal');
      if (!m) return resolve(window.confirm(text));
      m.querySelector('[data-confirm-text]').textContent = text || 'Are you sure?';
      m.querySelector('#confirmTitle').textContent = opts.title || 'Please confirm';
      const ok = m.querySelector('[data-confirm-ok]');
      ok.textContent = opts.ok || 'Confirm';
      ok.className = 'btn ' + (opts.tone === 'primary' ? 'btn-primary' : 'btn-danger');
      confirmCb = resolve;
      CMS.openModal(m);
    });
  };
  document.addEventListener('click', (e) => {
    if (e.target.closest('#confirmModal [data-confirm-ok]')) confirmResolve(true);
    else if (e.target.closest('#confirmModal [data-modal-close]') || e.target.id === 'confirmModal') confirmResolve(false);
  });
  // forms & links with data-confirm
  document.addEventListener('submit', async (e) => {
    const form = e.target;
    if (form.dataset.confirm && !form.dataset.confirmed) {
      e.preventDefault();
      const ok = await CMS.confirm(form.dataset.confirm, { title: form.dataset.confirmTitle, ok: form.dataset.confirmOk, tone: form.dataset.confirmTone });
      if (ok) { form.dataset.confirmed = '1'; markLoading(form, e.submitter); HTMLFormElement.prototype.submit.call(form); }
      return;
    }
    if (!e.defaultPrevented) markLoading(form, e.submitter);
  }, true);
  document.addEventListener('click', async (e) => {
    const a = e.target.closest('a[data-confirm]');
    if (!a) return;
    e.preventDefault();
    if (await CMS.confirm(a.dataset.confirm, { title: a.dataset.confirmTitle, ok: a.dataset.confirmOk, tone: a.dataset.confirmTone })) window.location = a.href;
  });
  function markLoading(form, submitter) {
    if (form.hasAttribute('data-no-loading') || form.method.toLowerCase() === 'get') return;
    const btn = submitter || form.querySelector('button[type=submit], button:not([type])');
    if (btn && btn.classList.contains('btn')) setTimeout(() => btn.classList.add('is-loading'), 10);
  }
  window.addEventListener('pageshow', () => $$('.btn.is-loading').forEach((b) => b.classList.remove('is-loading')));

  /* ------------------------------------------------------- Dropdown -- */
  document.addEventListener('click', (e) => {
    const toggle = e.target.closest('[data-dropdown-toggle]');
    const all = $$('[data-dropdown].open');
    if (toggle) {
      const dd = toggle.closest('[data-dropdown]');
      const wasOpen = dd.classList.contains('open');
      all.forEach((d) => d.classList.remove('open'));
      if (!wasOpen) {
        dd.classList.add('open');
        const menu = dd.querySelector('.dropdown-menu');
        if (menu && dd.closest('.table-wrap, .card-body, .modal')) {
          // escape overflow clipping inside scrollable tables
          const r = toggle.getBoundingClientRect();
          menu.style.position = 'fixed';
          menu.style.right = Math.max(8, window.innerWidth - r.right) + 'px';
          const h = menu.offsetHeight;
          menu.style.top = (r.bottom + h + 12 > window.innerHeight ? Math.max(8, r.top - h - 6) : r.bottom + 6) + 'px';
        }
        dd.dispatchEvent(new CustomEvent('dropdown:open', { bubbles: true }));
      }
      return;
    }
    if (!e.target.closest('.dropdown-menu')) all.forEach((d) => d.classList.remove('open'));
  });
  window.addEventListener('scroll', () => $$('.table-wrap [data-dropdown].open').forEach((d) => d.classList.remove('open')), true);

  /* -------------------------------------------------------- Sidebar -- */
  document.addEventListener('click', (e) => {
    if (e.target.closest('[data-sidebar-toggle]')) document.body.classList.add('sidebar-open');
    if (e.target.closest('[data-sidebar-close]')) document.body.classList.remove('sidebar-open');
    if (e.target.closest('[data-public-menu]')) { const l = $('[data-public-links]'); if (l) l.classList.toggle('open'); }
  });

  /* ---------------------------------------------------------- Theme -- */
  document.addEventListener('click', (e) => {
    if (!e.target.closest('[data-theme-toggle]')) return;
    const root = document.documentElement;
    const next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    root.setAttribute('data-theme', next);
    try { localStorage.setItem('cms-theme', next); } catch (err) {}
    if (root.getAttribute('data-theme-source') === 'user') CMS.api('api/theme.php', { data: { theme: next } });
    document.dispatchEvent(new CustomEvent('theme:change', { detail: next }));
  });

  /* ------------------------------------------------------------ Tabs -- */
  document.addEventListener('click', (e) => {
    const t = e.target.closest('[data-tab]');
    if (!t) return;
    e.preventDefault();
    const group = t.closest('[data-tabs]');
    const scope = group ? (group.dataset.tabs ? $(group.dataset.tabs) : group.parentElement) : document;
    $$('[data-tab]', group || document).forEach((b) => b.classList.toggle('active', b === t));
    $$('[data-tab-panel]', scope || document).forEach((p) => p.classList.toggle('active', p.dataset.tabPanel === t.dataset.tab));
    if (t.dataset.tab && history.replaceState) history.replaceState(null, '', '#' + t.dataset.tab);
  });
  function activateHashTab() {
    const h = location.hash.replace('#', '');
    if (!h) return;
    const t = $(`[data-tab="${CSS.escape(h)}"]`);
    if (t) t.click();
  }

  /* ------------------------------------------------------- Accordion -- */
  document.addEventListener('click', (e) => {
    const h = e.target.closest('[data-accordion-toggle]');
    if (h) h.closest('.accordion-item').classList.toggle('open');
  });

  /* ---------------------------------------------- Password visibility -- */
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-password-toggle]');
    if (!b) return;
    const input = b.parentElement.querySelector('input');
    input.type = input.type === 'password' ? 'text' : 'password';
    b.innerHTML = `<i data-lucide="${input.type === 'password' ? 'eye' : 'eye-off'}"></i>`;
    CMS.icons(b);
  });

  /* ------------------------------------------------------ File inputs -- */
  document.addEventListener('change', (e) => {
    const input = e.target;
    if (input.type !== 'file') return;
    const drop = input.closest('.file-drop');
    if (drop && input.files.length) {
      const strong = drop.querySelector('.fd-text strong');
      const small = drop.querySelector('.fd-text small');
      const f = input.files[0];
      if (strong) strong.textContent = f.name;
      if (small) small.textContent = (f.size / 1048576).toFixed(2) + ' MB · ready to upload';
    }
    const previewSel = input.dataset.preview;
    if (previewSel && input.files[0] && input.files[0].type.startsWith('image/')) {
      const img = $(previewSel);
      if (img) {
        const r = new FileReader();
        r.onload = () => {
          if (img.tagName === 'IMG') img.src = r.result;
          else { const n = document.createElement('img'); n.src = r.result; n.className = img.className; n.id = img.id; img.replaceWith(n); }
        };
        r.readAsDataURL(input.files[0]);
      }
      if (input.dataset.autosubmit !== undefined) input.form.submit();
    }
  });
  ['dragenter', 'dragover'].forEach((ev) => document.addEventListener(ev, (e) => { const d = e.target.closest && e.target.closest('.file-drop'); if (d) d.classList.add('dragover'); }));
  ['dragleave', 'drop'].forEach((ev) => document.addEventListener(ev, (e) => { const d = e.target.closest && e.target.closest('.file-drop'); if (d) d.classList.remove('dragover'); }));

  /* ---------------------------------------------- Client table filter -- */
  document.addEventListener('input', (e) => {
    const inp = e.target.closest('[data-table-filter]');
    if (!inp) return;
    const q = inp.value.toLowerCase().trim();
    $$(`${inp.dataset.tableFilter} tbody tr`).forEach((tr) => { tr.hidden = q && !tr.textContent.toLowerCase().includes(q); });
  });

  /* -------------------------------------------------- Auto-submit -- */
  document.addEventListener('change', (e) => {
    const el = e.target.closest('[data-autosubmit]');
    if (el && el.type !== 'file' && el.form) el.form.submit();
  });

  /* -------------------------------------------------------- Bookmarks -- */
  document.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-bookmark]');
    if (!b) return;
    e.preventDefault();
    b.disabled = true;
    const res = await CMS.api('api/bookmark.php', { data: { course_id: b.dataset.course || '', lesson_id: b.dataset.lesson || '' } });
    b.disabled = false;
    if (!res.ok) return CMS.toast(res.message || 'Could not update bookmark.', 'error');
    b.classList.toggle('is-active', res.bookmarked);
    const label = b.querySelector('[data-bookmark-label]');
    if (label) label.textContent = res.bookmarked ? (b.dataset.on || 'Saved') : (b.dataset.off || 'Save');
    b.title = res.bookmarked ? 'Remove bookmark' : 'Bookmark';
    CMS.toast(res.message, 'success', 2500);
    if (!res.bookmarked && b.dataset.removeOnUnbookmark !== undefined) {
      const card = b.closest(b.dataset.removeOnUnbookmark || '.course-card');
      if (card) { card.style.transition = 'opacity .3s, transform .3s'; card.style.opacity = 0; card.style.transform = 'scale(.96)'; setTimeout(() => card.remove(), 300); }
    }
  });

  /* ---------------------------------------------------- Notifications -- */
  const notifTypes = { enrollment: 'user-plus', assignment: 'clipboard-list', quiz: 'list-checks', certificate: 'award', announcement: 'megaphone', discussion: 'messages-square', course: 'book-open', grade: 'badge-check', system: 'bell', review: 'star', account: 'user-round' };
  function setNotifCount(n) {
    $$('[data-notif-count]').forEach((el) => { el.hidden = !n; el.textContent = n > 99 ? '99+' : n; });
  }
  CMS.notifItem = function (n) {
    return `<a class="notif-item${n.is_read == 0 ? ' unread' : ''}" href="${CMS.escape(CMS.url('notifications.php?open=' + n.id))}">
      <span class="notif-icon"><i data-lucide="${notifTypes[n.type] || 'bell'}"></i></span>
      <span class="notif-body"><strong>${CMS.escape(n.title)}</strong>${n.message ? `<p>${CMS.escape(n.message)}</p>` : ''}<small>${CMS.escape(n.ago)}</small></span></a>`;
  };
  async function loadNotifications() {
    const list = $('[data-notif-list]');
    if (!list) return;
    const res = await CMS.api('api/notifications.php');
    if (!res.ok) return;
    setNotifCount(res.unread);
    list.innerHTML = res.items.length ? res.items.map(CMS.notifItem).join('')
      : `<div class="empty-state" style="padding:30px 16px"><div class="empty-icon"><i data-lucide="bell-off"></i></div><h4>You're all caught up</h4><p>New notifications will appear here.</p></div>`;
    CMS.icons(list);
  }
  document.addEventListener('dropdown:open', (e) => { if (e.target.matches('[data-notifications]')) loadNotifications(); });
  document.addEventListener('click', async (e) => {
    if (e.target.closest('[data-notif-readall]')) {
      const res = await CMS.api('api/notifications.php', { data: { action: 'read_all' } });
      if (res.ok) { setNotifCount(0); $$('.notif-item.unread').forEach((n) => n.classList.remove('unread')); CMS.toast('All notifications marked as read', 'success', 2000); }
    }
  });
  if ($('[data-notifications]')) {
    setInterval(async () => {
      if (document.hidden) return;
      const res = await CMS.api('api/notifications.php?count=1');
      if (res.ok) setNotifCount(res.unread);
    }, 60000);
  }

  /* --------------------------------------------------- Global search -- */
  const gs = $('[data-global-search]');
  if (gs) {
    const input = gs.querySelector('input');
    const box = gs.querySelector('[data-search-results]');
    let timer, active = -1, controller;
    const close = () => { box.classList.remove('open'); active = -1; };
    const groups = { courses: ['Courses', 'book-open'], lessons: ['Lessons', 'play-circle'], users: ['People', 'user-round'], announcements: ['Announcements', 'megaphone'], assignments: ['Assignments', 'clipboard-list'] };
    input.addEventListener('input', () => {
      clearTimeout(timer);
      const q = input.value.trim();
      if (q.length < 2) return close();
      timer = setTimeout(async () => {
        box.innerHTML = '<div class="search-empty"><span class="spinner" style="display:inline-block;width:20px;height:20px"></span></div>';
        box.classList.add('open');
        const res = await CMS.api('api/search.php?q=' + encodeURIComponent(q));
        if (!res.ok) return close();
        let html = '';
        Object.entries(groups).forEach(([k, [title, ic]]) => {
          const items = res.results[k] || [];
          if (!items.length) return;
          html += `<div class="search-group-title">${title}</div>` + items.map((r) => `<a class="search-item" href="${CMS.escape(CMS.url(r.url))}"><span class="si-icon"><i data-lucide="${ic}"></i></span><span class="si-text"><strong>${CMS.escape(r.title)}</strong><small>${CMS.escape(r.sub || '')}</small></span></a>`).join('');
        });
        box.innerHTML = html || `<div class="search-empty">No results for “${CMS.escape(q)}”</div>`;
        if (html) box.innerHTML += `<a class="search-item" href="${CMS.escape(CMS.url('search.php?q=' + encodeURIComponent(q)))}"><span class="si-icon"><i data-lucide="search"></i></span><span class="si-text"><strong>See all results</strong></span></a>`;
        CMS.icons(box);
        active = -1;
      }, 250);
    });
    input.addEventListener('keydown', (e) => {
      const items = $$('.search-item', box);
      if (!box.classList.contains('open') || !items.length) return;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        active = (active + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
        items.forEach((it, i) => it.classList.toggle('is-active', i === active));
      } else if (e.key === 'Enter' && active >= 0) { e.preventDefault(); window.location = items[active].href; }
    });
    document.addEventListener('click', (e) => { if (!gs.contains(e.target)) close(); });
    document.addEventListener('keydown', (e) => {
      if (e.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName)) { e.preventDefault(); input.focus(); }
    });
  }

  /* ------------------------------------------------------ Init -- */
  document.addEventListener('DOMContentLoaded', () => {
    CMS.icons();
    (window.__FLASH || []).forEach((f) => CMS.toast(f.message, f.type === 'error' ? 'error' : f.type));
    activateHashTab();
    // animate progress bars in
    $$('.progress > span').forEach((s) => { const w = s.style.width; s.style.width = '0'; requestAnimationFrame(() => setTimeout(() => (s.style.width = w), 50)); });
    // count-up numbers
    $$('[data-countup]').forEach((el) => {
      const target = parseFloat(el.dataset.countup) || 0;
      const dec = (el.dataset.countup.split('.')[1] || '').length;
      const start = performance.now();
      const step = (t) => { const p = Math.min(1, (t - start) / 900); const v = target * (1 - Math.pow(1 - p, 3)); el.textContent = v.toLocaleString(undefined, { minimumFractionDigits: dec, maximumFractionDigits: dec }); if (p < 1) requestAnimationFrame(step); };
      requestAnimationFrame(step);
    });
  });
})();
