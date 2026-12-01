/* Admin v3 phase A3: activity log. Filters live in the address bar so a filtered view can be shared. */
window.ReGenAdminActivity = context => {
  const {root, api, safe, formatDate, toast, show, sheet} = context;
  const t = (key, values = {}) => Object.entries(values).reduce(
    (text, [name, value]) => text.replaceAll('{' + name + '}', String(value)),
    ReGenText.get('activity.' + key, key));
  const number = value => new Intl.NumberFormat(ReGenText.locale).format(value);
  const badge = (label, tone) => `<span class="badge k-badge is-${tone}">${safe(label)}</span>`;
  const resultBadge = result => badge(t('result_' + result), result === 'success' ? 'success' : result === 'denied' ? 'warning' : 'danger');
  const FIELDS = ['view', 'from', 'to', 'actor', 'actorId', 'module', 'result', 'targetType', 'targetId', 'request', 'q'];
  const malaysiaDate = (offsetDays = 0) => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kuala_Lumpur'}).format(new Date(Date.now() - offsetDays * 86400000));

  const readFilters = () => {
    const params = new URLSearchParams(location.search);
    return Object.fromEntries(FIELDS.map(key => [key, params.get(key) || '']).filter(([, value]) => value !== ''));
  };
  const writeFilters = filters => {
    const params = new URLSearchParams(Object.entries(filters).filter(([key, value]) => value && !(key === 'view' && value === 'activity')));
    history.replaceState(null, '', '/admin/audit' + (params.toString() ? '?' + params : ''));
  };
  const query = (filters, extra = {}) => new URLSearchParams(Object.entries({...filters, ...extra}).filter(([, value]) => value !== '' && value != null)).toString();

  let state = {filters: {}, items: [], next: null, total: 0, capped: false, modules: [], administrators: []};

  async function audit() {
    state.filters = readFilters();
    const data = await api('/api/admin/audit/entries?' + query(state.filters));
    if (context.active() !== 'audit') return;
    if (!data.success) return context.fail(data.message);
    state = {...state, items: data.items, next: data.nextBefore, total: data.total, capped: data.totalCapped, modules: data.modules, administrators: data.administrators || state.administrators};
    render();
    context.stamp();
  }

  function render() {
    const f = state.filters;
    const requests = f.view === 'requests';
    const option = (value, label, current) => `<option value="${safe(value)}"${String(current || '') === String(value) ? ' selected' : ''}>${safe(label)}</option>`;
    const active = FIELDS.filter(key => key !== 'view' && f[key]).length;
    root.innerHTML = `
      <div class="k-segmented" role="group" aria-label="${safe(t('viewLabel'))}">
        <button type="button" data-view="activity" aria-pressed="${!requests}">${safe(t('viewActivity'))}</button>
        <button type="button" data-view="requests" aria-pressed="${requests}">${safe(t('viewRequests'))}</button>
      </div>
      <form class="card custom-card k-filter" id="k-activity-filter" novalidate>
        <div class="card-body">
          <div class="k-filter-grid">
            <div class="k-filter-search"><label class="form-label" for="k-act-q">${safe(t('search'))}</label>
              <input class="form-control" id="k-act-q" name="q" type="search" maxlength="80" value="${safe(f.q || '')}" placeholder="${safe(t('searchExample'))}" autocomplete="off"></div>
            <div><label class="form-label" for="k-act-from">${safe(t('from'))}</label><input class="form-control" id="k-act-from" name="from" type="date" value="${safe(f.from || '')}" max="${malaysiaDate()}"></div>
            <div><label class="form-label" for="k-act-to">${safe(t('to'))}</label><input class="form-control" id="k-act-to" name="to" type="date" value="${safe(f.to || '')}" max="${malaysiaDate()}"></div>
            <div><label class="form-label" for="k-act-actor">${safe(t('who'))}</label><select class="form-select" id="k-act-actor" name="actor">
              ${option('', t('everyone'), f.actor)}${option('admin', t('administrators'), f.actor)}${option('user', t('users'), f.actor)}${option('guest', t('visitors'), f.actor)}${option('system', t('system'), f.actor)}</select></div>
            <div data-admin-field${f.actor === 'admin' ? '' : ' hidden'}><label class="form-label" for="k-act-admin">${safe(t('administrator'))}</label><select class="form-select" id="k-act-admin" name="actorId">
              ${option('', t('anyAdministrator'), f.actorId)}${state.administrators.map(admin => option(admin.id, admin.name, f.actorId)).join('')}</select></div>
            ${requests ? '' : `<div><label class="form-label" for="k-act-module">${safe(t('area'))}</label><select class="form-select" id="k-act-module" name="module">
              ${option('', t('allAreas'), f.module)}${state.modules.map(module => option(module.key, module.label, f.module)).join('')}</select></div>`}
            <div><label class="form-label" for="k-act-result">${safe(t('outcome'))}</label><select class="form-select" id="k-act-result" name="result">
              ${option('', t('anyOutcome'), f.result)}${['success', 'denied', 'failed'].map(result => option(result, t('result_' + result), f.result)).join('')}</select></div>
          </div>
          <div class="k-filter-actions">
            <div class="k-chips" role="group" aria-label="${safe(t('quickRanges'))}">
              <button type="button" class="k-chip" data-range="0">${safe(t('today'))}</button>
              <button type="button" class="k-chip" data-range="6">${safe(t('last7'))}</button>
              <button type="button" class="k-chip" data-range="29">${safe(t('last30'))}</button>
            </div>
            <div class="k-actions">${active ? `<button type="button" class="btn btn-secondary" data-clear>${safe(t('clear'))}</button>` : ''}<button class="btn btn-primary" type="submit">${safe(t('apply'))}</button></div>
          </div>
          ${hiddenFilterNote(f)}
        </div>
      </form>
      <section class="card custom-card" aria-labelledby="k-act-count">
        <div class="card-header k-card-head">
          <p class="k-card-lead" id="k-act-count" aria-live="polite"><strong>${safe(state.capped ? t('countMany', {count: number(state.total)}) : t('count', {count: number(state.total)}))}</strong></p>
          <div class="k-actions">
            ${requests ? '' : `<button type="button" class="btn btn-secondary" data-integrity>${safe(t('checkIntegrity'))}</button>`}
            ${context.can('audit.export') ? `<button type="button" class="btn btn-secondary" data-export>${safe(t('export'))}</button>` : ''}
          </div>
        </div>
        <div id="k-act-integrity"></div>
        ${state.items.length ? table(requests) : `<div class="card-body k-empty"><p><strong>${safe(t('emptyTitle'))}</strong></p><p class="k-muted">${safe(active ? t('emptyFiltered') : t('emptyAll'))}</p></div>`}
        ${state.next ? `<div class="card-body k-more"><button type="button" class="btn btn-secondary" data-more>${safe(t('loadMore'))}</button></div>` : ''}
      </section>
      <section class="card custom-card" aria-labelledby="k-retention-title"><div class="card-body k-row">
        <div><h2 class="k-subtitle" id="k-retention-title">${safe(t('retentionTitle'))}</h2><p class="k-muted" id="k-retention-text">${safe(t('loading'))}</p></div>
        ${context.can('system.manage') ? `<button type="button" class="btn btn-secondary" data-retention>${safe(t('changeRetention'))}</button>` : ''}
      </div></section>`;
    bind();
    loadRetention();
  }

  // Filters that come from links (a user, a request, a target) are not form fields; show and allow removing them.
  function hiddenFilterNote(f) {
    const notes = [];
    if (f.actorId && f.actor !== 'admin') notes.push(t('filterActor', {type: t('actor_' + (f.actor || 'user')), id: f.actorId}));
    if (f.request) notes.push(t('filterRequest', {id: f.request}));
    if (f.targetType || f.targetId) notes.push(t('filterTarget', {target: [f.targetType, f.targetId].filter(Boolean).join(' #')}));
    return notes.length ? `<p class="k-filter-note">${safe(notes.join(' · '))} <button type="button" class="btn btn-link k-inline-link" data-drop-links>${safe(t('removeLinkFilters'))}</button></p>` : '';
  }

  function table(requests) {
    const rows = state.items.map(item => requests
      ? `<tr><td class="k-nowrap">${safe(formatDate(item.createdAt))}</td>
          <td><button type="button" class="k-row-link" data-entry="${item.id}"><code>${safe((item.request?.method || '') + ' ' + (item.target?.id || ''))}</code></button></td>
          <td>${safe(item.actor.label)}</td><td>${resultBadge(item.result)} <span class="k-muted k-num">${safe(item.request?.status ?? '')}</span></td>
          <td class="k-num">${item.request?.durationMs != null ? safe(item.request.durationMs) + ' ms' : '—'}</td></tr>`
      : `<tr><td class="k-nowrap">${safe(formatDate(item.createdAt))}</td>
          <td><button type="button" class="k-row-link" data-entry="${item.id}">${safe(item.sentence)}</button></td>
          <td>${safe(moduleLabel(item.module))}</td><td>${resultBadge(item.result)}</td></tr>`).join('');
    const head = requests
      ? [t('time'), t('request'), t('who'), t('outcome'), t('duration')]
      : [t('time'), t('activity'), t('area'), t('outcome')];
    return `<div class="table-responsive"><table class="table k-table k-activity-table"><thead><tr>${head.map(label => `<th scope="col">${safe(label)}</th>`).join('')}</tr></thead><tbody>${rows}</tbody></table></div>`;
  }
  const moduleLabel = key => state.modules.find(module => module.key === key)?.label || key;

  function labelCells() {
    root.querySelectorAll('.k-table').forEach(table => {
      const headers = [...table.tHead.rows[0].cells].map(cell => cell.textContent.trim());
      for (const row of table.tBodies[0].rows) [...row.cells].forEach((cell, index) => { cell.dataset.label = headers[index] || ''; });
    });
  }

  function bind() {
    labelCells();
    const form = root.querySelector('#k-activity-filter');
    const apply = changes => { writeFilters({...state.filters, ...changes}); audit(); };
    root.querySelectorAll('[data-view]').forEach(button => button.onclick = () => apply({view: button.dataset.view, module: ''}));
    form.actor.onchange = () => { root.querySelector('[data-admin-field]').hidden = form.actor.value !== 'admin'; if (form.actor.value !== 'admin') form.actorId.value = ''; };
    form.onsubmit = event => {
      event.preventDefault();
      if (form.from.value && form.to.value && form.from.value > form.to.value) [form.from.value, form.to.value] = [form.to.value, form.from.value];
      const values = Object.fromEntries(new FormData(form));
      // Link-only filters (user, request, target) stay until removed explicitly.
      const keep = state.filters.actor !== 'admin' && !values.actor ? {actorId: state.filters.actorId, actor: state.filters.actor} : {};
      apply({...values, ...keep, actorId: values.actorId || keep.actorId || ''});
    };
    root.querySelectorAll('[data-range]').forEach(button => button.onclick = () => apply({from: malaysiaDate(Number(button.dataset.range)), to: malaysiaDate()}));
    root.querySelector('[data-clear]')?.addEventListener('click', () => { writeFilters({view: state.filters.view}); audit(); });
    root.querySelector('[data-drop-links]')?.addEventListener('click', () => apply({request: '', targetType: '', targetId: '', ...(state.filters.actor !== 'admin' ? {actorId: '', actor: ''} : {})}));
    root.querySelectorAll('[data-entry]').forEach(button => button.onclick = () => openEntry(Number(button.dataset.entry)));
    root.querySelector('[data-more]')?.addEventListener('click', loadMore);
    root.querySelector('[data-export]')?.addEventListener('click', exportCsv);
    root.querySelector('[data-integrity]')?.addEventListener('click', checkIntegrity);
    root.querySelector('[data-retention]')?.addEventListener('click', editRetention);
  }

  async function loadMore(event) {
    const button = event.currentTarget;
    button.disabled = true; button.textContent = t('loading');
    const data = await api('/api/admin/audit/entries?' + query(state.filters, {before: state.next}));
    if (!data.success) { button.disabled = false; button.textContent = t('loadMore'); return toast(t('failed'), data.message, 'error'); }
    const focusIndex = state.items.length;
    state.items = [...state.items, ...data.items]; state.next = data.nextBefore;
    render();
    // Keep the reader's place: move focus to the first newly loaded entry.
    root.querySelectorAll('[data-entry]')[focusIndex]?.focus();
  }

  async function openEntry(id) {
    const data = await api('/api/admin/audit/entries/' + id);
    if (!data.success) return toast(t('failed'), data.message, 'error');
    const e = data.entry;
    const facts = [
      [t('when'), `${formatDate(e.createdAt)} (${t('malaysiaTime')})`, `${e.createdAtUtc} UTC`],
      [t('who'), e.actor.label, e.actor.type + (e.actor.id ? ' #' + e.actor.id : '')],
      e.target ? [t('target'), e.target.label || '', e.target.type + (e.target.id ? ' #' + e.target.id : '')] : null,
      [t('area'), moduleLabel(e.module), e.event],
      e.device.browser || e.device.system ? [t('device'), [e.device.browser, e.device.system].filter(Boolean).join(' · '), [e.device.device, e.device.language].filter(Boolean).join(' · ')] : null,
      [t('network'), e.networkRef, t('networkHelp')],
    ].filter(Boolean);
    const integrity = {verified: [t('integrityVerified'), 'success'], changed: [t('integrityChanged'), 'danger'], unchained: [t('integrityUnchained'), 'neutral']}[e.integrity];
    const body = document.createElement('div');
    body.className = 'k-stack';
    body.innerHTML = `
      <p class="k-entry-sentence">${safe(e.sentence)}</p>
      <p>${resultBadge(e.result)} ${badge(integrity[0], integrity[1])}</p>
      <dl class="k-facts">${facts.map(([label, value, note]) => `<div><dt>${safe(label)}</dt><dd>${safe(value)}${note ? `<small>${safe(note)}</small>` : ''}</dd></div>`).join('')}</dl>
      ${e.changes.length ? `<section><h3 class="k-subtitle">${safe(t('changes'))}</h3><div class="table-responsive"><table class="table k-table k-diff"><thead><tr><th scope="col">${safe(t('field'))}</th><th scope="col">${safe(t('before'))}</th><th scope="col">${safe(t('after'))}</th></tr></thead>
        <tbody>${e.changes.map(change => `<tr><td>${safe(change.field)}</td><td><del>${safe(change.before)}</del></td><td><ins>${safe(change.after)}</ins></td></tr>`).join('')}</tbody></table></div></section>` : ''}
      ${e.details.length ? `<section><h3 class="k-subtitle">${safe(t('details'))}</h3><dl class="k-facts is-compact">${e.details.map(item => `<div><dt>${safe(item.label)}</dt><dd>${safe(item.value)}</dd></div>`).join('')}</dl></section>` : ''}
      ${e.requestId ? `<section><h3 class="k-subtitle">${safe(t('requestSection'))}</h3><p class="k-muted">${safe(t('requestHelp', {id: e.requestId, count: e.relatedCount}))}</p>
        ${e.relatedCount ? `<button type="button" class="btn btn-secondary" data-related>${safe(t('showRelated'))}</button>` : ''}</section>` : ''}`;
    const view = sheet(t('entryTitle', {id: e.id}), body, {wide: true, guard: false});
    body.querySelector('[data-related]')?.addEventListener('click', () => {
      view.close();
      writeFilters({view: e.event.match(/\.(action_|request$)/) ? 'activity' : 'requests', request: e.requestId});
      audit();
    });
  }

  async function exportCsv(event) {
    const button = event.currentTarget;
    const url = '/api/admin/audit/export?' + query(state.filters);
    button.disabled = true;
    try {
      let response = await fetch(url, {credentials: 'same-origin'});
      if (response.status === 428 && (await response.clone().json().catch(() => ({}))).code === 'ADMIN_STEP_UP_REQUIRED') {
        if (!(await context.stepUp())) return;
        response = await fetch(url, {credentials: 'same-origin'});
      }
      if (!response.ok) { const data = await response.json().catch(() => ({})); return toast(t('failed'), data.message || '', 'error'); }
      const link = document.createElement('a');
      link.href = URL.createObjectURL(await response.blob());
      link.download = (response.headers.get('Content-Disposition') || '').match(/filename="([^"]+)"/)?.[1] || 'kerjayaku-activity.csv';
      link.click(); setTimeout(() => URL.revokeObjectURL(link.href), 1000);
      toast(t('exported'), state.total > 10000 || state.capped ? t('exportLimit') : '');
    } finally { button.disabled = false; }
  }

  async function checkIntegrity(event) {
    const button = event.currentTarget;
    const box = root.querySelector('#k-act-integrity');
    button.disabled = true; button.textContent = t('checking');
    const data = await api('/api/admin/audit/integrity');
    button.disabled = false; button.textContent = t('checkIntegrity');
    if (!data.success) return toast(t('failed'), data.message, 'error');
    const r = data.result;
    box.innerHTML = r.brokenAt === null
      ? `<div class="k-callout is-success" role="status">${safe(r.checked ? t('integrityOk', {count: number(r.checked)}) : t('integrityEmpty'))}</div>`
      : `<div class="k-callout is-danger" role="alert">${safe(t('integrityBroken_' + r.reason, {id: r.brokenAt}))} <button type="button" class="btn btn-link k-inline-link" data-broken="${r.brokenAt}">${safe(t('openEntry'))}</button></div>`;
    box.querySelector('[data-broken]')?.addEventListener('click', () => openEntry(r.brokenAt));
  }

  async function loadRetention() {
    const data = await api('/api/admin/audit/retention');
    const text = root.querySelector('#k-retention-text');
    if (!text) return;
    text.textContent = data.success ? t('retentionText', {activity: data.activityDays, requests: data.requestTrailDays}) : t('retentionUnavailable');
    state.retention = data.success ? data : null;
  }

  function editRetention() {
    const current = state.retention || {activityDays: 180, requestTrailDays: 90};
    const form = document.createElement('form');
    form.className = 'k-stack'; form.noValidate = true;
    form.innerHTML = `<p class="k-muted">${safe(t('retentionHelp'))}</p>
      <div class="k-grid-2"><div><label class="form-label" for="k-ret-activity">${safe(t('retentionActivity'))}</label><input class="form-control" id="k-ret-activity" name="activityDays" type="number" inputmode="numeric" min="90" max="3650" required value="${current.activityDays}"><p class="k-muted">${safe(t('retentionActivityHelp'))}</p></div>
      <div><label class="form-label" for="k-ret-requests">${safe(t('retentionRequests'))}</label><input class="form-control" id="k-ret-requests" name="requestTrailDays" type="number" inputmode="numeric" min="7" max="365" required value="${current.requestTrailDays}"><p class="k-muted">${safe(t('retentionRequestsHelp'))}</p></div></div>
      <p class="k-error" role="alert"></p>
      <div class="k-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(t('save'))}</button></div>`;
    const view = sheet(t('retentionTitle'), form);
    form.querySelector('[data-cancel]').onclick = view.requestClose;
    form.onsubmit = async event => {
      event.preventDefault();
      if (!form.checkValidity()) return form.reportValidity();
      const button = form.querySelector('[type=submit]');
      button.disabled = true;
      const result = await api('/api/admin/audit/retention', {method: 'PUT', body: JSON.stringify({activityDays: Number(form.activityDays.value), requestTrailDays: Number(form.requestTrailDays.value)})});
      button.disabled = false;
      if (!result.success) { form.querySelector('.k-error').textContent = result.message || t('failed'); return; }
      view.close(); toast(t('retentionSaved')); loadRetention();
    };
  }

  return {views: {audit}};
};
