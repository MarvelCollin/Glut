(() => {
  const cfg = window.glutClasses;
  if (!cfg || !window.fetch) return;
  const t = cfg.i18n;
  const fmt = (s, ...v) => { let i = 0; return s.replace(/%(\d\$)?[ds]/g, (m, pos) => String(pos ? v[parseInt(pos, 10) - 1] : v[i++])); };
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  const api = async (path, method = 'GET') => {
    const res = await fetch(cfg.root + path, {
      method,
      credentials: 'same-origin',
      headers: cfg.nonce ? { 'X-WP-Nonce': cfg.nonce } : {},
    });
    const body = await res.json().catch(() => ({}));
    if (!res.ok) throw Object.assign(new Error(body.message || t.error), { code: body.code });
    return body;
  };

  const say = (root, text, extra) => {
    const el = root.querySelector('[data-glut-status]');
    if (!el) return;
    el.innerHTML = esc(text) + (extra || '');
    el.classList.add('is-on');
    clearTimeout(el._t);
    el._t = setTimeout(() => el.classList.remove('is-on'), 6000);
  };

  const actionHtml = (s) => {
    if (s.past) return `<span class="glut-tt__note">${esc(t.started)}</span>`;
    if (s.mine && (s.mine.status === 'booked' || s.mine.status === 'waitlist')) {
      const wait = s.mine.status === 'waitlist';
      return `<span class="glut-tt__note">${esc(wait ? fmt(t.waitlist, s.mine.position) : t.booked)}</span>` +
        `<button type="button" class="glut-btn glut-btn--ghost" data-cancel="${s.mine.booking_id}"${!wait && !s.refundable_now ? ' data-late' : ''}>${esc(wait ? t.leave : t.cancel)}</button>`;
    }
    if (s.mine) return `<span class="glut-tt__note">${esc(s.mine.status)}</span>`;
    if (s.offer) return `<a class="glut-btn${s.left > 0 ? '' : ' glut-btn--ghost'}" href="${esc(s.offer.url)}" rel="nofollow">${esc(fmt(s.left > 0 ? t.pay : t.payWait, s.offer.price))}</a>`;
    if (!cfg.loggedIn) return `<a class="glut-btn glut-btn--ghost" href="${esc(cfg.loginUrl)}">${esc(t.login)}</a>`;
    return `<button type="button" class="glut-btn${s.left > 0 ? '' : ' glut-btn--ghost'}" data-book="${s.id}">${esc(s.left > 0 ? t.book : t.join)}</button>`;
  };

  const spotsText = (s) => s.left > 0 ? fmt(t.left, s.left, s.capacity) : (s.waiting > 0 ? fmt(t.full, s.waiting) : t.fullNone);

  const accountText = (data) => data.member ? fmt(t.member, data.member_until || '') : (data.credits === 1 ? t.credit : fmt(t.credits, data.credits));

  const actionKey = (el) => [el.textContent.replace(/\s+/g, ' ').trim(), ...[...el.querySelectorAll('a')].map((a) => a.getAttribute('href'))].join('|');
  const sameAction = (current, next) => actionKey(current) === actionKey(next);

  const refresh = async (root, acted) => {
    const data = await api(`/sessions?from=${root.dataset.from}&days=${root.dataset.days}&class=${root.dataset.class || 0}`);
    data.days.forEach((day) => day.sessions.forEach((s) => {
      const row = root.querySelector(`[data-session="${s.id}"]`);
      if (!row) return;
      const spots = row.querySelector('[data-spots]');
      const before = spots.textContent.trim() + '|' + row.className;
      if (spots.textContent.trim() !== spotsText(s)) spots.textContent = spotsText(s);
      const action = row.querySelector('[data-action]');
      const next = document.createElement('div');
      next.innerHTML = actionHtml(s);
      if (!sameAction(action, next)) action.innerHTML = next.innerHTML;
      row.classList.toggle('is-full', s.left === 0);
      row.classList.toggle('is-booked', !!s.mine && s.mine.status === 'booked');
      row.classList.toggle('is-waitlist', !!s.mine && s.mine.status === 'waitlist');
      if (acted === undefined) return;
      row.classList.remove('is-pulse');
      const changed = String(s.id) === String(acted) || before !== spots.textContent.trim() + '|' + row.className.replace(/\s*is-pulse/, '');
      if (!changed) return;
      void row.offsetWidth;
      row.classList.add('is-pulse');
    }));
  };

  const updateAccount = (root, data) => {
    const line = root.querySelector('[data-glut-account]');
    if (line && typeof data.credits === 'number') {
      const link = line.querySelector('a');
      line.textContent = accountText(data) + ' ';
      if (link) line.appendChild(link);
    }
    document.querySelectorAll('[data-glut-credits]').forEach((el) => { el.textContent = data.credits; });
  };

  const announce = (root, text) => {
    let region = root.querySelector('[data-glut-announce]');
    if (!region) {
      region = document.createElement('span');
      region.className = 'screen-reader-text';
      region.setAttribute('aria-live', 'polite');
      region.dataset.glutAnnounce = '';
      root.appendChild(region);
    }
    region.textContent = '';
    requestAnimationFrame(() => { region.textContent = text; });
  };

  const disarm = (button) => {
    if (!button.dataset.armed) return;
    clearTimeout(button._disarm);
    button.textContent = button.dataset.label;
    button.classList.remove('is-armed');
    delete button.dataset.armed;
    if (button._keep) { button._keep.remove(); button._keep = null; }
  };

  const arm = (root, button, late) => {
    const leaving = /waitlist/i.test(button.dataset.label || button.textContent) || button.closest('.is-waitlist') !== null;
    button.dataset.label = button.textContent;
    button.dataset.armed = '1';
    button.textContent = leaving ? t.yesLeave : (late ? t.yesLate : t.yesCancel);
    button.classList.add('is-armed');
    const keep = document.createElement('button');
    keep.type = 'button';
    keep.className = 'glut-btn glut-btn--ghost glut-btn--keep';
    keep.textContent = t.keep;
    keep.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); disarm(button); button.focus(); });
    button.insertAdjacentElement('afterend', keep);
    button._keep = keep;
    announce(root, leaving ? t.confirmLeave : (late ? t.confirmLate : t.confirmCancel));
    button._disarm = setTimeout(() => disarm(button), 8000);
  };

  const run = async (root, button, kind, id, late) => {
    if (kind === 'cancel' && !button.dataset.armed) { arm(root, button, late); return; }
    disarm(button);
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    try {
      const data = kind === 'book' ? await api(`/sessions/${id}/book`, 'POST') : await api(`/bookings/${id}/cancel`, 'POST');
      say(root, data.message);
      updateAccount(root, data);
      if (root.matches('[data-glut-timetable]')) await refresh(root, kind === 'book' ? id : (button.closest('[data-session]') || {}).dataset?.session);
      else { sessionStorage.setItem('glutSaid', data.message); window.setTimeout(() => window.location.reload(), 600); }
    } catch (err) {
      const extra = err.code === 'glut_no_credits' ? ` <a href="${esc(cfg.passesUrl)}">${esc(t.buy)}</a>` : '';
      say(root, err.message, extra);
      button.disabled = false;
      button.removeAttribute('aria-busy');
    }
  };

  const bindActions = (root) => {
    root.addEventListener('submit', (e) => {
      const form = e.target.closest('[data-glut-form]');
      if (!form) return;
      e.preventDefault();
      const kind = form.dataset.glutForm === 'glut_book' ? 'book' : 'cancel';
      const id = (form.querySelector('[name="session"]') || form.querySelector('[name="booking"]')).value;
      run(root, form.querySelector('button'), kind, id, form.querySelector('.is-late') !== null);
    });
    root.addEventListener('click', (e) => {
      const b = e.target.closest('[data-book],[data-cancel]');
      if (!b) return;
      run(root, b, b.dataset.book ? 'book' : 'cancel', b.dataset.book || b.dataset.cancel, b.hasAttribute('data-late'));
    });
  };

  const bindTabs = (root) => {
    const tabs = [...root.querySelectorAll('[role="tab"]')];
    const panels = [...root.querySelectorAll('[role="tabpanel"]')];
    if (!tabs.length) return;
    const show = (tab, focus) => {
      tabs.forEach((x) => { const on = x === tab; x.setAttribute('aria-selected', on ? 'true' : 'false'); x.tabIndex = on ? 0 : -1; });
      panels.forEach((p) => { p.hidden = p.id !== tab.getAttribute('aria-controls'); });
      if (focus) tab.focus();
      root.dispatchEvent(new CustomEvent('glut:day', { bubbles: true }));
    };
    tabs.forEach((tab, i) => {
      tab.addEventListener('click', () => show(tab, false));
      tab.addEventListener('keydown', (e) => {
        const step = { ArrowRight: 1, ArrowLeft: -1, Home: -i, End: tabs.length - 1 - i }[e.key];
        if (step === undefined) return;
        e.preventDefault();
        show(tabs[(i + step + tabs.length) % tabs.length], true);
      });
    });
    const initial = root.querySelector('[data-initial]');
    show(tabs.find((tab) => initial && tab.getAttribute('aria-controls') === initial.id) || tabs[0], false);
    root.classList.add('is-ready');
  };

  document.querySelectorAll('[data-glut-timetable]').forEach((root) => { bindTabs(root); bindActions(root); refresh(root).catch(() => {}); });
  document.querySelectorAll('[data-glut-member]').forEach((root) => {
    bindActions(root);
    const said = sessionStorage.getItem('glutSaid');
    if (said) { sessionStorage.removeItem('glutSaid'); say(root, said); }
  });
})();
