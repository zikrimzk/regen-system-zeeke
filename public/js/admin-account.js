/* Admin v3 phase A11: the administrator's own notifications inbox and profile. */
window.ReGenAdminAccount = context => {
  const {root, api, safe, formatDate, toast, openConfirmation} = context;
  const {t, number, badge, busy, empty, field, switchRow, pager} = window.ReGenAdminKit('acct', context);
  const moduleView = module => ({operations: 'health', notifications: 'broadcasts'}[module] || module);
  const moduleName = module => { const label = document.querySelector(`#k-nav [data-view="${moduleView(module)}"] .k-nav-label`)?.textContent; return label || ReGenText.get('acct.module_' + module, module); };

  /* ---------- Notifications ----------
     One renderer for the inbox page and the header panel: an icon for the area, the title, the message, and when.
     Unread items carry a dot and a stronger title. Opening an item marks it read and goes to the area it is about. */
  let page = 1;
  let filter = 'all';
  const ICONS = {
    support: '<path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5z"/>',
    security: '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M12 8v5M12 16h.01"/>',
    feedback: '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9z"/>',
    operations: '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
    other: '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
  };
  const toDate = value => new Date(/^\d{4}-\d{2}-\d{2} /.test(value) ? value.replace(' ', 'T') + 'Z' : value);
  const relative = value => {
    const seconds = Math.round((toDate(value).getTime() - Date.now()) / 1000);
    if (Math.abs(seconds) < 45) return t('justNow');
    const units = [['day', 86400], ['hour', 3600], ['minute', 60]];
    const [unit, size] = units.find(([, size]) => Math.abs(seconds) >= size) || units.at(-1);
    if (unit === 'day' && Math.abs(seconds) > 6 * 86400) return formatDate(value);
    return new Intl.RelativeTimeFormat(ReGenText.locale, {numeric: 'auto', style: 'short'}).format(Math.round(seconds / size), unit);
  };
  const dayKey = value => toDate(value).toLocaleDateString('sv-SE', {timeZone: 'Asia/Kuala_Lumpur'});
  const dayLabel = key => {
    const today = new Date().toLocaleDateString('sv-SE', {timeZone: 'Asia/Kuala_Lumpur'});
    const yesterday = new Date(Date.now() - 86400000).toLocaleDateString('sv-SE', {timeZone: 'Asia/Kuala_Lumpur'});
    if (key === today) return t('today');
    if (key === yesterday) return t('yesterday');
    return new Intl.DateTimeFormat(ReGenText.locale, {weekday: 'long', day: 'numeric', month: 'long'}).format(new Date(key + 'T00:00:00+08:00'));
  };
  function notificationItem(item, compact = false) {
    // Problem alerts open the Security monitor, where they can be read and acted on.
    const view = Number(item.incident) && document.querySelector('#k-nav [data-view="security"]:not([hidden])') ? 'security' : moduleView(item.module);
    const unread = !item.read_at;
    return `<li class="k-note-item${unread ? ' is-unread' : ''}" data-id="${Number(item.id)}">
      <span class="k-note-icon is-${safe(ICONS[item.module] ? item.module : 'other')}" aria-hidden="true"><svg viewBox="0 0 24 24">${ICONS[item.module] || ICONS.other}</svg></span>
      <a class="k-note-main" href="/admin/${safe(view)}" data-open="${safe(view)}">
        <span class="k-note-title">${unread ? `<span class="visually-hidden">${safe(t('new'))}: </span>` : ''}${safe(item.title)}</span>
        ${item.body ? `<span class="k-note-body">${safe(item.body)}</span>` : ''}
        <span class="k-note-meta"><time datetime="${safe(item.created_at)}" title="${safe(formatDate(item.created_at))}">${safe(relative(item.created_at))}</time> · ${safe(moduleName(item.module))}</span>
      </a>
      ${compact ? (unread ? '<span class="k-note-dot" aria-hidden="true"></span>' : '') : `<span class="k-note-actions">
        ${unread ? `<button type="button" class="k-icon-button" data-read="${Number(item.id)}" aria-label="${safe(t('markReadNamed', {title: item.title}))}" title="${safe(t('markRead'))}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg></button>` : ''}
        <button type="button" class="k-icon-button" data-remove="${Number(item.id)}" aria-label="${safe(t('removeNamed', {title: item.title}))}" title="${safe(t('remove'))}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2m3 0-1 15H6L5 6"/></svg></button>
      </span>${unread ? '<span class="k-note-dot" aria-hidden="true"></span>' : ''}`}
    </li>`;
  }
  const read = async id => {
    const result = await api('/api/admin/alerts/read', {method: 'POST', body: JSON.stringify(id ? {id} : {})});
    if (!result.success) { toast(t('readFailed'), result.message, 'error'); return false; }
    context.refreshAlerts(); return true;
  };
  // Opening a notification: mark it read first, then go to its area.
  function bindOpen(scope, after = () => {}) {
    scope.querySelectorAll('[data-open]').forEach(link => link.onclick = async event => {
      if (event.button || event.metaKey || event.ctrlKey) return;
      event.preventDefault();
      const item = link.closest('.k-note-item');
      if (item.classList.contains('is-unread')) await read(Number(item.dataset.id));
      after();
      context.show(link.dataset.open, true);
    });
  }

  async function alerts() {
    const data = await api('/api/admin/alerts?page=' + page + (filter === 'unread' ? '&filter=unread' : ''));
    if (context.active() !== 'alerts') return;
    if (!data.success) return context.fail(data.message);
    const pages = Math.max(1, Math.ceil(data.total / 20));
    if (page > pages) { page = pages; return alerts(); }
    const groups = [];
    for (const item of data.items) {
      const key = dayKey(item.created_at);
      if (groups.at(-1)?.key !== key) groups.push({key, items: []});
      groups.at(-1).items.push(item);
    }
    const all = data.all ?? data.total;
    root.innerHTML = `<div class="k-inbox-page">
      <div class="k-toolbar">
        <div class="k-segmented" role="group" aria-label="${safe(t('notifications'))}">
          <button type="button" data-filter="all" aria-pressed="${filter === 'all'}">${safe(t('filterAll'))}<span class="k-count-pill">${safe(number(all))}</span></button>
          <button type="button" data-filter="unread" aria-pressed="${filter === 'unread'}">${safe(t('filterUnread'))}${data.unread ? `<span class="k-count-pill is-accent">${safe(number(data.unread))}</span>` : ''}</button>
        </div>
        <div class="k-actions">
          <button type="button" class="btn btn-secondary btn-sm" data-read-all${data.unread ? '' : ' disabled'}>${safe(t('markAllRead'))}</button>
          <button type="button" class="btn btn-secondary btn-sm" data-clear${all ? '' : ' disabled'}>${safe(t('clearAll'))}</button>
          <a class="btn btn-secondary btn-sm" href="/admin/profile" data-go="profile">${safe(t('preferences'))}</a>
        </div>
      </div>
      <section class="card custom-card k-inbox-card" aria-live="polite">
        ${groups.length ? groups.map(group => `<h2 class="k-note-day">${safe(dayLabel(group.key))}</h2><ul class="k-note-list">${group.items.map(item => notificationItem(item)).join('')}</ul>`).join('')
          : filter === 'unread' ? empty(t('emptyUnread'), t('emptyUnreadHelp')) : empty(t('emptyTitle'), t('emptyHelp'))}
        ${pager(page, pages)}
      </section></div>`;
    root.querySelectorAll('[data-filter]').forEach(button => button.onclick = () => { filter = button.dataset.filter; page = 1; alerts(); });
    root.querySelector('[data-read-all]').onclick = async () => { if (await read()) alerts(); };
    root.querySelectorAll('[data-read]').forEach(button => button.onclick = async () => { button.disabled = true; if (await read(Number(button.dataset.read))) alerts(); else button.disabled = false; });
    bindOpen(root);
    root.querySelector('[data-go]').onclick = event => { if (event.button || event.metaKey || event.ctrlKey) return; event.preventDefault(); context.show('profile', true); };
    root.querySelectorAll('[data-remove]').forEach(button => button.onclick = async () => {
      const row = button.closest('.k-note-item');
      row.classList.add('is-leaving');
      button.disabled = true;
      const result = await api('/api/admin/alerts/' + Number(button.dataset.remove), {method: 'DELETE'});
      if (!result.success) { row.classList.remove('is-leaving'); button.disabled = false; return toast(t('removeFailed'), result.message, 'error'); }
      context.refreshAlerts();
      await alerts();
      (root.querySelector('[data-remove]') || root.querySelector('[data-filter="all"]'))?.focus({preventScroll: true});
    });
    root.querySelector('[data-clear]').onclick = () => openConfirmation({
      title: t('clearTitle'), message: t('clearText'), submitLabel: t('clearAll'),
      onConfirm: async () => {
        const result = await api('/api/admin/alerts', {method: 'DELETE'});
        if (!result.success) throw new Error(result.message || t('removeFailed'));
        page = 1; context.refreshAlerts(); toast(t('cleared'));
        if (context.active() === 'alerts') alerts();
      },
    });
    root.querySelectorAll('[data-page]').forEach(button => button.onclick = () => { page = Number(button.dataset.page); alerts(); });
    context.stamp();
  }

  /* Header panel: the latest notifications, live, without leaving the page. */
  async function panel(target, close) {
    const data = await api('/api/admin/alerts?page=1');
    if (!data.success) { target.innerHTML = `<p class="k-note-panel-empty">${safe(data.message || t('readFailed'))}</p>`; return data; }
    const items = data.items.slice(0, 6);
    target.innerHTML = `<div class="k-note-panel-head"><strong>${safe(t('panelTitle'))}</strong>
        <button type="button" class="btn btn-link k-inline-link" data-panel-read${data.unread ? '' : ' hidden'}>${safe(t('markAllRead'))}</button></div>
      ${items.length ? `<ul class="k-note-list is-compact">${items.map(item => notificationItem(item, true)).join('')}</ul>`
        : `<div class="k-note-panel-empty"><p><strong>${safe(t('emptyUnread'))}</strong></p><p class="k-muted">${safe(t('emptyHelp'))}</p></div>`}
      <a class="k-note-panel-all" href="/admin/alerts" data-panel-all>${safe(t('viewAll'))}</a>`;
    bindOpen(target, close);
    target.querySelector('[data-panel-read]')?.addEventListener('click', async () => { if (await read()) panel(target, close); });
    target.querySelector('[data-panel-all]').onclick = event => { if (event.button || event.metaKey || event.ctrlKey) return; event.preventDefault(); close(); context.show('alerts', true); };
    return data;
  }

  /* ---------- My profile ---------- */
  async function profile() {
    const data = await api('/api/admin/alerts');
    if (context.active() !== 'profile') return;
    if (!data.success) return context.fail(data.message);
    const admin = context.admin(), pref = data.preferences, shared = Number(admin.is_bootstrap);
    root.innerHTML = `
      <section class="card custom-card"><div class="card-header"><h2 class="card-title">${safe(t('yourDetails'))}</h2></div>
        <form class="card-body k-stack" data-profile novalidate>
          <div class="k-grid-2">
            ${field('k-a-first', t('firstName'), `<input class="form-control" id="k-a-first" name="firstName" maxlength="80" required autocomplete="given-name" value="${safe(admin.first_name)}">`)}
            ${field('k-a-last', t('lastName'), `<input class="form-control" id="k-a-last" name="lastName" maxlength="80" required autocomplete="family-name" value="${safe(admin.last_name)}">`)}</div>
          ${field('k-a-email', t('email'), `<input class="form-control" id="k-a-email" type="email" value="${safe(admin.email)}" readonly aria-describedby="k-a-email-help">`, t('emailHelp'))}
          ${shared ? `<p class="k-callout is-info is-page mb-0">${safe(t('sharedAccount'))}</p>` : ''}
          <p class="k-error" role="alert"></p>
          ${shared ? '' : `<div class="k-actions"><button class="btn btn-primary" type="submit">${safe(t('saveDetails'))}</button></div>`}</form></section>
      <section class="card custom-card"><div class="card-header"><h2 class="card-title">${safe(t('notifications'))}</h2></div>
        <form class="card-body k-stack" data-prefs novalidate>
          <fieldset class="k-switches"><legend class="form-label">${safe(t('channels'))}</legend>
            ${switchRow('in_app_enabled', t('inApp'), t('inAppHelp'), pref.in_app_enabled)}
            ${switchRow('email_enabled', t('emailAlerts'), t('emailAlertsHelp'), pref.email_enabled)}
            ${switchRow('browser_enabled', t('browser'), t('browserHelp'), pref.browser_enabled)}</fieldset>
          <div class="k-actions is-start"><button type="button" class="btn btn-secondary btn-sm" data-allow>${safe(t('allowBrowser'))}</button></div>
          <fieldset class="k-switches"><legend class="form-label">${safe(t('topics'))}</legend>
            ${['security', 'support', 'feedback', 'operations'].map(topic => switchRow(topic + '_alerts', t('topic_' + topic), '', pref[topic + '_alerts'])).join('')}</fieldset>
          <p class="k-muted mb-0">${safe(t('prefsNote'))}</p><p class="k-error" role="alert"></p>
          <div class="k-actions"><button class="btn btn-primary" type="submit">${safe(t('savePrefs'))}</button></div></form></section>`;
    const details = root.querySelector('[data-profile]');
    details.onsubmit = async event => {
      event.preventDefault();
      if (shared || !details.reportValidity()) return;
      const button = details.querySelector('[type=submit]');
      busy(button, true, t('saving'));
      const result = await api('/api/admin/profile', {method: 'PUT', body: JSON.stringify({firstName: details.firstName.value, lastName: details.lastName.value})});
      busy(button, false);
      if (!result.success) { details.querySelector('.k-error').textContent = result.message || t('notSaved'); return; }
      Object.assign(admin, result.admin);
      document.getElementById('admin-name').textContent = admin.first_name + ' ' + admin.last_name;
      const avatar = document.getElementById('k-avatar'); if (avatar) avatar.textContent = (Array.from(admin.first_name)[0] || '') + (Array.from(admin.last_name)[0] || '');
      toast(t('detailsSaved'));
    };
    const prefs = root.querySelector('[data-prefs]');
    root.querySelector('[data-allow]').onclick = async () => {
      if (!('Notification' in window)) return toast(t('browserUnsupported'), '', 'warning');
      const permission = await Notification.requestPermission();
      prefs.browser_enabled.checked = permission === 'granted';
      if (permission !== 'granted') toast(t('browserDenied'), '', 'warning');
    };
    prefs.onsubmit = async event => {
      event.preventDefault();
      const error = prefs.querySelector('.k-error');
      error.textContent = '';
      if (prefs.browser_enabled.checked && (!('Notification' in window) || Notification.permission !== 'granted')) { error.textContent = t('allowFirst'); return; }
      const body = Object.fromEntries(Object.keys(pref).map(key => [key, Boolean(prefs[key]?.checked)]));
      const button = prefs.querySelector('[type=submit]');
      busy(button, true, t('saving'));
      const result = await api('/api/admin/preferences', {method: 'PUT', body: JSON.stringify(body)});
      busy(button, false);
      if (!result.success) { error.textContent = result.message || t('notSaved'); return; }
      context.refreshAlerts();
      toast(t('prefsSaved'));
    };
    context.stamp();
  }

  return {views: {alerts, profile}, panel};
};
