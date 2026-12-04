/* Admin v3 phase A11: system settings, support attachments, mail settings, user sessions, security and recovery. */
window.ReGenAdminSettings = context => {
  const {root, api, safe, formatDate, toast, sheet, openConfirmation} = context;
  const {t, number, badge, el, busy, labelTables, table, empty, pager, field, switchRow, readOnly} = window.ReGenAdminKit('set', context);
  const save = async (form, url, method, body, done) => {
    const button = form.querySelector('[type=submit]');
    const error = form.querySelector('.k-error');
    if (error) error.textContent = '';
    busy(button, true, t('saving'));
    const result = await api(url, {method, body: JSON.stringify(body)});
    busy(button, false);
    if (result.cancelled) return false;
    if (!result.success) { if (error) error.textContent = result.message || t('notSaved'); else toast(t('notSaved'), result.message, 'error'); return false; }
    toast(done);
    return result;
  };
  const card = (title, body, {id = '', actions = ''} = {}) => `<section class="card custom-card"${id ? ` aria-labelledby="${id}"` : ''}><div class="card-header k-row"><h2 class="card-title"${id ? ` id="${id}"` : ''}>${safe(title)}</h2>${actions}</div>${body}</section>`;

  /* ---------- System ---------- */
  async function system() {
    const data = await api('/api/admin/settings/system');
    if (context.active() !== 'system') return;
    if (!data.success) return context.fail(data.message);
    const s = data.settings || {};
    const manage = context.can('system.manage');
    const admin = context.admin();
    const bootstrapLocked = Number(admin.is_bootstrap) || (!s.bootstrapAdminEnabled && admin.role !== 'super_admin');
    root.innerHTML = `${manage ? '' : `<p class="k-callout is-info is-page">${safe(t('readOnly'))}</p>`}
      <form class="k-stack" data-system novalidate>
        ${card(t('application'), `<div class="card-body k-grid-2">
          ${field('k-s-name', t('appName'), `<input class="form-control" id="k-s-name" name="appName" maxlength="60" required value="${safe(s.appName)}">`, t('appNameHelp'))}
          ${field('k-s-support', t('supportEmail'), `<input class="form-control" id="k-s-support" name="supportEmail" type="email" maxlength="200" autocomplete="off" value="${safe(s.supportEmail)}">`, t('supportEmailHelp'), true)}</div>`)}
        ${card(t('accounts'), `<div class="card-body k-switches">
          ${switchRow('registrationEnabled', t('registration'), t('registrationHelp'), s.registrationEnabled)}
          ${switchRow('googleLoginEnabled', t('google'), t('googleHelp'), s.googleLoginEnabled)}
          ${switchRow('profileEmailChangeEnabled', t('emailChange'), t('emailChangeHelp'), s.profileEmailChangeEnabled)}
          ${switchRow('userSelfDeleteEnabled', t('selfDelete'), t('selfDeleteHelp'), s.userSelfDeleteEnabled)}</div>`)}
        ${card(t('policy'), `<div class="card-body k-grid-2">
          ${field('k-s-devices', t('maxDevices'), `<input class="form-control k-num-input" id="k-s-devices" name="maxActiveSessions" type="number" min="1" max="20" required value="${Number(s.maxActiveSessions || 5)}" aria-describedby="k-s-devices-help">`, t('maxDevicesHelp'))}
          ${field('k-s-audit', t('auditDays'), `<input class="form-control k-num-input" id="k-s-audit" name="auditRetentionDays" type="number" min="30" max="730" required value="${Number(s.auditRetentionDays || 180)}" aria-describedby="k-s-audit-help">`, t('auditDaysHelp'))}</div>`)}
        <p class="k-error" role="alert"></p>
        ${manage ? `<div class="k-actions"><button class="btn btn-primary" type="submit">${safe(t('saveSettings'))}</button></div>` : ''}
      </form>
      ${card(t('sharedAccess'), `<div class="card-body k-stack">
        <div class="k-row is-start">${badge(s.bootstrapAdminEnabled ? t('on') : t('off'), s.bootstrapAdminEnabled ? 'warning' : 'success')}<p class="mb-0">${safe(t(s.bootstrapAdminEnabled ? 'sharedOnHelp' : 'sharedOffHelp'))}</p></div>
        ${s.bootstrapAdminEnabled ? `<ol class="k-ol"><li>${safe(t('sharedStep1'))}</li><li>${safe(t('sharedStep2'))}</li><li>${safe(t('sharedStep3'))}</li></ol>` : ''}
        ${Number(admin.is_bootstrap) ? `<p class="k-muted mb-0">${safe(t('sharedPersonal'))}</p>` : ''}
        <div class="k-actions is-start"><button type="button" class="btn ${s.bootstrapAdminEnabled ? 'btn-danger' : 'btn-secondary'}" data-bootstrap${bootstrapLocked || !manage ? ' disabled' : ''}>${safe(t(s.bootstrapAdminEnabled ? 'sharedDisable' : 'sharedEnable'))}</button></div></div>`)}`;
    const form = root.querySelector('[data-system]');
    readOnly(form, manage);
    form.onsubmit = async event => {
      event.preventDefault();
      if (!form.reportValidity()) return;
      const body = {appName: form.appName.value, supportEmail: form.supportEmail.value,
        registrationEnabled: form.registrationEnabled.checked, googleLoginEnabled: form.googleLoginEnabled.checked,
        profileEmailChangeEnabled: form.profileEmailChangeEnabled.checked, userSelfDeleteEnabled: form.userSelfDeleteEnabled.checked,
        maxActiveSessions: Number(form.maxActiveSessions.value), auditRetentionDays: Number(form.auditRetentionDays.value)};
      await save(form, '/api/admin/settings/system', 'PUT', body, t('settingsSaved'));
    };
    root.querySelector('[data-bootstrap]').onclick = () => openConfirmation({
      title: t(s.bootstrapAdminEnabled ? 'sharedDisableTitle' : 'sharedEnableTitle'),
      message: t(s.bootstrapAdminEnabled ? 'sharedDisableText' : 'sharedEnableText'),
      submitLabel: t(s.bootstrapAdminEnabled ? 'sharedDisable' : 'sharedEnable'),
      type: s.bootstrapAdminEnabled ? 'danger' : 'standard',
      onConfirm: async () => {
        const result = await api('/api/admin/settings/bootstrap-access', {method: 'PUT', body: JSON.stringify({enabled: !s.bootstrapAdminEnabled})});
        if (!result.success) throw new Error(result.message);
        toast(t(result.enabled ? 'sharedEnabled' : 'sharedDisabled'));
        system();
      },
    });
    context.stamp();
  }

  /* ---------- Support attachments ---------- */
  async function uploads() {
    const data = await api('/api/admin/settings/support-attachments');
    if (context.active() !== 'uploads') return;
    if (!data.success) return context.fail(data.message);
    const l = data.limits, mb = bytes => Math.floor(bytes / 1048576), mb1 = bytes => (bytes / 1048576).toFixed(1);
    const manage = context.can('system.manage');
    root.innerHTML = card(t('attachments'), `<form class="card-body k-stack" novalidate>
      <p class="k-muted mb-0">${safe(t('attachmentsHelp'))}</p>
      <div class="k-grid-3">
        ${field('k-u-files', t('maxFiles'), `<input class="form-control k-num-input" id="k-u-files" name="maxFiles" type="number" min="0" max="12" required value="${Number(l.configuredMaxFiles ?? l.maxFiles)}" aria-describedby="k-u-files-help">`, t('maxFilesHelp'))}
        ${field('k-u-file', t('maxFileMb'), `<input class="form-control k-num-input" id="k-u-file" name="fileMB" type="number" min="1" max="8" required value="${mb(l.maxFileBytes)}">`)}
        ${field('k-u-total', t('maxTotalMb'), `<input class="form-control k-num-input" id="k-u-total" name="totalMB" type="number" min="1" max="30" required value="${mb(l.maxTotalBytes)}">`)}</div>
      <p class="k-callout is-info is-page mb-0">${safe(t('effectiveLimits', {file: mb1(l.effectiveMaxFileBytes), total: mb1(l.effectiveMaxTotalBytes)}))}</p>
      <p class="k-error" role="alert"></p>
      ${manage ? `<div class="k-actions"><button class="btn btn-primary" type="submit">${safe(t('saveLimits'))}</button></div>` : ''}</form>`);
    const form = root.querySelector('form');
    readOnly(form, manage);
    form.onsubmit = async event => {
      event.preventDefault();
      if (!form.reportValidity()) return;
      if (await save(form, '/api/admin/settings/support-attachments', 'PUT', {maxFiles: Number(form.maxFiles.value), maxFileBytes: Number(form.fileMB.value) * 1048576, maxTotalBytes: Number(form.totalMB.value) * 1048576}, t('limitsSaved'))) uploads();
    };
    context.stamp();
  }

  /* ---------- Mail settings ---------- */
  async function email() {
    const data = await api('/api/admin/email');
    if (context.active() !== 'email') return;
    if (!data.success) return context.fail(data.message);
    const s = data.status || {}, rows = (data.recent || []).slice(0, 8);
    const manage = context.can('email.manage');
    const tone = {accepted: 'success', sent: 'success', failed: 'danger'};
    root.innerHTML = `
      ${s.configured ? '' : `<p class="k-callout is-warning is-page">${safe(t('mailMissing'))}</p>`}
      ${card(t('mailServer'), `<div class="card-body k-stack"><dl class="k-facts">
          <div><dt>${safe(t('status'))}</dt><dd>${badge(t(s.configured ? 'ready' : 'notReady'), s.configured ? 'success' : 'danger')}</dd></div>
          <div><dt>${safe(t('transport'))}</dt><dd>${safe(String(s.transport || 'smtp').toUpperCase())} <span class="k-muted">· ${safe(t(s.smtpConfigured ? 'credentialsSet' : 'credentialsMissing'))}</span></dd></div>
          <div><dt>${safe(t('sender'))}</dt><dd>${safe(s.fromEmailMasked || t('notSet'))}</dd></div>
          <div><dt>${safe(t('appUrl'))}</dt><dd>${safe(t(s.appUrlConfigured ? 'appUrlOk' : 'appUrlBad'))}</dd></div></dl>
          ${manage && s.smtpConfigurationHint ? `<p class="k-muted mb-0">${safe(s.smtpConfigurationHint)}</p>` : ''}</div>`,
        {actions: manage ? `<button type="button" class="btn btn-secondary" data-configure>${safe(t('editServer'))}</button>` : ''})}
      ${manage ? card(t('sendTest'), `<form class="card-body k-inline-form" data-test novalidate>
          ${field('k-m-test', t('testRecipient'), `<input class="form-control" id="k-m-test" name="email" type="email" autocomplete="email" required aria-describedby="k-m-test-help">`, t('testHelp'))}
          <div class="k-actions"><button class="btn btn-primary" type="submit">${safe(t('sendTestButton'))}</button></div><p class="k-error w-100" role="alert"></p></form>`) : ''}
      ${card(t('recent'), rows.length ? table([t('time'), t('purpose'), t('recipient'), t('result'), t('requestId')], rows.map(r => `<tr><td>${safe(formatDate(r.created_at))}</td><td>${safe(ReGenText.get('mail.purpose_' + r.purpose, r.purpose))}</td><td>${safe(r.recipient_mask)}</td><td>${badge(ReGenText.get('mail.status_' + r.status, r.status), tone[r.status] || 'neutral')}</td><td><code class="k-code">${safe(r.request_id || '—')}</code></td></tr>`)) : empty(t('noDeliveries')),
        {actions: `<a class="btn btn-secondary btn-sm" href="/admin/deliverylog" data-go="deliverylog">${safe(t('openLog'))}</a>`})}`;
    labelTables();
    root.querySelector('[data-go]').onclick = event => { if (event.button || event.metaKey || event.ctrlKey) return; event.preventDefault(); context.show('deliverylog', true); };
    root.querySelector('[data-configure]')?.addEventListener('click', configure);
    const test = root.querySelector('[data-test]');
    if (test) test.onsubmit = async event => {
      event.preventDefault();
      if (!test.reportValidity()) return;
      if (await save(test, '/api/admin/email/test', 'POST', {email: test.email.value}, t('testAccepted'))) email();
    };
    context.stamp();
  }
  async function configure() {
    const result = await api('/api/admin/email/config');
    if (!result.success) return toast(t('loadFailed'), result.message, 'error');
    const s = result.settings;
    const form = el(`<form class="k-stack" novalidate>
      <p class="k-muted">${safe(t('serverHelp'))}</p>
      <div class="k-grid-2">
        ${field('k-c-host', t('host'), `<input class="form-control" id="k-c-host" name="host" maxlength="253" required value="${safe(s.host)}" autocomplete="off">`)}
        ${field('k-c-port', t('port'), `<select class="form-select" id="k-c-port" name="port">${[587, 465, 2525, 25].map(p => `<option value="${p}"${Number(s.port) === p ? ' selected' : ''}>${p}</option>`).join('')}</select>`)}
        ${field('k-c-enc', t('encryption'), `<select class="form-select" id="k-c-enc" name="encryption"><option value="tls"${s.encryption === 'tls' ? ' selected' : ''}>STARTTLS</option><option value="ssl"${s.encryption === 'ssl' ? ' selected' : ''}>TLS / SSL</option></select>`)}
        ${field('k-c-user', t('username'), `<input class="form-control" id="k-c-user" name="username" maxlength="200" required autocomplete="off" value="${safe(s.username)}">`)}</div>
      ${field('k-c-pass', t('mailPassword'), `<input class="form-control" id="k-c-pass" name="smtpPassword" type="password" maxlength="1000" autocomplete="new-password"${s.passwordConfigured ? '' : ' required'} aria-describedby="k-c-pass-help">`, t(s.passwordConfigured ? 'keepPassword' : 'enterPassword'), s.passwordConfigured)}
      <div class="k-grid-2">
        ${field('k-c-from', t('fromEmail'), `<input class="form-control" id="k-c-from" name="fromEmail" type="email" required value="${safe(s.fromEmail)}">`)}
        ${field('k-c-name', t('fromName'), `<input class="form-control" id="k-c-name" name="fromName" maxlength="100" required value="${safe(s.fromName)}">`)}</div>
      ${field('k-c-admin', t('adminPassword'), `<input class="form-control" id="k-c-admin" name="adminPassword" type="password" maxlength="128" required autocomplete="current-password" aria-describedby="k-c-admin-help">`, t('adminPasswordHelp'))}
      <p class="k-error" role="alert"></p>
      <div class="k-actions k-sticky-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(t('saveServer'))}</button></div></form>`);
    const view = sheet(t('mailServer'), form);
    form.querySelector('[data-cancel]').onclick = view.requestClose;
    form.onsubmit = async event => {
      event.preventDefault();
      if (!form.reportValidity()) return;
      const body = Object.fromEntries(new FormData(form));
      body.port = Number(body.port);
      if (await save(form, '/api/admin/email/config', 'PUT', body, t('serverSaved'))) { view.close(); email(); }
    };
  }

  /* ---------- User sessions ---------- */
  async function operations() {
    const manage = context.can('operations.manage');
    root.innerHTML = card(t('signOutAll'), `<div class="card-body k-stack">
      <p class="mb-0">${safe(t('signOutAllHelp'))}</p>
      <ul class="k-muted mb-0"><li>${safe(t('signOutAllNote1'))}</li><li>${safe(t('signOutAllNote2'))}</li></ul>
      <div class="k-actions is-start"><button type="button" class="btn btn-danger" data-revoke${manage ? '' : ' disabled'}>${safe(t('signOutAllButton'))}</button></div>
      ${manage ? '' : `<p class="k-muted mb-0">${safe(t('superOnly'))}</p>`}</div>`);
    const phrase = 'SIGN OUT ALL USERS';
    root.querySelector('[data-revoke]').onclick = () => openConfirmation({
      title: t('signOutAllTitle'), message: t('signOutAllText'), submitLabel: t('signOutAllButton'), phrase,
      onConfirm: async () => {
        const result = await api('/api/admin/operations/revoke-all-sessions', {method: 'POST', body: JSON.stringify({confirmation: phrase})});
        if (!result.success) throw new Error(result.message || t('notSaved'));
        toast(t('signedOut', {count: number(result.sessionsRevoked)}), '', 'warning', 7000);
      },
    });
    context.stamp();
  }

  /* ---------- Security ---------- */
  const severity = {critical: 'danger', high: 'danger', warning: 'warning', medium: 'warning', low: 'info', info: 'info'};
  const factOrder = ['request', 'object', 'type', 'source', 'sqlState', 'databaseCode', 'transportCode', 'context', 'reference'];
  const canOpen = view => !!document.querySelector(`#k-nav [data-view="${view}"]:not([hidden])`);
  function issueButtons(item, manage) {
    const guide = item.guide, resolved = item.status === 'resolved', buttons = [];
    const button = (action, label, tone = 'btn-secondary') => `<button type="button" class="btn ${tone} btn-sm" data-act="${action}" data-id="${Number(item.id)}">${safe(t(label))}</button>`;
    const link = (view, label) => canOpen(view) ? `<a class="btn btn-secondary btn-sm" href="/admin/${view}" data-view-link="${view}">${safe(t(label))}</a>` : '';
    for (const action of (resolved ? [] : guide?.actions || [])) {
      if (action === 'check' && manage) buttons.push(button('check', 'checkAgain'));
      if (action === 'testLive' && context.can('operations.manage')) buttons.push(button('testLive', 'testLive', 'btn-primary'));
      if (action === 'restrict' && manage && item.networkHash && !item.networkBlocked) buttons.push(button('restrict', 'restrict', 'btn-danger'));
      if (action === 'retryMail' && context.can('notifications.manage')) buttons.push(button('retryMail', 'retryFailed', 'btn-primary'));
      if (action === 'sendMail' && context.can('notifications.manage')) buttons.push(button('sendMail', 'sendWaiting', 'btn-primary'));
      if (action === 'deliverylog') buttons.push(link('deliverylog', 'openLog'));
      if (action === 'health') buttons.push(link('health', 'openHealth'));
      if (action === 'recovery') buttons.push(link('recovery', 'openRecovery'));
      if (action === 'audit') buttons.push(link('audit', 'openAudit'));
      if (action === 'email') buttons.push(link('email', 'openEmail'));
    }
    if (guide && Object.keys(guide.facts).length) buttons.push(button('copy', 'copyDetails'));
    if (manage) {
      buttons.push(button('note', 'addNote'));
      if (!resolved) buttons.push(button('resolve', 'markResolved'));
    }
    return buttons.join('');
  }
  function issue(item, manage) {
    const guide = item.guide, resolved = item.status === 'resolved';
    const facts = guide ? factOrder.filter(key => guide.facts[key]).map(key => `<div><dt>${safe(t('fact_' + key))}</dt><dd>${safe(guide.facts[key])}</dd></div>`).join('') : '';
    const seen = item.occurrences > 1 ? t('seenTimes', {count: number(item.occurrences), date: formatDate(item.first_seen)}) : formatDate(item.created_at);
    return `<li class="k-issue">
      <div class="k-issue-head"><h3>${safe(guide?.title || item.title)}</h3>
        <div class="k-issue-badges">${badge(t('sev_' + item.severity), severity[item.severity] || 'neutral')}${badge(t('state_' + item.status), resolved ? 'success' : item.status === 'acknowledged' ? 'info' : 'warning')}${item.networkBlocked ? badge(t('networkBlocked'), 'info') : ''}</div></div>
      <p class="k-muted">${safe(seen)}${item.occurrences > 1 ? ' · ' + safe(t('latest', {date: formatDate(item.created_at)})) : ''}</p>
      <p>${safe(guide?.meaning || item.details)}</p>
      ${guide && !resolved ? `<p class="k-issue-label">${safe(t('whatToDo'))}</p><ol>${guide.steps.map(step => `<li>${safe(step)}</li>`).join('')}</ol>` : ''}
      ${item.resolution_note ? `<p class="k-muted">${safe(t('noteLine', {note: item.resolution_note}))}</p>` : ''}
      ${facts ? `<details><summary>${safe(t('techDetails'))}</summary><dl class="k-facts">${facts}</dl></details>` : ''}
      <div class="k-actions is-start">${issueButtons(item, manage)}</div></li>`;
  }
  const ISSUES_PER_PAGE = 5;
  // Kept between refreshes, so acting on an issue does not send you back to the first page.
  const issuePage = {open: 1, done: 1};
  function issueList(kind, items, manage) {
    const pages = Math.max(1, Math.ceil(items.length / ISSUES_PER_PAGE));
    const page = issuePage[kind] = Math.min(Math.max(1, issuePage[kind]), pages);
    return `<ul class="k-issues">${items.slice((page - 1) * ISSUES_PER_PAGE, page * ISSUES_PER_PAGE).map(i => issue(i, manage)).join('')}</ul>${pager(page, pages)}`;
  }
  const summaryIcons = {
    issues: '<path d="M12 4 3 19h18Z"/><path d="M12 10v4M12 16.5h.01"/>',
    events: '<path d="M12 3 5 6v5c0 4.5 3 8 7 10 4-2 7-5.5 7-10V6Z"/><path d="m9 12 2 2 4-4"/>',
    blocks: '<circle cx="12" cy="12" r="8.5"/><path d="m6 6 12 12"/>',
  };
  const summaryTile = (key, label, value, note, tone, target) => `<button type="button" class="k-sec-tile" data-tone="${tone}" data-jump="${target}">
    <span class="k-sec-icon" aria-hidden="true"><svg viewBox="0 0 24 24">${summaryIcons[key]}</svg></span>
    <span class="k-sec-copy"><span class="k-sec-label">${safe(label)}</span><strong class="k-sec-value">${safe(number(value))}</strong><span class="k-sec-note">${safe(note)}</span></span></button>`;
  function summary(data, open) {
    const events = data.counts.reduce((sum, row) => sum + Number(row.count), 0);
    const checkable = open.filter(i => i.guide?.actions.includes('check')).length;
    const top = data.events.find(e => e.event_type === data.counts[0]?.event_type);
    const ends = data.blocks.map(b => b.expires_at).sort()[0];
    const issuesNote = open.length ? [t('sumRecheck', {count: number(checkable)}), t('sumPerson', {count: number(open.length - checkable)})].join(' · ') : t('sumClear');
    return `<div class="k-sec-summary">
      ${summaryTile('issues', t('openIssues'), open.length, issuesNote, open.length ? 'attention' : 'clear', 'k-sec-issues')}
      ${summaryTile('events', t('events24h'), events, events ? (top ? t('sumTopEvent', {event: top.label}) : '') : t('sumNoEvents'), 'neutral', 'k-sec-events')}
      ${summaryTile('blocks', t('activeBlocks'), data.blocks.length, ends ? t('sumNextEnd', {date: formatDate(ends)}) : t('sumNoBlocks'), 'neutral', 'k-sec-blocks')}
    </div><p class="k-muted k-sec-scope">${safe(t('scopeNote'))}</p>`;
  }
  async function security() {
    const data = await api('/api/admin/security');
    if (context.active() !== 'security') return;
    if (!data.success) return context.fail(data.message);
    const manage = context.can('security.manage');
    const incidents = data.incidents || [];
    const lists = {open: incidents.filter(i => i.status !== 'resolved'), done: incidents.filter(i => i.status === 'resolved')};
    const {open, done} = lists;
    root.innerHTML = `
      ${summary(data, open)}
      ${card(t('issues'), `${open.length ? `<div data-issue-list="open">${issueList('open', open, manage)}</div>` : empty(t('noIssues'))}
        ${done.length ? `<details class="k-issues-done"><summary>${safe(t('resolvedIssues', {count: number(done.length)}))}</summary><div data-issue-list="done">${issueList('done', done, manage)}</div></details>` : ''}`,
        {id: 'k-sec-issues', actions: manage && open.some(i => i.guide?.actions.includes('check')) ? `<button type="button" class="btn btn-secondary btn-sm k-check-all" data-check-all>${safe(t('checkAll'))}</button>` : ''})}
      ${card(t('blocks'), data.blocks.length ? table([t('network'), t('reason'), t('expires'), ''], data.blocks.map(b => `<tr><td>${safe(b.label)}</td><td>${safe(b.reason)}</td><td>${safe(formatDate(b.expires_at))}</td><td class="k-cell-actions">${manage ? `<button type="button" class="btn btn-secondary btn-sm" data-unblock="${safe(b.identity_hash)}">${safe(t('removeBlock'))}</button>` : ''}</td></tr>`)) : empty(t('noBlocks'), t('blocksHelp')), {id: 'k-sec-blocks'})}
      ${card(t('events'), data.events.length ? table([t('time'), t('event'), t('actor'), t('network'), ''], data.events.map(e => `<tr><td>${safe(formatDate(e.created_at))}</td><td>${safe(e.label || e.event_type)}<p class="k-muted mb-0"><code class="k-code">${safe(e.event_type)}</code></p></td><td>${safe(t('actor_' + e.actor_type, {}) === 'actor_' + e.actor_type ? e.actor_type : t('actor_' + e.actor_type))}${e.actor_id ? ' #' + Number(e.actor_id) : ''}</td><td><code class="k-code">${safe(String(e.ip_hash).slice(0, 12))}</code><p class="k-muted mb-0">${safe(e.user_agent)}</p></td><td class="k-cell-actions">${manage ? `<button type="button" class="btn btn-secondary btn-sm" data-block="${safe(e.ip_hash)}">${safe(t('restrict'))}</button>` : ''}</td></tr>`)) : empty(t('noEvents')), {id: 'k-sec-events'})}`;
    labelTables();
    root.querySelector('[data-check-all]')?.addEventListener('click', event => checkAll(event.currentTarget));
    root.querySelectorAll('[data-jump]').forEach(tile => tile.onclick = () => {
      const heading = document.getElementById(tile.dataset.jump);
      if (!heading) return;
      heading.tabIndex = -1; heading.focus({preventScroll: true});
      heading.closest('section').scrollIntoView({block: 'start'});
    });
    root.querySelectorAll('[data-issue-list]').forEach(box => box.onclick = event => {
      const kind = box.dataset.issueList;
      const turn = event.target.closest('[data-page]');
      if (turn) {
        issuePage[kind] = Number(turn.dataset.page);
        box.innerHTML = issueList(kind, lists[kind], manage);
        const first = box.querySelector('h3'); first.tabIndex = -1; first.focus({preventScroll: true});
        box.scrollIntoView({block: 'start'});
        return;
      }
      const button = event.target.closest('[data-act]');
      if (button) return act(button, incidents.find(i => Number(i.id) === Number(button.dataset.id)));
      const link = event.target.closest('[data-view-link]');
      if (link && !(event.button || event.metaKey || event.ctrlKey)) { event.preventDefault(); context.show(link.dataset.viewLink, true); }
    });
    root.querySelectorAll('[data-unblock]').forEach(button => button.onclick = () => openConfirmation({
      title: t('removeBlockTitle'), message: t('removeBlockText'), submitLabel: t('removeBlock'), type: 'standard',
      onConfirm: async () => { const result = await api('/api/admin/security/blocks/' + encodeURIComponent(button.dataset.unblock), {method: 'DELETE', body: '{}'}); if (!result.success) throw new Error(result.message); toast(t('blockRemoved')); security(); },
    }));
    root.querySelectorAll('[data-block]').forEach(button => button.onclick = () => restrict(button.dataset.block));
    context.stamp();
  }
  async function testLive(button, base) {
    busy(button, true, t('testing'));
    const result = await api('/api/admin/monitoring/realtime-test', {method: 'POST', body: '{}'});
    busy(button, false);
    if (result.cancelled) return;
    if (result.ok) {
      // A passing test clears the condition, so the issue can be closed in the same step.
      if (context.can('security.manage')) await api(base + '/check', {method: 'POST', body: '{}'});
      toast(t('testPassed'), result.message, 'success', 9000);
      return security();
    }
    const item = button.closest('.k-issue');
    const note = item.querySelector('[data-live-result]') || item.appendChild(el('<p class="k-callout is-warning" role="status" data-live-result></p>'));
    note.textContent = result.message || t('notSaved');
  }
  async function checkAll(button) {
    busy(button, true, t('checking'));
    const result = await api('/api/admin/security/incidents/check', {method: 'POST', body: '{}'});
    busy(button, false);
    if (result.cancelled) return;
    if (!result.success) return toast(t('notSaved'), result.message, 'error');
    toast(t('checkAllFinished'), t('checkAllDone', {cleared: number(result.cleared), still: number(result.still), manual: number(result.manual)}), result.still || result.manual ? 'warning' : 'success', 10000);
    await security();
    root.querySelector('[data-check-all]')?.focus({preventScroll: true});
  }
  async function act(button, item) {
    const send = async (url, method, body) => {
      const result = await api(url, {method, body: JSON.stringify(body)});
      if (!result.success && !result.cancelled) throw new Error(result.message || t('notSaved'));
      return result;
    };
    const confirmThen = (key, label, url, body, done) => openConfirmation({
      title: t(key + 'Title'), message: t(key + 'Text'), submitLabel: t(label), type: 'standard',
      onConfirm: async () => { const result = await send(url, 'POST', body); if (result.cancelled) return; toast(done(result)); security(); },
    });
    const base = '/api/admin/security/incidents/' + Number(item.id);
    if (button.dataset.act === 'note') return followUp(item);
    if (button.dataset.act === 'restrict') return restrict(item.networkHash);
    if (button.dataset.act === 'retryMail') return confirmThen('retryFailed', 'retryFailed', '/api/admin/notifications/retry', {all: true}, r => t('retryQueuedCount', {count: number(r.queued)}));
    if (button.dataset.act === 'sendMail') return confirmThen('sendWaiting', 'sendWaiting', '/api/admin/notifications/run', {}, r => r.busy ? t('sendBusy') : t('sendDone', {accepted: number(r.accepted || 0), failed: number(r.failed || 0)}));
    if (button.dataset.act === 'resolve') return openConfirmation({
      title: t('resolveTitle'), message: t('resolveText'), submitLabel: t('markResolved'), type: 'standard',
      onConfirm: async () => { await send(base, 'PATCH', {status: 'resolved', note: t('resolvedNote'), includeRepeats: true}); toast(t('followUpSaved')); security(); },
    });
    if (button.dataset.act === 'copy') {
      const text = [item.guide.title, ...factOrder.filter(key => item.guide.facts[key]).map(key => t('fact_' + key) + ': ' + item.guide.facts[key])].join('\n');
      try { await navigator.clipboard.writeText(text); toast(t('copied')); }
      catch { toast(t('copyFailed'), text, 'warning', 10000); }
      return;
    }
    if (button.dataset.act === 'testLive') return testLive(button, base);
    busy(button, true, t('checking'));
    const result = await api(base + '/check', {method: 'POST', body: '{}'});
    busy(button, false);
    if (result.cancelled) return;
    if (!result.success) return toast(t('notSaved'), result.message, 'error');
    if (!result.cleared) return toast(t('checkStill'), t('checkStillHelp'), 'warning', 7000);
    toast(t('checkCleared')); security();
  }
  function followUp(item) {
    const form = el(`<form class="k-stack" novalidate>
      <div class="k-callout is-info is-page"><p><strong>${safe(item.guide?.title || item.title)}</strong></p></div>
      <fieldset class="k-stack"><legend class="form-label">${safe(t('state'))}</legend>${['acknowledged', 'resolved'].map(v => `<label class="form-check k-check"><input class="form-check-input" type="radio" name="status" value="${v}"${(item.status === v || (v === 'acknowledged' && item.status !== 'resolved')) ? ' checked' : ''}> <span>${safe(t('state_' + v))}</span></label>`).join('')}</fieldset>
      ${field('k-i-note', t('checkedNote'), `<textarea class="form-control" id="k-i-note" name="note" rows="5" minlength="10" maxlength="1000" required>${safe(item.resolution_note || '')}</textarea>`)}
      ${item.occurrences > 1 ? `<label class="form-check k-check"><input class="form-check-input" type="checkbox" name="repeats" checked> <span>${safe(t('includeRepeats'))}</span></label>` : ''}
      <p class="k-error" role="alert"></p>
      <div class="k-actions k-sticky-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(t('saveFollowUp'))}</button></div></form>`);
    const view = sheet(t('followUpTitle', {id: item.id}), form);
    form.querySelector('[data-cancel]').onclick = view.requestClose;
    form.onsubmit = async event => {
      event.preventDefault();
      if (!form.reportValidity()) return;
      if (await save(form, '/api/admin/security/incidents/' + Number(item.id), 'PATCH', {status: form.elements.status.value, note: form.elements.note.value, includeRepeats: !!form.elements.repeats?.checked}, t('followUpSaved'))) { view.close(); security(); }
    };
  }
  function restrict(hash) {
    const form = el(`<form class="k-stack" novalidate>
      <p class="k-callout is-warning is-page">${safe(t('restrictWarning'))}</p>
      <p class="mb-0">${safe(t('networkId'))} <code class="k-code">${safe(String(hash).slice(0, 12))}</code></p>
      ${field('k-r-reason', t('reason'), `<input class="form-control" id="k-r-reason" name="reason" maxlength="300" required>`)}
      ${field('k-r-hours', t('hours'), `<input class="form-control k-num-input" id="k-r-hours" name="hours" type="number" min="1" max="168" value="1" required aria-describedby="k-r-hours-help">`, t('hoursHelp'))}
      <p class="k-error" role="alert"></p>
      <div class="k-actions k-sticky-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-danger" type="submit">${safe(t('restrict'))}</button></div></form>`);
    const view = sheet(t('restrictTitle'), form, {compact: true});
    form.querySelector('[data-cancel]').onclick = view.requestClose;
    form.onsubmit = async event => {
      event.preventDefault();
      if (!form.reportValidity()) return;
      if (await save(form, '/api/admin/security/blocks', 'POST', {identityHash: hash, reason: form.reason.value, hours: Number(form.hours.value)}, t('restricted'))) { view.close(); security(); }
    };
  }

  /* ---------- Recovery ---------- */
  const size = bytes => bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
  async function recovery() {
    const data = await api('/api/admin/recovery');
    if (context.active() !== 'recovery') return;
    if (!data.success) return context.fail(data.message);
    const manage = context.can('recovery.manage');
    const p = data.policy;
    root.innerHTML = `<p class="k-callout is-info is-page">${safe(t('recoveryNote'))}</p>
      ${card(t('points'), data.items.length ? table([t('point'), t('account'), t('created'), t('size'), t('lastRestored'), ''], data.items.map(s => `<tr><td><strong>#${Number(s.id)} ${safe(s.label)}</strong></td><td>${safe(s.email)}<p class="k-muted mb-0">${safe(t('userId', {id: s.user_id}))}</p></td><td>${safe(formatDate(s.created_at))}</td><td class="k-num">${safe(size(Number(s.bytes)))}</td><td>${s.restored_at ? safe(formatDate(s.restored_at)) : `<span class="k-muted">${safe(t('never'))}</span>`}</td><td class="k-cell-actions"><button type="button" class="btn btn-secondary btn-sm" data-inspect="${Number(s.id)}">${safe(t(manage ? 'reviewRestore' : 'review'))}</button></td></tr>`)) : empty(t('noPoints'), t('noPointsHelp')))}
      ${manage ? card(t('createPoint'), `<form class="card-body k-stack" data-create novalidate><div class="k-grid-2">
          ${field('k-p-user', t('userIdLabel'), `<input class="form-control k-num-input" id="k-p-user" name="userId" type="number" min="1" required inputmode="numeric" aria-describedby="k-p-user-help">`, t('userIdHelp'))}
          ${field('k-p-label', t('label'), `<input class="form-control" id="k-p-label" name="label" maxlength="180" required value="${safe(t('labelDefault'))}">`)}</div>
          <p class="k-error" role="alert"></p><div class="k-actions"><button class="btn btn-primary" type="submit">${safe(t('createButton'))}</button></div></form>`) : ''}
      ${card(t('historyPolicy'), `<form class="card-body k-stack" data-policy novalidate>
        ${switchRow('autoEnabled', t('autoHistory'), t('autoHistoryHelp'), p.autoEnabled)}
        <div class="k-grid-3">
          ${field('k-h-max', t('maxPoints'), `<input class="form-control k-num-input" id="k-h-max" name="maxPoints" type="number" min="2" max="50" required value="${Number(p.maxPoints)}">`)}
          ${field('k-h-int', t('interval'), `<input class="form-control k-num-input" id="k-h-int" name="intervalMinutes" type="number" min="5" max="1440" required value="${Number(p.intervalMinutes)}">`)}
          ${field('k-h-days', t('retention'), `<input class="form-control k-num-input" id="k-h-days" name="retentionDays" type="number" min="1" max="365" required value="${Number(p.retentionDays)}">`)}</div>
        <p class="k-muted mb-0">${safe(t('policyHelp'))}</p><p class="k-error" role="alert"></p>
        ${manage ? `<div class="k-actions"><button class="btn btn-secondary" type="submit">${safe(t('savePolicy'))}</button></div>` : ''}</form>`)}`;
    labelTables();
    const policy = root.querySelector('[data-policy]');
    readOnly(policy, manage);
    policy.onsubmit = async event => {
      event.preventDefault();
      if (!policy.reportValidity()) return;
      if (await save(policy, '/api/admin/recovery/policy', 'PUT', {autoEnabled: policy.autoEnabled.checked, maxPoints: Number(policy.maxPoints.value), intervalMinutes: Number(policy.intervalMinutes.value), retentionDays: Number(policy.retentionDays.value)}, t('policySaved'))) recovery();
    };
    const create = root.querySelector('[data-create]');
    if (create) create.onsubmit = async event => {
      event.preventDefault();
      if (!create.reportValidity()) return;
      if (await save(create, '/api/admin/recovery', 'POST', {userId: Number(create.userId.value), label: create.label.value}, t('pointCreated'))) recovery();
    };
    root.querySelectorAll('[data-inspect]').forEach(button => button.onclick = () => inspect(Number(button.dataset.inspect), manage));
    context.stamp();
  }
  async function inspect(id, manage) {
    const result = await api('/api/admin/recovery/' + id);
    if (!result.success) return toast(t('loadFailed'), result.message, 'error');
    const s = result.item, phrase = 'RESTORE ' + Number(s.id);
    const form = el(`<form class="k-stack" novalidate>
      <dl class="k-facts">
        <div><dt>${safe(t('account'))}</dt><dd>${safe(t('userId', {id: s.userId}))}</dd></div>
        <div><dt>${safe(t('created'))}</dt><dd>${safe(formatDate(s.createdAt))}</dd></div>
        <div><dt>${safe(t('resumes'))}</dt><dd>${safe(s.resumeTitles.join(', ') || t('none'))}</dd></div>
        <div><dt>${safe(t('letters'))}</dt><dd>${safe(number(s.letterCount))}</dd></div></dl>
      ${manage ? `<p class="k-callout is-warning is-page">${safe(t('restoreWarning'))}</p>
        ${field('k-x-phrase', t('typePhrase', {phrase}), `<input class="form-control" id="k-x-phrase" name="confirmation" autocomplete="off" required pattern="${safe(phrase)}">`)}
        ${field('k-x-pass', t('adminPassword'), `<input class="form-control" id="k-x-pass" name="password" type="password" maxlength="128" required autocomplete="current-password">`)}
        <p class="k-error" role="alert"></p>
        <div class="k-actions k-sticky-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-danger" type="submit">${safe(t('restore'))}</button></div>`
        : `<div class="k-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('close'))}</button></div>`}</form>`);
    const view = sheet(t('pointTitle', {id: s.id}), form);
    form.querySelector('[data-cancel]').onclick = view.requestClose;
    form.onsubmit = async event => {
      event.preventDefault();
      if (!form.reportValidity()) { if (form.confirmation && form.confirmation.value !== phrase) form.querySelector('.k-error').textContent = t('phraseMismatch', {phrase}); return; }
      if (await save(form, `/api/admin/recovery/${Number(s.id)}/restore`, 'POST', {confirmation: form.confirmation.value, password: form.password.value}, t('restored'))) { view.close(); if (context.active() === 'recovery') recovery(); }
    };
  }

  return {views: {system, uploads, email, operations, security, recovery}};
};
