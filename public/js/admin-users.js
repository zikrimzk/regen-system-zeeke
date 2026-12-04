/* Admin v3 phase A4: user directory (/admin/users) and user profile (/admin/users/{id}). */
window.ReGenAdminUsers = context => {
  const {root, api, safe, formatDate, toast, show, sheet, openConfirmation} = context;
  const t = (key, values = {}) => Object.entries(values).reduce(
    (text, [name, value]) => text.replaceAll('{' + name + '}', String(value)),
    ReGenText.get('users.' + key, key));
  const number = value => new Intl.NumberFormat(ReGenText.locale).format(Number(value || 0));
  const money = (minor, currency) => new Intl.NumberFormat(ReGenText.locale, {style: 'currency', currency: currency || 'MYR'}).format(Number(minor || 0) / 100);
  const badge = (label, tone) => `<span class="badge k-badge is-${tone}">${safe(label)}</span>`;
  const statusBadge = status => badge(t('status_' + status), status === 'active' ? 'success' : status === 'suspended' ? 'warning' : 'danger');
  const FIELDS = ['q', 'status', 'verification', 'tag', 'package', 'joinedFrom', 'joinedTo', 'activity', 'google', 'sort', 'page', 'segment'];
  const profileId = () => Number(location.pathname.match(/^\/admin\/users\/([1-9][0-9]*)$/)?.[1] || 0);
  const readFilters = () => Object.fromEntries(FIELDS.map(key => [key, new URLSearchParams(location.search).get(key) || '']).filter(([, v]) => v));
  const writeFilters = filters => {
    const params = new URLSearchParams(Object.entries(filters).filter(([key, value]) => value && !(key === 'sort' && value === 'newest') && !(key === 'page' && value === '1')));
    history.replaceState(null, '', '/admin/users' + (params.toString() ? '?' + params : ''));
  };
  const query = (filters, extra = {}) => new URLSearchParams(Object.entries({...filters, ...extra}).filter(([, v]) => v !== '' && v != null)).toString();
  const labelTables = () => root.querySelectorAll('.k-table').forEach(table => {
    const headers = [...table.tHead.rows[0].cells].map(cell => cell.textContent.trim());
    for (const row of table.tBodies[0].rows) [...row.cells].forEach((cell, index) => { cell.dataset.label = headers[index] || ''; });
  });
  const relative = value => {
    if (!value) return t('never');
    const days = Math.floor((Date.now() - new Date(value.replace(' ', 'T') + 'Z')) / 86400000);
    return days <= 0 ? t('today') : days === 1 ? t('yesterday') : days < 60 ? t('daysAgo', {count: days}) : formatDate(value);
  };
  const openProfile = id => { history.pushState(null, '', '/admin/users/' + id); show('users'); };

  async function downloadCsv(url, button) {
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
      link.download = (response.headers.get('Content-Disposition') || '').match(/filename="([^"]+)"/)?.[1] || 'kerjayaku-users.csv';
      link.click(); setTimeout(() => URL.revokeObjectURL(link.href), 1000);
      toast(t('exported'));
    } finally { button.disabled = false; }
  }

  /* ---------- List ---------- */
  let meta = null;
  async function users() {
    if (profileId()) return profile(profileId());
    const filters = readFilters();
    const [list, info] = await Promise.all([api('/api/admin/users/directory?' + query(filters)), meta ? Promise.resolve({success: true, ...meta}) : api('/api/admin/users/directory/meta')]);
    if (context.active() !== 'users' || profileId()) return;
    if (!list.success) return context.fail(list.message);
    if (info.success) meta = {tags: info.tags, packages: info.packages, segments: info.segments};
    renderList(filters, list);
    context.stamp();
  }

  function renderList(f, list) {
    const option = (value, label, current) => `<option value="${safe(value)}"${String(current || '') === String(value) ? ' selected' : ''}>${safe(label)}</option>`;
    const segment = meta?.segments.find(s => String(s.id) === String(f.segment));
    const active = FIELDS.filter(key => !['sort', 'page', 'segment'].includes(key) && f[key]).length;
    const secondary = ['verification', 'tag', 'joinedFrom', 'joinedTo', 'google'].filter(key => f[key]).length;
    const pages = Math.max(1, Math.ceil(list.total / list.pageSize));
    const canManage = context.can('users.manage');
    root.innerHTML = `
      <div class="k-toolbar">
        <div class="k-toolbar-start"><label class="form-label visually-hidden" for="k-u-segment">${safe(t('segment'))}</label>
          <select class="form-select k-segment-select" id="k-u-segment">${option('', t('allUsers'), f.segment)}${(meta?.segments || []).map(s => option(s.id, s.name + ' (' + number(s.count) + ')', f.segment)).join('')}</select></div>
        <div class="k-actions">
          ${canManage ? `<button type="button" class="btn btn-secondary" data-save-segment>${safe(segment ? t('updateSegment') : t('saveSegment'))}</button>` : ''}
          ${context.can('users.export') ? `<button type="button" class="btn btn-secondary" data-export>${safe(t('export'))}</button>` : ''}
          ${canManage ? `<button type="button" class="btn btn-primary" data-create>${safe(t('addUser'))}</button>` : ''}
        </div>
      </div>
      <form class="card custom-card k-filter" id="k-user-filter" novalidate><div class="card-body">
        <div class="k-filter-grid is-compact">
          <div class="k-filter-search"><label class="form-label" for="k-u-q">${safe(t('search'))}</label><input class="form-control" id="k-u-q" name="q" type="search" maxlength="120" value="${safe(f.q || '')}" placeholder="${safe(t('searchExample'))}" autocomplete="off"></div>
          <div><label class="form-label" for="k-u-status">${safe(t('status'))}</label><select class="form-select" id="k-u-status" name="status">${option('', t('anyStatus'), f.status)}${['active', 'suspended', 'disabled'].map(s => option(s, t('status_' + s), f.status)).join('')}</select></div>
          <div><label class="form-label" for="k-u-package">${safe(t('package'))}</label><select class="form-select" id="k-u-package" name="package">${option('', t('anyPackage'), f.package)}${option('any', t('hasPackage'), f.package)}${option('none', t('noPackage'), f.package)}${(meta?.packages || []).map(p => option(p.id, p.name, f.package)).join('')}</select></div>
          <div><label class="form-label" for="k-u-activity">${safe(t('lastActive'))}</label><select class="form-select" id="k-u-activity" name="activity">${option('', t('anyTime'), f.activity)}${['active7', 'active30', 'inactive30', 'never'].map(a => option(a, t('activity_' + a), f.activity)).join('')}</select></div>
        </div>
        <details class="k-more-filters"${secondary ? ' open' : ''}><summary>${safe(secondary ? t('moreFiltersCount', {count: secondary}) : t('moreFilters'))}</summary>
          <div class="k-filter-grid">
            <div><label class="form-label" for="k-u-verification">${safe(t('email'))}</label><select class="form-select" id="k-u-verification" name="verification">${option('', t('anyEmail'), f.verification)}${option('verified', t('verified'), f.verification)}${option('unverified', t('unverified'), f.verification)}</select></div>
            <div><label class="form-label" for="k-u-tag">${safe(t('tag'))}</label><select class="form-select" id="k-u-tag" name="tag">${option('', t('anyTag'), f.tag)}${(meta?.tags || []).map(tag => option(tag.tag, tag.tag + ' (' + number(tag.count) + ')', f.tag)).join('')}</select></div>
            <div><label class="form-label" for="k-u-from">${safe(t('joinedFrom'))}</label><input class="form-control" id="k-u-from" name="joinedFrom" type="date" value="${safe(f.joinedFrom || '')}"></div>
            <div><label class="form-label" for="k-u-to">${safe(t('joinedTo'))}</label><input class="form-control" id="k-u-to" name="joinedTo" type="date" value="${safe(f.joinedTo || '')}"></div>
          </div>
          <label class="form-check k-check mt-3"><input class="form-check-input" type="checkbox" name="google" value="linked"${f.google ? ' checked' : ''}> <span>${safe(t('googleOnly'))}</span></label>
        </details>
        <input type="hidden" name="sort" value="${safe(f.sort || 'newest')}">
        <div class="k-filter-actions"><span></span>
          <div class="k-actions">${active ? `<button type="button" class="btn btn-secondary" data-clear>${safe(t('clear'))}</button>` : ''}<button class="btn btn-primary" type="submit">${safe(t('apply'))}</button></div></div>
      </div></form>
      <section class="card custom-card" aria-labelledby="k-u-count">
        <div class="card-header k-card-head"><p class="k-card-lead" id="k-u-count" aria-live="polite" tabindex="-1"><strong>${safe(t('count', {count: number(list.total)}))}</strong>${segment ? ' · ' + safe(t('inSegment', {name: segment.name})) : ''}</p>
          <div class="k-inline-field"><label class="form-label" for="k-u-sort">${safe(t('sort'))}</label><select class="form-select" id="k-u-sort">${['newest', 'oldest', 'active', 'name'].map(s => option(s, t('sort_' + s), f.sort || 'newest')).join('')}</select></div></div>
        ${list.items.length ? `<div class="table-responsive"><table class="table k-table"><thead><tr><th scope="col">${safe(t('user'))}</th><th scope="col">${safe(t('status'))}</th><th scope="col">${safe(t('package'))}</th><th scope="col">${safe(t('tags'))}</th><th scope="col">${safe(t('joined'))}</th><th scope="col">${safe(t('lastActive'))}</th></tr></thead><tbody>
          ${list.items.map(u => `<tr><td><a class="k-row-link" href="/admin/users/${u.id}" data-user="${u.id}"><strong>${safe(u.firstName + ' ' + u.lastName)}</strong></a><p class="k-muted">${safe(u.email)}</p></td>
            <td>${statusBadge(u.status)}${u.verified ? '' : ' ' + badge(t('unverified'), 'neutral')}</td>
            <td>${u.packages.length ? safe(u.packages.join(', ')) : '<span class="k-muted">' + safe(t('noPackage')) + '</span>'}</td>
            <td>${u.tags.map(tag => `<span class="k-tag">${safe(tag)}</span>`).join(' ') || '<span class="k-muted">—</span>'}</td>
            <td class="k-nowrap">${safe(formatDate(u.createdAt))}</td><td class="k-nowrap">${safe(relative(u.lastActiveAt))}</td></tr>`).join('')}
        </tbody></table></div>` : `<div class="card-body k-empty"><p><strong>${safe(t('emptyTitle'))}</strong></p><p class="k-muted">${safe(active ? t('emptyFiltered') : t('emptyAll'))}</p></div>`}
        ${pages > 1 ? `<nav class="card-body k-pager" aria-label="${safe(t('pages'))}"><button type="button" class="btn btn-secondary" data-page="${list.page - 1}"${list.page <= 1 ? ' disabled' : ''}>${safe(t('previous'))}</button>
          <span class="k-muted">${safe(t('pageOf', {page: list.page, pages}))}</span><button type="button" class="btn btn-secondary" data-page="${list.page + 1}"${list.page >= pages ? ' disabled' : ''}>${safe(t('next'))}</button></nav>` : ''}
      </section>`;
    labelTables();
    const form = root.querySelector('#k-user-filter');
    const apply = changes => { writeFilters({...f, page: '', ...changes}); users(); };
    form.onsubmit = event => {
      event.preventDefault();
      const values = Object.fromEntries(new FormData(form));
      apply({...Object.fromEntries(FIELDS.filter(k => !['page', 'segment'].includes(k)).map(k => [k, values[k] || ''])), segment: f.segment && sameFilters(values, segment) ? f.segment : ''});
    };
    root.querySelector('[data-clear]')?.addEventListener('click', () => { writeFilters({}); users(); });
    root.querySelector('#k-u-sort').onchange = event => apply({sort: event.target.value});
    root.querySelector('#k-u-segment').onchange = event => {
      const chosen = meta.segments.find(s => String(s.id) === event.target.value);
      writeFilters(chosen ? {...cleanFilters(chosen.filters), segment: String(chosen.id)} : {});
      users();
    };
    root.querySelectorAll('[data-page]').forEach(button => button.onclick = () => { apply({page: button.dataset.page}); root.querySelector('#k-u-count')?.focus?.(); });
    root.querySelectorAll('[data-user]').forEach(link => link.onclick = event => {
      if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      event.preventDefault(); openProfile(link.dataset.user);
    });
    root.querySelector('[data-export]')?.addEventListener('click', event => downloadCsv('/api/admin/users/export?' + query(f, {page: '', segment: ''}), event.currentTarget));
    root.querySelector('[data-save-segment]')?.addEventListener('click', () => saveSegment(f, segment));
    root.querySelector('[data-create]')?.addEventListener('click', createUser);
  }
  const cleanFilters = filters => Object.fromEntries(Object.entries(filters || {}).filter(([, v]) => v !== null && v !== '').map(([k, v]) => [k, String(v)]));
  const sameFilters = (values, segment) => segment && Object.entries(cleanFilters(segment.filters)).every(([k, v]) => k === 'sort' || String(values[k] || '') === v);

  function saveSegment(f, segment) {
    const form = document.createElement('form');
    form.className = 'k-stack'; form.noValidate = true;
    const summary = FIELDS.filter(k => !['page', 'segment', 'sort'].includes(k) && f[k]).map(k => t('field_' + k) + ': ' + f[k]).join(' · ');
    form.innerHTML = `<p class="k-muted">${safe(t('segmentHelp'))}</p>
      <p class="k-filter-note">${safe(summary || t('segmentNoFilters'))}</p>
      <div><label class="form-label" for="k-seg-name">${safe(t('segmentName'))}</label><input class="form-control" id="k-seg-name" name="name" maxlength="80" required value="${safe(segment?.name || '')}"></div>
      <div><label class="form-label" for="k-seg-desc">${safe(t('description'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-seg-desc" name="description" maxlength="300" value="${safe(segment?.description || '')}"></div>
      <p class="k-error" role="alert"></p>
      <div class="k-actions">${segment ? `<button type="button" class="btn btn-danger me-auto" data-delete>${safe(t('deleteSegment'))}</button>` : ''}<button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(segment ? t('updateSegment') : t('saveSegment'))}</button></div>`;
    const view = sheet(segment ? t('editSegment', {name: segment.name}) : t('saveSegment'), form);
    form.querySelector('[data-cancel]').onclick = view.requestClose;
    form.querySelector('[data-delete]')?.addEventListener('click', () => openConfirmation({
      title: t('deleteSegmentTitle', {name: segment.name}), message: t('deleteSegmentMessage'), submitLabel: t('deleteSegment'),
      onConfirm: async () => {
        const result = await api('/api/admin/segments/' + segment.id, {method: 'DELETE'});
        if (!result.success) throw new Error(result.message || t('failed'));
        view.close(); meta = null; writeFilters(cleanFilters({...f, segment: ''})); toast(t('segmentDeleted')); users();
      },
    }));
    form.onsubmit = async event => {
      event.preventDefault();
      const filters = Object.fromEntries(FIELDS.filter(k => !['page', 'segment'].includes(k) && f[k]).map(k => [k, f[k]]));
      const body = {name: form.name.value, description: form.description.value, filters, ...(segment ? {version: segment.version} : {})};
      const result = await api(segment ? '/api/admin/segments/' + segment.id : '/api/admin/segments', {method: segment ? 'PUT' : 'POST', body: JSON.stringify(body)});
      if (!result.success) { form.querySelector('.k-error').textContent = result.message || t('failed'); return; }
      view.close(); meta = null; writeFilters({...f, segment: String(result.id || segment.id)}); toast(t('segmentSaved')); users();
    };
  }

  function createUser() {
    const form = document.createElement('form');
    form.className = 'k-stack'; form.noValidate = true; form.autocomplete = 'off';
    form.innerHTML = `<p class="k-muted">${safe(t('createHelp'))}</p>
      <div class="k-grid-2"><div><label class="form-label" for="k-nu-first">${safe(t('firstName'))}</label><input class="form-control" id="k-nu-first" name="firstName" maxlength="100" required></div>
      <div><label class="form-label" for="k-nu-last">${safe(t('lastName'))}</label><input class="form-control" id="k-nu-last" name="lastName" maxlength="100" required></div></div>
      <div><label class="form-label" for="k-nu-email">${safe(t('email'))}</label><input class="form-control" id="k-nu-email" name="email" type="email" maxlength="200" required autocomplete="off"></div>
      <div><label class="form-label" for="k-nu-phone">${safe(t('phone'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-nu-phone" name="phone" type="tel" inputmode="tel" maxlength="30" autocomplete="off"></div>
      <div class="k-grid-2"><div><label class="form-label" for="k-nu-pass">${safe(t('tempPassword'))}</label><input class="form-control" id="k-nu-pass" name="password" type="password" minlength="10" maxlength="128" required autocomplete="new-password"></div>
      <div><label class="form-label" for="k-nu-pass2">${safe(t('confirmPassword'))}</label><input class="form-control" id="k-nu-pass2" name="confirm" type="password" minlength="10" maxlength="128" required autocomplete="new-password"></div></div>
      <p class="k-error" role="alert"></p>
      <div class="k-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(t('addUser'))}</button></div>`;
    const view = sheet(t('addUser'), form);
    form.querySelector('[data-cancel]').onclick = view.requestClose;
    form.onsubmit = async event => {
      event.preventDefault();
      const error = form.querySelector('.k-error');
      if (!form.checkValidity()) return form.reportValidity();
      if (form.password.value !== form.confirm.value) { error.textContent = t('passwordsDiffer'); form.confirm.focus(); return; }
      const button = form.querySelector('[type=submit]'); button.disabled = true;
      const result = await api('/api/admin/users', {method: 'POST', body: JSON.stringify({firstName: form.firstName.value, lastName: form.lastName.value, email: form.email.value, phone: form.phone.value, password: form.password.value})});
      button.disabled = false;
      if (!result.success) { error.textContent = result.message || t('failed'); return; }
      view.close(); toast(t('userCreated'), result.message || '', result.deliveryAccepted === false ? 'warning' : 'success', 7000);
      if (result.id) openProfile(result.id); else users();
    };
  }

  /* ---------- Profile ---------- */
  const TABS = ['overview', 'onboarding', 'packages', 'ai', 'documents', 'devices', 'support', 'activity', 'notes'];
  async function profile(id) {
    const [data, detail] = await Promise.all([api(`/api/admin/users/${id}/profile`), api(`/api/admin/users/${id}`)]);
    if (context.active() !== 'users' || profileId() !== id) return;
    if (!data.success) {
      root.innerHTML = `<div class="card custom-card"><div class="card-body k-empty"><p><strong>${safe(data.message || t('notFound'))}</strong></p><p><a class="k-link" href="/admin/users" data-back>${safe(t('backToUsers'))}</a></p></div></div>`;
      root.querySelector('[data-back]').onclick = event => { event.preventDefault(); history.pushState(null, '', '/admin/users'); show('users'); };
      return;
    }
    const u = data.user;
    const name = u.firstName + ' ' + u.lastName;
    document.getElementById('view-title').textContent = name;
    document.getElementById('admin-breadcrumb-current').textContent = name;
    document.getElementById('view-description').textContent = '';
    const tab = TABS.includes(new URLSearchParams(location.search).get('tab')) ? new URLSearchParams(location.search).get('tab') : 'overview';
    const canManage = context.can('users.manage');
    root.innerHTML = `
      <p class="k-back"><a class="k-link" href="/admin/users" data-back>${safe(t('backToUsers'))}</a></p>
      <section class="card custom-card k-profile-head"><div class="card-body">
        <div class="k-profile-id"><span class="k-avatar-lg" aria-hidden="true">${safe((u.firstName[0] || '') + (u.lastName[0] || ''))}</span>
          <div><p class="k-profile-email">${safe(u.email)}${u.phone ? ' · ' + safe(u.phone) : ''}</p>
            <p>${statusBadge(u.status)} ${u.verified ? badge(t('verified'), 'success') : badge(t('unverified'), 'warning')} ${u.google ? badge(t('google'), 'neutral') : ''}</p>
            <p class="k-muted">${safe(t('joinedOn', {date: formatDate(u.createdAt)}))} · ${safe(t('lastActiveOn', {when: relative(u.lastActiveAt)}))} · #${u.id}</p></div></div>
        <div class="k-actions is-start k-profile-actions">
          ${canManage ? `<button type="button" class="btn btn-secondary" data-edit>${safe(t('editDetails'))}</button>
            <button type="button" class="btn btn-secondary" data-reset-password>${safe(t('sendReset'))}</button>
            ${u.verified ? '' : `<button type="button" class="btn btn-secondary" data-verify>${safe(t('resendVerification'))}</button>`}
            <button type="button" class="btn btn-secondary" data-signout-all>${safe(t('signOutEverywhere'))}</button>` : ''}
          ${context.can('users.export') ? `<button type="button" class="btn btn-secondary" data-download>${safe(t('downloadData'))}</button>` : ''}
          ${canManage ? `<button type="button" class="btn btn-secondary k-danger-action" data-delete>${safe(t('deleteAccount'))}</button>` : ''}
        </div></div></section>
      <div class="k-tabs" role="tablist" aria-label="${safe(t('sections'))}">${TABS.map(key => `<button type="button" role="tab" id="k-tab-${key}" aria-controls="k-panel-${key}" aria-selected="${key === tab}" tabindex="${key === tab ? 0 : -1}">${safe(t('tab_' + key))}${key === 'notes' && data.notes.length ? ` <span class="k-count-pill">${data.notes.length}</span>` : ''}</button>`).join('')}</div>
      ${TABS.map(key => `<div class="k-tabpanel" role="tabpanel" id="k-panel-${key}" aria-labelledby="k-tab-${key}" tabindex="0"${key === tab ? '' : ' hidden'}></div>`).join('')}`;
    root.querySelector('[data-back]').onclick = event => { if (event.button || event.metaKey || event.ctrlKey) return; event.preventDefault(); history.pushState(null, '', '/admin/users'); show('users'); };
    const panels = Object.fromEntries(TABS.map(key => [key, root.querySelector('#k-panel-' + key)]));
    const loaded = new Set();
    const loaders = {
      overview: () => overviewPanel(panels.overview, data, id),
      onboarding: () => onboardingPanel(panels.onboarding, u),
      packages: () => packagesPanel(panels.packages, u),
      ai: () => aiPanel(panels.ai, detail, u),
      documents: () => documentsPanel(panels.documents, detail, u),
      devices: () => devicesPanel(panels.devices, u),
      support: () => supportPanel(panels.support, data),
      activity: () => activityPanel(panels.activity, u),
      notes: () => notesPanel(panels.notes, data.notes, u),
    };
    const select = (key, focus = false) => {
      for (const k of TABS) {
        const button = root.querySelector('#k-tab-' + k);
        button.setAttribute('aria-selected', String(k === key)); button.tabIndex = k === key ? 0 : -1;
        panels[k].hidden = k !== key;
      }
      const url = new URL(location.href); if (key === 'overview') url.searchParams.delete('tab'); else url.searchParams.set('tab', key);
      history.replaceState(null, '', url.pathname + url.search);
      if (!loaded.has(key)) { loaded.add(key); loaders[key](); }
      if (focus) root.querySelector('#k-tab-' + key).focus();
    };
    const tabs = root.querySelector('.k-tabs');
    tabs.onclick = event => { const button = event.target.closest('[role=tab]'); if (button) select(button.id.slice(6)); };
    tabs.onkeydown = event => {
      if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
      event.preventDefault();
      const index = TABS.indexOf(document.activeElement.id.slice(6));
      const next = event.key === 'Home' ? 0 : event.key === 'End' ? TABS.length - 1 : (index + (event.key === 'ArrowRight' ? 1 : TABS.length - 1)) % TABS.length;
      select(TABS[next], true);
    };
    select(tab);
    bindHeader(u, detail.user);
    context.stamp();
  }

  function bindHeader(u, raw) {
    const reload = () => profile(u.id);
    root.querySelector('[data-edit]')?.addEventListener('click', () => {
      const form = document.createElement('form');
      form.className = 'k-stack'; form.noValidate = true;
      form.innerHTML = `<div class="k-grid-2"><div><label class="form-label" for="k-eu-first">${safe(t('firstName'))}</label><input class="form-control" id="k-eu-first" name="firstName" maxlength="100" required value="${safe(raw.first_name)}"></div>
        <div><label class="form-label" for="k-eu-last">${safe(t('lastName'))}</label><input class="form-control" id="k-eu-last" name="lastName" maxlength="100" required value="${safe(raw.last_name)}"></div></div>
        <div><label class="form-label" for="k-eu-phone">${safe(t('phone'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-eu-phone" name="phone" type="tel" maxlength="30" value="${safe(raw.phone || '')}"></div>
        <fieldset><legend class="form-label">${safe(t('access'))}</legend>${['active', 'suspended', 'disabled'].map(s => `<label class="form-check k-check"><input class="form-check-input" type="radio" name="status" value="${s}"${raw.account_status === s ? ' checked' : ''}> <span><strong>${safe(t('status_' + s))}</strong><span class="k-muted d-block">${safe(t('statusHelp_' + s))}</span></span></label>`).join('')}</fieldset>
        <p class="k-error" role="alert"></p>
        <div class="k-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(t('saveChanges'))}</button></div>`;
      const view = sheet(t('editDetails'), form);
      form.querySelector('[data-cancel]').onclick = view.requestClose;
      form.onsubmit = async event => {
        event.preventDefault();
        if (!form.checkValidity()) return form.reportValidity();
        const result = await api('/api/admin/users/' + u.id, {method: 'PATCH', body: JSON.stringify({firstName: form.firstName.value, lastName: form.lastName.value, phone: form.phone.value, status: form.status.value, aiTokenLimit: raw.ai_token_limit, version: raw.version})});
        if (!result.success) { form.querySelector('.k-error').textContent = result.message || t('failed'); return; }
        view.close(); toast(t('saved'), form.status.value !== 'active' ? t('signedOutBecauseStatus') : ''); reload();
      };
    });
    const emailAction = (selector, path, title) => root.querySelector(selector)?.addEventListener('click', () => openConfirmation({
      title, message: t('emailTo', {email: u.email}), submitLabel: t('send'), type: 'standard',
      onConfirm: async () => { const result = await api(`/api/admin/users/${u.id}/${path}`, {method: 'POST', body: '{}'}); if (!result.success) throw new Error(result.message || t('failed')); toast(t('emailSent'), result.message || ''); },
    }));
    emailAction('[data-reset-password]', 'password-reset', t('sendResetTitle'));
    emailAction('[data-verify]', 'verification', t('resendVerificationTitle'));
    root.querySelector('[data-signout-all]')?.addEventListener('click', () => openConfirmation({
      title: t('signOutTitle', {name: u.firstName}), message: t('signOutMessage'), submitLabel: t('signOutEverywhere'), type: 'standard',
      onConfirm: async () => { const result = await api(`/api/admin/users/${u.id}/revoke-sessions`, {method: 'POST', body: '{}'}); if (!result.success) throw new Error(result.message || t('failed')); toast(t('signedOut')); reload(); },
    }));
    root.querySelector('[data-download]')?.addEventListener('click', () => {
      const form = document.createElement('form');
      form.className = 'k-stack'; form.noValidate = true;
      form.innerHTML = `<p class="k-muted">${safe(t('downloadHelp'))}</p><div><label class="form-label" for="k-dl-pass">${safe(t('yourPassword'))}</label><input class="form-control" id="k-dl-pass" name="password" type="password" autocomplete="current-password" maxlength="128" required></div>
        <p class="k-error" role="alert"></p><div class="k-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(t('download'))}</button></div>`;
      const view = sheet(t('downloadData'), form, {compact: true, guard: false});
      form.querySelector('[data-cancel]').onclick = view.close;
      form.onsubmit = async event => {
        event.preventDefault();
        const result = await api(`/api/admin/users/${u.id}/export`, {method: 'POST', body: JSON.stringify({password: form.password.value})});
        if (!result.success) { form.querySelector('.k-error').textContent = result.message || t('failed'); form.password.select(); return; }
        const {exportedAt, profile: who, resumes, coverLetters} = result;
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([JSON.stringify({exportedAt, profile: who, resumes, coverLetters}, null, 2)], {type: 'application/json'}));
        link.download = `kerjayaku-user-${u.id}.json`; link.click(); setTimeout(() => URL.revokeObjectURL(link.href), 1000);
        view.close(); toast(t('downloaded'));
      };
    });
    root.querySelector('[data-delete]')?.addEventListener('click', () => {
      const phrase = 'DELETE USER ' + u.id;
      const form = document.createElement('form');
      form.className = 'k-stack'; form.noValidate = true;
      form.innerHTML = `<div class="k-callout is-danger">${safe(t('deleteWarning'))}</div>
        <div><label class="form-label" for="k-del-phrase">${safe(t('typePhrase', {phrase}))}</label><input class="form-control" id="k-del-phrase" name="confirmation" autocomplete="off" required></div>
        <div><label class="form-label" for="k-del-pass">${safe(t('yourPassword'))}</label><input class="form-control" id="k-del-pass" name="password" type="password" autocomplete="current-password" maxlength="128" required></div>
        <p class="k-error" role="alert"></p><div class="k-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-danger" type="submit">${safe(t('deletePermanently'))}</button></div>`;
      const view = sheet(t('deleteTitle', {name: u.firstName + ' ' + u.lastName}), form, {guard: false});
      form.querySelector('[data-cancel]').onclick = view.close;
      form.onsubmit = async event => {
        event.preventDefault();
        if (form.confirmation.value !== phrase) { form.querySelector('.k-error').textContent = t('phraseMismatch'); form.confirmation.focus(); return; }
        const result = await api(`/api/admin/users/${u.id}/delete`, {method: 'POST', body: JSON.stringify({confirmation: form.confirmation.value, password: form.password.value})});
        if (!result.success) { form.querySelector('.k-error').textContent = result.message || t('failed'); return; }
        view.close(); toast(t('deleted')); history.pushState(null, '', '/admin/users'); meta = null; show('users');
      };
    });
  }

  async function onboardingPanel(panel, u) {
    const o = (key, values = {}) => Object.entries(values).reduce((text, [name, value]) => text.replaceAll('{' + name + '}', String(value)), ReGenText.get('onb.' + key, key));
    panel.innerHTML = `<p class="k-muted" role="status">${safe(o('loading'))}</p>`;
    const result = await api(`/api/admin/users/${u.id}/onboarding`);
    if (!panel.isConnected) return;
    if (!result.success) { panel.innerHTML = `<p class="k-error" role="alert">${safe(result.message || o('failed'))}</p>`; return; }
    const malay = ReGenText.locale.startsWith('ms');
    const tone = {claimed: 'success', waiting: 'warning', declined: 'warning', answering: 'info'}[result.status] || 'neutral';
    panel.innerHTML = `<section class="card custom-card"><div class="card-body k-stack">
      <p>${badge(o('status_' + result.status), tone)} ${result.claimed ? badge(o('hasClaimed'), 'success') : badge(o('hasNotClaimed'), 'neutral')}</p>
      ${result.startedAt ? `<p class="k-muted">${safe(o('startedAt', {date: formatDate(result.startedAt)}))}${result.completedAt ? ' · ' + safe(o('completedAt', {date: formatDate(result.completedAt)})) : ''}</p>` : ''}
      ${result.answers.length ? `<ul class="k-list">${result.answers.map(a => `<li><div><p class="k-muted">${safe(malay ? a.titleMs : a.titleEn)}</p><strong>${safe(a.answer)}</strong>${a.detail ? `<p>${safe(a.detail)}</p>` : ''}</div></li>`).join('')}</ul>` : `<p class="k-muted">${safe(o('noAnswers'))}</p>`}
    </div></section>`;
  }

  function overviewPanel(panel, data, id) {
    const u = data.user; const c = data.counts;
    const stat = (label, value, tab) => `<div class="k-stat"><dt>${safe(label)}</dt><dd>${tab ? `<button type="button" class="k-row-link" data-go="${tab}">${safe(number(value))}</button>` : safe(number(value))}</dd></div>`;
    panel.innerHTML = `<div class="k-split">
      <section class="card custom-card"><div class="card-body k-stack">
        <dl class="k-stats">${stat(t('resumes'), c.resumes, 'documents')}${stat(t('coverLetters'), c.coverLetters, 'documents')}${stat(t('openTickets'), c.openTickets, 'support')}${stat(t('paidOrders'), c.payments, 'support')}${stat(t('signedInDevices'), c.devices, 'devices')}</dl>
        <div><h2 class="k-subtitle">${safe(t('activePackages'))}</h2>${u.packages.length ? `<ul class="k-inline-list">${u.packages.map(p => `<li>${safe(p)}</li>`).join('')}</ul>` : `<p class="k-muted">${safe(t('noPackage'))}</p>`}</div>
      </div></section>
      <section class="card custom-card" aria-labelledby="k-tags-title"><div class="card-body k-stack">
        <h2 class="k-subtitle" id="k-tags-title">${safe(t('tags'))}</h2>
        <div class="k-tag-list" data-tags>${u.tags.map(tag => `<span class="k-tag">${safe(tag)}</span>`).join(' ') || `<span class="k-muted">${safe(t('noTags'))}</span>`}</div>
        ${context.can('users.manage') ? `<form class="k-inline-form" data-tag-form novalidate><div><label class="form-label" for="k-tag-input">${safe(t('editTags'))}</label><input class="form-control" id="k-tag-input" name="tags" maxlength="400" value="${safe(u.tags.join(', '))}" list="k-tag-options" autocomplete="off"><p class="k-muted">${safe(t('tagsHelp'))}</p></div><button class="btn btn-secondary" type="submit">${safe(t('saveTags'))}</button></form>
          <datalist id="k-tag-options">${(meta?.tags || []).map(tag => `<option value="${safe(tag.tag)}">`).join('')}</datalist>` : ''}
        ${data.notes.filter(n => n.pinned).length ? `<div><h2 class="k-subtitle">${safe(t('pinnedNotes'))}</h2>${data.notes.filter(n => n.pinned).map(n => `<blockquote class="k-note is-pinned"><p>${safe(n.body)}</p><footer class="k-muted">${safe(n.author || t('formerAdmin'))} · ${safe(formatDate(n.createdAt))}</footer></blockquote>`).join('')}</div>` : ''}
      </div></section></div>`;
    panel.querySelectorAll('[data-go]').forEach(button => button.onclick = () => root.querySelector('#k-tab-' + button.dataset.go).click());
    panel.querySelector('[data-tag-form]')?.addEventListener('submit', async event => {
      event.preventDefault();
      const form = event.currentTarget;
      const tags = form.tags.value.split(',').map(tag => tag.trim()).filter(Boolean);
      const result = await api(`/api/admin/users/${id}/tags`, {method: 'PUT', body: JSON.stringify({tags})});
      if (!result.success) return toast(t('failed'), result.message, 'error');
      panel.querySelector('[data-tags]').innerHTML = result.tags.map(tag => `<span class="k-tag">${safe(tag)}</span>`).join(' ') || `<span class="k-muted">${safe(t('noTags'))}</span>`;
      form.tags.value = result.tags.join(', ');
      meta = null; toast(t('tagsSaved'));
    });
  }

  function packagesPanel(panel, u) {
    panel.innerHTML = `<section class="card custom-card" data-access><div class="card-body"><p class="k-muted">${safe(t('loading'))}</p></div></section><div class="k-legacy-panel"></div><section class="card custom-card" data-bonus><div class="card-body"><p class="k-muted">${safe(t('loading'))}</p></div></section>`;
    accessSection(panel.querySelector('[data-access]'), u);
    if (typeof context.userPackages === 'function') context.userPackages(panel.querySelector('.k-legacy-panel'), {id: u.id, email: u.email});
    bonusSection(panel.querySelector('[data-bonus]'), u);
  }

  // A5: give one feature directly, or turn a feature off for this account only.
  async function accessSection(card, u) {
    const data = await api(`/api/admin/users/${u.id}/blocks`);
    if (!card.isConnected) return;
    if (!data.success) { card.innerHTML = `<div class="card-body"><p>${safe(data.message)}</p></div>`; return; }
    const manage = context.can('users.packages');
    card.innerHTML = `<div class="card-header k-card-head"><div><h2 class="card-title">${safe(t('featureAccess'))}</h2><p class="k-muted">${safe(t('featureAccessHelp'))}</p></div>
      <div class="k-actions">${context.can('pricing.view') ? `<a class="btn btn-secondary" href="/admin/accesscheck?user=${u.id}" data-check>${safe(t('checkAccess'))}</a>` : ''}
      ${manage ? `<button type="button" class="btn btn-secondary" data-give>${safe(t('giveAccess'))}</button><button type="button" class="btn btn-secondary" data-block>${safe(t('turnOff'))}</button>` : ''}</div></div>
      <div class="card-body">${data.items.length ? `<ul class="k-list" aria-label="${safe(t('turnedOffList'))}">${data.items.map(b => `<li><div><strong>${safe(b.name)}</strong> ${badge(t('turnedOff'), 'danger')}<p class="k-muted">${safe(b.reason)} · ${safe(b.expiresAt ? t('untilDate', {date: formatDate(b.expiresAt)}) : t('untilTurnedOn'))}${b.createdBy ? ' · ' + safe(b.createdBy) : ''}</p></div>
        ${manage ? `<button type="button" class="btn btn-secondary btn-sm" data-unblock="${safe(b.key)}">${safe(t('turnOn'))}</button>` : ''}</li>`).join('')}</ul>` : `<p class="k-muted">${safe(t('noTurnedOff'))}</p>`}</div>`;
    card.querySelector('[data-check]')?.addEventListener('click', event => { if (event.button || event.metaKey || event.ctrlKey) return; event.preventDefault(); history.pushState(null, '', '/admin/accesscheck?user=' + u.id); show('accesscheck'); });
    card.querySelectorAll('[data-unblock]').forEach(button => button.onclick = () => openConfirmation({
      title: t('turnOnTitle', {name: data.items.find(b => b.key === button.dataset.unblock)?.name || ''}), message: t('turnOnMessage'), submitLabel: t('turnOn'), type: 'standard',
      onConfirm: async () => {
        const result = await api(`/api/admin/users/${u.id}/blocks/${button.dataset.unblock}`, {method: 'DELETE'});
        if (!result.success) throw new Error(result.message || t('failed'));
        toast(t('turnedOn')); accessSection(card, u);
      }}));
    const options = list => list.map(f => `<option value="${safe(f.key)}">${safe(f.name)}</option>`).join('');
    card.querySelector('[data-block]')?.addEventListener('click', () => {
      const form = document.createElement('form');
      form.className = 'k-stack'; form.noValidate = true;
      form.innerHTML = `<p class="k-muted">${safe(t('turnOffHelp'))}</p>
        <div><label class="form-label" for="k-b-feature">${safe(t('feature'))}</label><select class="form-select" id="k-b-feature" name="feature" required>${options(data.blockable.filter(f => !data.items.some(b => b.key === f.key)))}</select></div>
        <div><label class="form-label" for="k-b-days">${safe(t('forHowLong'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-b-days" name="days" type="number" inputmode="numeric" min="1" max="3650" step="1" placeholder="${safe(t('untilTurnedOn'))}"><p class="k-muted">${safe(t('daysHelp'))}</p></div>
        <div><label class="form-label" for="k-b-reason">${safe(t('reason'))}</label><input class="form-control" id="k-b-reason" name="reason" maxlength="300" required minlength="5" placeholder="${safe(t('blockReasonExample'))}"></div>
        <p class="k-error" role="alert"></p><div class="k-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-danger" type="submit">${safe(t('turnOff'))}</button></div>`;
      const view = sheet(t('turnOffTitle', {name: u.firstName || u.email}), form, {compact: true});
      form.querySelector('[data-cancel]').onclick = view.requestClose;
      form.onsubmit = async event => {
        event.preventDefault();
        const error = form.querySelector('.k-error');
        if (form.reason.value.trim().length < 5) { error.textContent = t('reasonShort'); form.reason.focus(); return; }
        const button = form.querySelector('[type=submit]'); button.disabled = true;
        const result = await api(`/api/admin/users/${u.id}/blocks`, {method: 'POST', body: JSON.stringify({feature: form.feature.value, reason: form.reason.value, days: form.days.value === '' ? null : Number(form.days.value)})});
        button.disabled = false;
        if (!result.success) { error.textContent = result.message || t('failed'); return; }
        view.close(); toast(t('turnedOffToast')); accessSection(card, u);
      };
    });
    card.querySelector('[data-give]')?.addEventListener('click', () => {
      const form = document.createElement('form');
      form.className = 'k-stack'; form.noValidate = true;
      form.innerHTML = `<p class="k-muted">${safe(t('giveHelp'))}</p>
        <div><label class="form-label" for="k-g-feature">${safe(t('feature'))}</label><select class="form-select" id="k-g-feature" name="feature" required>${options([{key: 'templates', name: t('templateDesigns')}, ...data.blockable.filter(f => f.key !== 'templates')])}</select></div>
        <div class="k-tiers" data-tiers hidden>${['basic', 'premium'].map(tier => `<label class="form-check k-check"><input class="form-check-input" type="checkbox" name="tier" value="${tier}" checked> <span>${safe(t('tier_' + tier))}</span></label>`).join('')}</div>
        <div class="k-grid-2"><div><label class="form-label" for="k-g-uses">${safe(t('uses'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-g-uses" name="uses" type="number" inputmode="numeric" min="1" max="10000" step="1" placeholder="${safe(t('unlimited'))}"></div>
        <div><label class="form-label" for="k-g-reset">${safe(t('resets'))}</label><select class="form-select" id="k-g-reset" name="reset" disabled>${['', 'day', 'week', 'month'].map(r => `<option value="${r}">${safe(t('reset_' + (r || 'never')))}</option>`).join('')}</select></div></div>
        <div><label class="form-label" for="k-g-days">${safe(t('forHowLong'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-g-days" name="days" type="number" inputmode="numeric" min="1" max="3650" step="1" placeholder="${safe(t('noExpiry'))}"><p class="k-muted">${safe(t('daysHelp'))}</p></div>
        <div><label class="form-label" for="k-g-reason">${safe(t('reason'))}</label><input class="form-control" id="k-g-reason" name="reason" maxlength="300" required minlength="5" placeholder="${safe(t('giveReasonExample'))}"></div>
        <p class="k-error" role="alert"></p><div class="k-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(t('giveAccess'))}</button></div>`;
      const view = sheet(t('giveTitle', {name: u.firstName || u.email}), form, {compact: true});
      form.querySelector('[data-cancel]').onclick = view.requestClose;
      const sync = () => {
        const templates = form.feature.value === 'templates';
        form.querySelector('[data-tiers]').hidden = !templates;
        form.reset.disabled = templates || form.uses.value === '';
        if (form.reset.disabled) form.reset.value = '';
      };
      form.addEventListener('change', sync); form.uses.addEventListener('input', sync); sync();
      const reference = crypto.randomUUID();
      form.onsubmit = async event => {
        event.preventDefault();
        const error = form.querySelector('.k-error');
        if (form.reason.value.trim().length < 5) { error.textContent = t('reasonShort'); form.reason.focus(); return; }
        const tiers = [...form.querySelectorAll('input[name="tier"]:checked')].map(box => box.value);
        if (form.feature.value === 'templates' && !tiers.length) { error.textContent = t('chooseTier'); return; }
        const button = form.querySelector('[type=submit]'); button.disabled = true;
        const result = await api(`/api/admin/users/${u.id}/feature-access`, {method: 'POST', body: JSON.stringify({feature: form.feature.value, uses: form.uses.value === '' ? null : Number(form.uses.value),
          reset: form.reset.value || null, days: form.days.value === '' ? null : Number(form.days.value), templateTiers: tiers, reason: form.reason.value, reference})});
        button.disabled = false;
        if (!result.success) { error.textContent = result.message || t('failed'); return; }
        view.close(); toast(t('accessGiven'), t('accessGivenHelp')); packagesPanel(card.parentElement, u);
      };
    });
  }

  async function bonusSection(card, u, page = 1) {
    const data = await api(`/api/admin/users/${u.id}/bonus?page=${page}`);
    if (!card.isConnected) return;
    if (!data.success) { card.innerHTML = `<div class="card-body"><p>${safe(data.message)}</p></div>`; return; }
    const pages = Math.max(1, Math.ceil(data.total / data.pageSize));
    const canAdjust = context.can('ai.manage');
    card.innerHTML = `<div class="card-header k-card-head"><div><h2 class="card-title">${safe(t('bonusCoin'))}</h2><p class="k-muted">${safe(t('bonusBalance', {balance: number(data.wallet.balance), reserved: number(data.wallet.reserved)}))}</p></div>
      ${canAdjust ? `<button type="button" class="btn btn-secondary" data-adjust>${safe(t('adjustCoin'))}</button>` : ''}</div>
      ${data.ledger.length ? `<div class="table-responsive"><table class="table k-table"><thead><tr><th scope="col">${safe(t('when'))}</th><th scope="col">${safe(t('change'))}</th><th scope="col">${safe(t('balanceAfter'))}</th><th scope="col">${safe(t('reason'))}</th></tr></thead><tbody>
        ${data.ledger.map(row => `<tr><td class="k-nowrap">${safe(formatDate(row.created_at))}</td><td class="k-num">${Number(row.amount) > 0 ? '+' : ''}${safe(number(row.amount))}</td><td class="k-num">${safe(number(row.balance_after))}</td><td>${safe(row.reason || row.source)}</td></tr>`).join('')}</tbody></table></div>` : `<div class="card-body"><p class="k-muted">${safe(t('noCoinHistory'))}</p></div>`}
      ${pages > 1 ? `<nav class="card-body k-pager"><button type="button" class="btn btn-secondary" data-bpage="${page - 1}"${page <= 1 ? ' disabled' : ''}>${safe(t('previous'))}</button><span class="k-muted">${safe(t('pageOf', {page, pages}))}</span><button type="button" class="btn btn-secondary" data-bpage="${page + 1}"${page >= pages ? ' disabled' : ''}>${safe(t('next'))}</button></nav>` : ''}`;
    labelTables();
    card.querySelectorAll('[data-bpage]').forEach(button => button.onclick = () => bonusSection(card, u, Number(button.dataset.bpage)));
    card.querySelector('[data-adjust]')?.addEventListener('click', () => {
      const form = document.createElement('form');
      form.className = 'k-stack'; form.noValidate = true;
      form.innerHTML = `<p class="k-muted">${safe(t('adjustHelp'))}</p>
        <div class="k-grid-2"><div><label class="form-label" for="k-coin-amount">${safe(t('coinAmount'))}</label><input class="form-control" id="k-coin-amount" name="amount" type="number" inputmode="numeric" step="1" min="-1000" max="1000" required><p class="k-muted">${safe(t('coinAmountHelp'))}</p></div>
        <div><label class="form-label" for="k-coin-reason">${safe(t('reason'))}</label><input class="form-control" id="k-coin-reason" name="reason" maxlength="300" required placeholder="${safe(t('reasonExample'))}"></div></div>
        <p class="k-error" role="alert"></p><div class="k-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(t('saveChanges'))}</button></div>`;
      const view = sheet(t('adjustCoin'), form, {compact: true});
      form.querySelector('[data-cancel]').onclick = view.requestClose;
      const key = crypto.randomUUID();
      form.onsubmit = async event => {
        event.preventDefault();
        const amount = Number(form.amount.value);
        if (!Number.isInteger(amount) || amount === 0 || form.reason.value.trim().length < 3) { form.querySelector('.k-error').textContent = t('adjustInvalid'); return; }
        const result = await api(`/api/admin/users/${u.id}/bonus`, {method: 'POST', body: JSON.stringify({amount, reason: form.reason.value, requestKey: key})});
        if (!result.success) { form.querySelector('.k-error').textContent = result.message || t('failed'); return; }
        view.close(); toast(t('coinAdjusted')); bonusSection(card, u);
      };
    });
  }

  async function aiPanel(panel, detail, u) {
    const q = detail.quota || {};
    const raw = detail.user;
    panel.innerHTML = `<div class="k-split">
      <section class="card custom-card"><div class="card-body k-stack">
        <h2 class="k-subtitle">${safe(t('aiAllowance'))}</h2>
        <dl class="k-stats">${[[t('used'), q.used], [t('remaining'), q.remaining], [t('limit'), q.limit], [t('bonusAvailable'), q.bonusRemaining]].map(([l, v]) => `<div class="k-stat"><dt>${safe(l)}</dt><dd>${safe(number(v))}</dd></div>`).join('')}</dl>
        <p class="k-muted">${safe(raw.ai_token_limit === null ? t('usesDefaultLimit') : t('customLimit', {limit: number(raw.ai_token_limit)}))} ${safe(q.renewable === false ? t('fixedAllowance') : t('renewingAllowance'))}</p>
        ${context.can('users.manage') ? `<div class="k-actions is-start"><button type="button" class="btn btn-secondary" data-limit>${safe(t('changeLimit'))}</button><button type="button" class="btn btn-secondary" data-reset-quota>${safe(t('resetUsage'))}</button></div>` : ''}
      </div></section>
      <section class="card custom-card" data-mochi><div class="card-body"><p class="k-muted">${safe(t('loading'))}</p></div></section></div>`;
    panel.querySelector('[data-limit]')?.addEventListener('click', () => {
      const form = document.createElement('form');
      form.className = 'k-stack'; form.noValidate = true;
      form.innerHTML = `<p class="k-muted">${safe(t('limitHelp'))}</p>
        <div><label class="form-label" for="k-ai-limit">${safe(t('dailyLimit'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-ai-limit" name="limit" type="number" inputmode="numeric" min="0" max="1000" step="1" value="${raw.ai_token_limit ?? ''}" placeholder="${safe(t('useDefault'))}"></div>
        <p class="k-error" role="alert"></p><div class="k-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(t('saveChanges'))}</button></div>`;
      const view = sheet(t('changeLimit'), form, {compact: true});
      form.querySelector('[data-cancel]').onclick = view.requestClose;
      form.onsubmit = async event => {
        event.preventDefault();
        const result = await api('/api/admin/users/' + u.id, {method: 'PATCH', body: JSON.stringify({firstName: raw.first_name, lastName: raw.last_name, phone: raw.phone || '', status: raw.account_status, aiTokenLimit: form.limit.value === '' ? null : Number(form.limit.value), version: raw.version})});
        if (!result.success) { form.querySelector('.k-error').textContent = result.message || t('failed'); return; }
        view.close(); toast(t('saved')); profile(u.id);
      };
    });
    panel.querySelector('[data-reset-quota]')?.addEventListener('click', () => openConfirmation({
      title: t('resetUsageTitle'), message: t('resetUsageMessage', {name: u.firstName}), submitLabel: t('resetUsage'), type: 'standard',
      onConfirm: async () => { const result = await api(`/api/admin/users/${u.id}/reset-quota`, {method: 'POST', body: '{}'}); if (!result.success) throw new Error(result.message || t('failed')); toast(t('usageReset')); profile(u.id); },
    }));
    const card = panel.querySelector('[data-mochi]');
    if (!context.can('system.view')) { card.innerHTML = `<div class="card-body"><h2 class="k-subtitle">Mochi</h2><p class="k-muted">${safe(t('mochiNoAccess'))}</p></div>`; return; }
    const m = await api('/api/admin/settings/mochi/user/' + u.id);
    if (!card.isConnected) return;
    if (!m.success) { card.innerHTML = `<div class="card-body"><p>${safe(m.message)}</p></div>`; return; }
    const canSet = context.can('system.manage');
    card.innerHTML = `<form class="card-body k-stack" novalidate data-mochi-form><h2 class="k-subtitle">Mochi</h2>
      <p class="k-muted">${safe(t('mochiUsage', {used: number(m.usedToday), limit: m.limit === null ? t('noLimit') : number(m.limit)}))}</p>
      <fieldset${canSet ? '' : ' disabled'}><legend class="form-label">${safe(t('mochiAccess'))}</legend>${['inherit', 'play-only', 'off'].map(mode => `<label class="form-check k-check"><input class="form-check-input" type="radio" name="mode" value="${mode}"${m.account.mode === mode ? ' checked' : ''}> <span><strong>${safe(t('mochi_' + mode))}</strong><span class="k-muted d-block">${safe(t('mochiHelp_' + mode))}</span></span></label>`).join('')}</fieldset>
      <div><label class="form-label" for="k-mochi-daily">${safe(t('mochiDaily'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-mochi-daily" name="daily" type="number" inputmode="numeric" min="0" max="1000" step="1" value="${m.account.dailyTokens ?? ''}" placeholder="${safe(t('useDefault'))}"${canSet ? '' : ' disabled'}></div>
      <p class="k-error" role="alert"></p>${canSet ? `<div class="k-actions"><button class="btn btn-primary" type="submit">${safe(t('saveMochi'))}</button></div>` : ''}</form>`;
    card.querySelector('[data-mochi-form]').onsubmit = async event => {
      event.preventDefault();
      const form = event.currentTarget;
      const result = await api('/api/admin/settings/mochi/user/' + u.id, {method: 'PUT', body: JSON.stringify({mode: form.mode.value, dailyTokens: form.daily.value === '' ? null : Number(form.daily.value)})});
      if (!result.success) { form.querySelector('.k-error').textContent = result.message || t('failed'); return; }
      toast(t('mochiSaved'));
    };
  }

  const documentButtons = (u, kind, id, title) => context.can('users.documents')
    ? `<button type="button" class="btn btn-secondary btn-sm" data-document="${kind}/${Number(id)}" data-title="${safe(title)}" aria-label="${safe(t('viewNamed', {title}))}">${safe(t('view'))}</button>` : '';

  // The on-screen copy for a quick look, the exact PDF one click away, and anything that would stop the user's download.
  async function viewDocument(u, path, title) {
    const base = `/api/admin/users/${Number(u.id)}/${path}`;
    const body = document.createElement('div');
    body.className = 'k-stack';
    body.innerHTML = `<p class="k-muted" role="status">${safe(t('loadingDocument'))}</p>`;
    sheet(title, body, {wide: true, guard: false});
    const data = await api(base);
    if (!body.isConnected) return;
    if (!data.success) { body.innerHTML = `<p class="k-callout is-danger is-page" role="alert">${safe(data.message || t('failed'))}</p>`; return; }
    const tone = {danger: 'is-danger', warning: 'is-warning', info: 'is-info'};
    body.innerHTML = `${data.checks.length ? data.checks.map(check => `<p class="k-callout ${tone[check.level] || 'is-info'}">${safe(check.text)}</p>`).join('') : `<p class="k-callout is-success">${safe(t('noProblems'))}</p>`}
      <div class="k-row"><p class="k-muted">${safe([data.template, t('updatedOn', {date: formatDate(data.updatedAt)})].join(' · '))}</p>
        <a class="btn btn-primary btn-sm" href="${safe(base)}/pdf" target="_blank" rel="noopener">${safe(t('openPdf'))}</a></div>
      <div class="k-email-frame k-template-frame"><iframe title="${safe(title)}" src="${safe(base)}/preview" sandbox="allow-same-origin" referrerpolicy="no-referrer"></iframe></div>
      <p class="k-muted">${safe(t('documentNote'))}</p>`;
  }

  function documentsPanel(panel, detail, u) {
    const resumes = detail.resumes || []; const letters = detail.coverLetters || [];
    const list = (items, render) => items.length ? `<ul class="k-list">${items.map(render).join('')}</ul>` : `<p class="k-muted">${safe(t('none'))}</p>`;
    panel.innerHTML = `<div class="k-split">
      <section class="card custom-card"><div class="card-body"><h2 class="k-subtitle">${safe(t('resumes'))} <span class="k-muted">(${resumes.length})</span></h2>
        ${list(resumes, r => `<li><div><strong>${safe(r.title || t('untitled'))}</strong><p class="k-muted">${safe([r.job_title, t('updatedOn', {date: formatDate(r.updated_at)})].filter(Boolean).join(' · '))}</p></div>${documentButtons(u, 'resumes', r.id, r.title || t('untitled'))}</li>`)}</div></section>
      <section class="card custom-card"><div class="card-body"><h2 class="k-subtitle">${safe(t('coverLetters'))} <span class="k-muted">(${letters.length})</span></h2>
        ${list(letters, l => `<li><div><strong>${safe([l.role, l.company].filter(Boolean).join(' · ') || t('untitled'))}</strong><p class="k-muted">${safe(t('updatedOn', {date: formatDate(l.updated_at)}))}</p></div>${documentButtons(u, 'letters', l.id, [l.role, l.company].filter(Boolean).join(' · ') || t('untitled'))}</li>`)}</div></section></div>
      <section class="card custom-card"><div class="card-body k-row"><div><h2 class="k-subtitle">${safe(t('recoveryPoint'))}</h2><p class="k-muted">${safe(t('recoveryHelp'))}</p></div>
        ${context.can('recovery.manage') ? `<button type="button" class="btn btn-secondary" data-snapshot>${safe(t('createRecoveryPoint'))}</button>` : ''}</div></section>
      <p class="k-muted">${safe(t(context.can('users.documents') ? 'privacyNoteView' : 'privacyNote'))}</p>`;
    panel.querySelectorAll('[data-document]').forEach(button => button.onclick = () => viewDocument(u, button.dataset.document, button.dataset.title));
    panel.querySelector('[data-snapshot]')?.addEventListener('click', () => openConfirmation({
      title: t('recoveryTitle'), message: t('recoveryMessage', {name: u.firstName}), submitLabel: t('createRecoveryPoint'), type: 'standard',
      onConfirm: async () => { const result = await api('/api/admin/recovery', {method: 'POST', body: JSON.stringify({userId: u.id, label: 'Created from user profile'})}); if (!result.success) throw new Error(result.message || t('failed')); toast(t('recoveryCreated')); },
    }));
  }

  async function devicesPanel(panel, u, page = 1) {
    const data = await api(`/api/admin/users/${u.id}/sessions?page=${page}`);
    if (!panel.isConnected) return;
    if (!data.success) { panel.innerHTML = `<div class="card custom-card"><div class="card-body"><p>${safe(data.message)}</p></div></div>`; return; }
    const pages = Math.max(1, Math.ceil(data.total / data.pageSize));
    const canManage = context.can('users.manage');
    panel.innerHTML = `<section class="card custom-card"><div class="card-body"><h2 class="k-subtitle">${safe(t('devices'))}</h2>
      ${data.items.length ? `<ul class="k-list">${data.items.map(item => `<li><div><strong>${safe(item.device_label + ' · ' + item.browser_label)}</strong>
        <p class="k-muted">${safe(t('lastSeen', {when: formatDate(item.last_seen_at)}))} · ${safe(t('device_' + (item.state || 'not_revoked')))}</p></div>
        ${canManage && item.state === 'not_revoked' ? `<button type="button" class="btn btn-secondary btn-sm" data-revoke="${item.id}">${safe(t('signOut'))}</button>` : ''}</li>`).join('')}</ul>` : `<p class="k-muted">${safe(t('noDevices'))}</p>`}
      ${pages > 1 ? `<nav class="k-pager"><button type="button" class="btn btn-secondary" data-dpage="${page - 1}"${page <= 1 ? ' disabled' : ''}>${safe(t('previous'))}</button><span class="k-muted">${safe(t('pageOf', {page, pages}))}</span><button type="button" class="btn btn-secondary" data-dpage="${page + 1}"${page >= pages ? ' disabled' : ''}>${safe(t('next'))}</button></nav>` : ''}
    </div></section>`;
    panel.querySelectorAll('[data-dpage]').forEach(button => button.onclick = () => devicesPanel(panel, u, Number(button.dataset.dpage)));
    panel.querySelectorAll('[data-revoke]').forEach(button => button.onclick = async () => {
      button.disabled = true;
      const result = await api(`/api/admin/users/${u.id}/sessions/${button.dataset.revoke}/revoke`, {method: 'POST', body: '{}'});
      if (!result.success) { button.disabled = false; return toast(t('failed'), result.message, 'error'); }
      toast(t('deviceSignedOut')); devicesPanel(panel, u, page);
    });
  }

  function supportPanel(panel, data) {
    panel.innerHTML = `<div class="k-split">
      <section class="card custom-card"><div class="card-body"><h2 class="k-subtitle">${safe(t('recentTickets'))}</h2>
        ${data.tickets.length ? `<ul class="k-list">${data.tickets.map(ticket => `<li><div><strong>#${ticket.id} · ${safe(ticket.subject)}</strong><p class="k-muted">${safe(t('updatedOn', {date: formatDate(ticket.updated_at)}))}</p></div>${badge(t('ticket_' + ticket.status), ['open', 'in_progress'].includes(ticket.status) ? 'warning' : 'neutral')}</li>`).join('')}</ul>` : `<p class="k-muted">${safe(t('noTickets'))}</p>`}
        ${context.can('support.view') ? `<p><a class="k-link" href="/admin/support" data-to="support">${safe(t('openSupport'))}</a></p>` : ''}</div></section>
      <section class="card custom-card"><div class="card-body"><h2 class="k-subtitle">${safe(t('recentPayments'))}</h2>
        ${data.payments.length ? `<ul class="k-list">${data.payments.map(order => `<li><div><strong>${safe(order.package_name)} · ${safe(money(order.amount_minor, order.currency))}</strong><p class="k-muted">${safe(formatDate(order.paid_at || order.created_at))} · ${safe(order.reference)}${order.gateway_mode === 'sandbox' ? ' · ' + safe(t('testPayment')) : ''}</p></div>${badge(t('payment_' + order.state), order.state === 'paid' ? 'success' : order.state === 'failed' ? 'danger' : 'neutral')}</li>`).join('')}</ul>` : `<p class="k-muted">${safe(t('noPayments'))}</p>`}
      </div></section></div>`;
    panel.querySelector('[data-to]')?.addEventListener('click', event => { event.preventDefault(); show('support', true); });
  }

  async function activityPanel(panel, u) {
    if (!context.can('audit.view')) { panel.innerHTML = `<div class="card custom-card"><div class="card-body"><p class="k-muted">${safe(t('activityNoAccess'))}</p></div></div>`; return; }
    const [by, about] = await Promise.all([api(`/api/admin/audit/entries?actor=user&actorId=${u.id}`), api(`/api/admin/audit/entries?targetType=user&targetId=${u.id}`)]);
    if (!panel.isConnected) return;
    const list = (data, empty) => data.success && data.items.length ? `<ul class="k-list">${data.items.slice(0, 10).map(item => `<li><div><strong>${safe(item.sentence)}</strong><p class="k-muted">${safe(formatDate(item.createdAt))}</p></div></li>`).join('')}</ul>` : `<p class="k-muted">${safe(empty)}</p>`;
    panel.innerHTML = `<div class="k-split">
      <section class="card custom-card"><div class="card-body"><h2 class="k-subtitle">${safe(t('byUser'))}</h2>${list(by, t('noActivity'))}<p><a class="k-link" href="/admin/audit?actor=user&actorId=${u.id}" data-log="actor=user&actorId=${u.id}">${safe(t('openLog'))}</a></p></div></section>
      <section class="card custom-card"><div class="card-body"><h2 class="k-subtitle">${safe(t('aboutUser'))}</h2>${list(about, t('noActivity'))}<p><a class="k-link" href="/admin/audit?targetType=user&targetId=${u.id}" data-log="targetType=user&targetId=${u.id}">${safe(t('openLog'))}</a></p></div></section></div>`;
    panel.querySelectorAll('[data-log]').forEach(link => link.onclick = event => { if (event.button || event.metaKey || event.ctrlKey) return; event.preventDefault(); history.pushState(null, '', '/admin/audit?' + link.dataset.log); show('audit'); });
  }

  function notesPanel(panel, notes, u) {
    const canManage = context.can('users.manage');
    const me = context.admin?.()?.id;
    const render = list => {
      const tab = root.querySelector('#k-tab-notes');
      if (tab) tab.innerHTML = safe(t('tab_notes')) + (list.length ? ` <span class="k-count-pill">${list.length}</span>` : '');
      panel.innerHTML = `<section class="card custom-card"><div class="card-body k-stack">
        <p class="k-muted">${safe(t('notesHelp'))}</p>
        ${canManage ? `<form class="k-stack" data-note-form novalidate><div><label class="form-label" for="k-note-body">${safe(t('newNote'))}</label><textarea class="form-control" id="k-note-body" name="body" rows="3" maxlength="2000" required></textarea></div>
          <div class="k-row"><label class="form-check k-check"><input class="form-check-input" type="checkbox" name="pinned"> <span>${safe(t('pinNote'))}</span></label><button class="btn btn-primary" type="submit">${safe(t('addNote'))}</button></div><p class="k-error" role="alert"></p></form>` : ''}
        ${list.length ? list.map(n => `<article class="k-note${n.pinned ? ' is-pinned' : ''}" data-note="${n.id}"><p>${safe(n.body)}</p>
          <footer class="k-row"><span class="k-muted">${n.pinned ? safe(t('pinned')) + ' · ' : ''}${safe(n.author || t('formerAdmin'))} · ${safe(formatDate(n.createdAt))}${n.edited ? ' · ' + safe(t('edited')) : ''}</span>
          ${canManage ? `<span class="k-actions"><button type="button" class="btn btn-secondary btn-sm" data-pin="${n.id}">${safe(n.pinned ? t('unpin') : t('pin'))}</button>${n.authorId === me ? `<button type="button" class="btn btn-secondary btn-sm" data-edit-note="${n.id}">${safe(t('edit'))}</button>` : ''}<button type="button" class="btn btn-secondary btn-sm" data-remove="${n.id}">${safe(t('remove'))}</button></span>` : ''}</footer></article>`).join('') : `<p class="k-muted">${safe(t('noNotes'))}</p>`}
      </div></section>`;
      const form = panel.querySelector('[data-note-form]');
      form?.addEventListener('submit', async event => {
        event.preventDefault();
        if (form.body.value.trim().length < 2) { form.querySelector('.k-error').textContent = t('noteEmpty'); form.body.focus(); return; }
        const result = await api(`/api/admin/users/${u.id}/notes`, {method: 'POST', body: JSON.stringify({body: form.body.value, pinned: form.pinned.checked})});
        if (!result.success) { form.querySelector('.k-error').textContent = result.message || t('failed'); return; }
        toast(t('noteAdded')); render(result.notes); panel.querySelector('#k-note-body')?.focus();
      });
      const find = id => list.find(n => n.id === Number(id));
      panel.querySelectorAll('[data-pin]').forEach(button => button.onclick = async () => {
        const n = find(button.dataset.pin);
        const result = await api(`/api/admin/users/${u.id}/notes/${n.id}`, {method: 'PUT', body: JSON.stringify({pinned: !n.pinned, version: n.version})});
        if (!result.success) return toast(t('failed'), result.message, 'error');
        render(result.notes);
      });
      panel.querySelectorAll('[data-edit-note]').forEach(button => button.onclick = () => {
        const n = find(button.dataset.editNote);
        const edit = document.createElement('form');
        edit.className = 'k-stack'; edit.noValidate = true;
        edit.innerHTML = `<div><label class="form-label" for="k-note-edit">${safe(t('note'))}</label><textarea class="form-control" id="k-note-edit" name="body" rows="6" maxlength="2000" required>${safe(n.body)}</textarea></div>
          <p class="k-error" role="alert"></p><div class="k-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(t('saveChanges'))}</button></div>`;
        const view = sheet(t('editNote'), edit);
        edit.querySelector('[data-cancel]').onclick = view.requestClose;
        edit.onsubmit = async event => {
          event.preventDefault();
          const result = await api(`/api/admin/users/${u.id}/notes/${n.id}`, {method: 'PUT', body: JSON.stringify({body: edit.body.value, version: n.version})});
          if (!result.success) { edit.querySelector('.k-error').textContent = result.message || t('failed'); return; }
          view.close(); render(result.notes); toast(t('noteSaved'));
        };
      });
      panel.querySelectorAll('[data-remove]').forEach(button => button.onclick = () => openConfirmation({
        title: t('removeNoteTitle'), message: t('removeNoteMessage'), submitLabel: t('remove'),
        onConfirm: async () => {
          const result = await api(`/api/admin/users/${u.id}/notes/${button.dataset.remove}`, {method: 'DELETE'});
          if (!result.success) throw new Error(result.message || t('failed'));
          render(result.notes); toast(t('noteRemoved'));
        },
      }));
    };
    render(notes);
  }

  return {views: {users}};
};
