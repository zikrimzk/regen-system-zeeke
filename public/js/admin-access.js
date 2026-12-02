/* Admin v3 phase A2: two-factor setup, step-up, My account security, administrators and roles. */
window.ReGenAdminAccess = context => {
  const {root, api, safe, formatDate, toast, show} = context;
  const t = (key, values = {}) => Object.entries(values).reduce(
    (text, [name, value]) => text.replaceAll('{' + name + '}', String(value)),
    ReGenText.get('access.' + key, key));
  const el = html => { const template = document.createElement('template'); template.innerHTML = html.trim(); return template.content.firstElementChild; };
  const badge = (label, tone) => `<span class="badge k-badge is-${tone}">${safe(label)}</span>`;
  const busy = (button, on, label) => {
    if (on) { button.dataset.label = button.textContent; button.textContent = label; button.disabled = true; }
    else { button.textContent = button.dataset.label || button.textContent; button.disabled = false; }
  };
  // Gives each cell its column name so narrow screens can show rows as labelled cards.
  const labelTables = () => root.querySelectorAll('.k-table').forEach(table => {
    const headers = [...table.tHead.rows[0].cells].map(cell => cell.textContent.trim());
    for (const row of table.tBodies[0].rows) [...row.cells].forEach((cell, index) => { cell.dataset.label = headers[index] || ''; });
  });
  const copy = async (text, button) => {
    try { await navigator.clipboard.writeText(text); toast(t('copied')); }
    catch { button?.focus(); toast(t('copyFailed'), '', 'warning'); }
  };

  /* Modal for every module task, sized to the task (never a side drawer or a separate page):
     compact -> 440px for confirmations, a code or one value;
     dialog  -> 580px for short forms and record summaries;
     large   -> 760px for long forms, tables and tabs;
     xl      -> 1080px for editors with a live preview.
     The header and the form's closing actions stay pinned while the content scrolls. Focus returns to the opener,
     and unsaved edits are never discarded silently (Escape, the close button and Cancel ask first). */
  const FIELD_LIMIT = 6;
  const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)');
  function sheet(title, body, {wide = false, compact = false, guard = true} = {}) {
    const opener = document.activeElement;
    const dialog = el(`<dialog class="k-sheet" aria-labelledby="k-sheet-title">
      <header class="k-sheet-head">
        <div class="k-sheet-title"><h2 id="k-sheet-title" tabindex="-1">${safe(title)}</h2></div>
        <button type="button" class="k-icon-button" data-close aria-label="${safe(t('close'))}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button></header>
      <div class="k-sheet-body"></div></dialog>`);
    const bodyRoot = dialog.querySelector('.k-sheet-body');
    bodyRoot.append(...(typeof body === 'string' ? [el(`<div>${body}</div>`)] : [body]));
    const fields = bodyRoot.querySelectorAll('input:not([type=hidden]), select, textarea').length;
    const editor = bodyRoot.querySelector('.k-email-editor, iframe');
    const rich = bodyRoot.querySelector('.k-tabs, table, .card, .k-thread, .k-matrix');
    const mode = compact ? 'compact' : editor ? 'xl' : (wide || fields > FIELD_LIMIT || rich) ? 'large' : 'dialog';
    dialog.classList.add('is-' + mode);
    // Pin the form's closing actions to the modal's bottom edge when the content can scroll.
    // Only when the modal holds a single form: with several, each keeps its own actions in place.
    const forms = bodyRoot.querySelectorAll('form');
    if (mode !== 'compact' && forms.length === 1) {
      const form = forms[0];
      const actions = form && [...form.children].reverse().find(child => child.classList.contains('k-actions'));
      if (actions && !actions.closest('.k-sticky-actions')) actions.classList.add('k-sticky-actions');
    }
    document.body.append(dialog);
    let dirty = false;
    dialog.addEventListener('input', event => { if (!event.target.closest('.k-discard')) dirty = true; });
    dialog.addEventListener('change', event => { if (!event.target.closest('.k-discard')) dirty = true; });
    let closing = false;
    const close = () => {
      if (closing || !dialog.open) return;
      closing = true;
      if (reduceMotion.matches) return dialog.close();
      dialog.classList.add('is-closing');
      setTimeout(() => dialog.close(), 130);
    };
    const requestClose = () => {
      if (!dirty || !guard) return close();
      if (dialog.querySelector('.k-discard')) return dialog.querySelector('.k-discard [data-keep]').focus();
      const bar = el(`<div class="k-discard" role="alertdialog" aria-labelledby="k-discard-text"><p id="k-discard-text">${safe(t('discardText'))}</p>
        <div class="k-actions"><button type="button" class="btn btn-secondary" data-keep>${safe(t('keepEditing'))}</button><button type="button" class="btn btn-danger" data-discard>${safe(t('discard'))}</button></div></div>`);
      bar.querySelector('[data-keep]').onclick = () => { bar.remove(); dialog.querySelector('#k-sheet-title').focus(); };
      bar.querySelector('[data-discard]').onclick = close;
      dialog.append(bar);
      bar.querySelector('[data-keep]').focus();
    };
    dialog.addEventListener('cancel', event => { event.preventDefault(); requestClose(); });
    dialog.addEventListener('close', () => { dialog.remove(); opener?.focus?.({preventScroll: true}); });
    dialog.querySelector('[data-close]').onclick = requestClose;
    // A click on the dimmed backdrop closes only when nothing is unsaved; the close button is always available.
    dialog.addEventListener('mousedown', event => { dialog.dataset.downOnBackdrop = String(event.target === dialog); });
    dialog.addEventListener('click', event => { if (event.target === dialog && dialog.dataset.downOnBackdrop === 'true' && !dirty) close(); });
    dialog.showModal();
    dialog.querySelector('#k-sheet-title').focus();
    return {dialog, close, requestClose, body: bodyRoot};
  }

  /* Step-up: one shared prompt for every request that needs a fresh authenticator code. */
  let stepUpPending = null;
  function stepUp() {
    if (stepUpPending) return stepUpPending;
    stepUpPending = new Promise(resolve => {
      const form = el(`<form class="k-stack" novalidate>
        <p class="k-muted">${safe(t('stepUpHelp'))}</p>
        <div><label class="form-label" for="k-step-code">${safe(t('codeLabel'))}</label>
        <input class="form-control k-code-input" id="k-step-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="11" required></div>
        <p class="k-error" role="alert"></p>
        <div class="k-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(t('confirm'))}</button></div>
      </form>`);
      const view = sheet(t('stepUpTitle'), form, {compact: true, guard: false});
      let passed = false;
      view.dialog.addEventListener('close', () => { stepUpPending = null; resolve(passed); });
      form.querySelector('[data-cancel]').onclick = view.requestClose;
      setTimeout(() => form.code.focus(), 30);
      form.onsubmit = async event => {
        event.preventDefault();
        const button = form.querySelector('[type=submit]');
        busy(button, true, t('checking'));
        const result = await api('/api/admin/auth/step-up', {method: 'POST', body: JSON.stringify({code: form.code.value})});
        busy(button, false);
        if (!result.success) { form.querySelector('.k-error').textContent = result.message || t('codeFailed'); form.code.select(); return; }
        passed = true; view.close();
      };
    });
    return stepUpPending;
  }

  /* Recovery codes, shown once after setup or replacement. */
  function recoveryCodes(codes, onDone) {
    const text = codes.join('\n');
    const panel = el(`<div class="k-stack">
      <p>${safe(t('codesHelp'))}</p>
      <ol class="k-codes">${codes.map(code => `<li><code>${safe(code)}</code></li>`).join('')}</ol>
      <div class="k-actions is-start"><button type="button" class="btn btn-secondary" data-copy>${safe(t('copyCodes'))}</button><button type="button" class="btn btn-secondary" data-download>${safe(t('downloadCodes'))}</button></div>
      <label class="form-check k-check"><input class="form-check-input" type="checkbox" data-saved> <span>${safe(t('codesSaved'))}</span></label>
      <div class="k-actions"><button type="button" class="btn btn-primary" data-done disabled>${safe(t('continue'))}</button></div>
    </div>`);
    panel.querySelector('[data-copy]').onclick = event => copy(text, event.currentTarget);
    panel.querySelector('[data-download]').onclick = () => {
      const link = document.createElement('a');
      link.href = URL.createObjectURL(new Blob([t('codesFileHeader') + '\n\n' + text + '\n'], {type: 'text/plain'}));
      link.download = 'kerjayaku-admin-recovery-codes.txt';
      link.click(); setTimeout(() => URL.revokeObjectURL(link.href), 1000);
    };
    panel.querySelector('[data-saved]').onchange = event => { panel.querySelector('[data-done]').disabled = !event.target.checked; };
    panel.querySelector('[data-done]').onclick = onDone;
    return panel;
  }

  /* Mandatory two-factor setup. Shown in place of every module until it is complete. */
  async function enrol() {
    document.querySelectorAll('#k-nav [data-view]').forEach(link => link.setAttribute('aria-disabled', 'true'));
    document.getElementById('view-title').textContent = t('setupTitle');
    document.getElementById('admin-breadcrumb-current').textContent = t('setupTitle');
    document.getElementById('view-description').textContent = t('setupDescription');
    document.getElementById('k-subnav').hidden = true;
    const setup = await api('/api/admin/two-factor/setup', {method: 'POST', body: '{}'});
    if (!setup.success) { root.innerHTML = `<div class="card custom-card"><div class="card-body"><p>${safe(setup.message || t('setupUnavailable'))}</p></div></div>`; return; }
    root.innerHTML = `<div class="card custom-card k-narrow"><div class="card-body k-stack">
      <ol class="k-steps">
        <li><h2>${safe(t('stepApp'))}</h2><p class="k-muted">${safe(t('stepAppHelp'))}</p></li>
        <li><h2>${safe(t('stepScan'))}</h2><p class="k-muted">${safe(t('stepScanHelp'))}</p>
          <div class="k-qr" id="k-qr" role="img" aria-label="${safe(t('qrAlt'))}"></div>
          <a class="k-link k-touch-only" href="${safe(setup.uri)}">${safe(t('openApp'))}</a>
          <details class="k-manual"><summary>${safe(t('cantScan'))}</summary>
            <p class="k-muted">${safe(t('stepKeyHelp', {account: setup.account}))}</p>
            <div class="k-secret"><code id="k-secret">${safe(setup.secret)}</code><button type="button" class="btn btn-secondary" id="k-copy-secret">${safe(t('copyKey'))}</button></div>
          </details></li>
        <li><h2>${safe(t('stepCode'))}</h2>
          <form id="k-enrol-form" class="k-inline-form" novalidate>
            <div><label class="form-label" for="k-enrol-code">${safe(t('codeLabel'))}</label>
            <input class="form-control k-code-input" id="k-enrol-code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required></div>
            <button class="btn btn-primary" type="submit">${safe(t('turnOn'))}</button>
          </form><p class="k-error" role="alert" id="k-enrol-error"></p></li>
      </ol></div></div>`;
    // The code is drawn in this browser; the setup key never leaves the page.
    try {
      const qr = window.qrcode(0, 'M');
      qr.addData(setup.uri);
      qr.make();
      document.getElementById('k-qr').innerHTML = qr.createSvgTag({cellSize: 5, margin: 4, scalable: true});
    } catch { document.getElementById('k-qr').hidden = true; document.querySelector('.k-manual').open = true; }
    document.getElementById('k-copy-secret').onclick = event => copy(setup.secret.replace(/\s/g, ''), event.currentTarget);
    const form = document.getElementById('k-enrol-form');
    form.onsubmit = async event => {
      event.preventDefault();
      const button = form.querySelector('[type=submit]');
      busy(button, true, t('checking'));
      const result = await api('/api/admin/two-factor/enable', {method: 'POST', body: JSON.stringify({code: form.code.value})});
      busy(button, false);
      if (!result.success) { document.getElementById('k-enrol-error').textContent = result.message || t('codeFailed'); form.code.select(); return; }
      document.getElementById('view-title').textContent = t('codesTitle');
      root.replaceChildren(el('<div class="card custom-card k-narrow"><div class="card-body"></div></div>'));
      root.querySelector('.card-body').append(recoveryCodes(result.recoveryCodes, () => window.location.replace('/admin')));
    };
  }

  /* My account: sign-in security, appended under the profile form. */
  async function security() {
    const data = await api('/api/admin/account/sessions');
    if (!data.success) return;
    const card = el(`<section class="card custom-card" aria-labelledby="k-security-title"><div class="card-header"><h2 class="card-title" id="k-security-title">${safe(t('securityTitle'))}</h2></div>
      <div class="card-body k-stack">
        <div class="k-row"><div><strong>${safe(t('twoFactor'))}</strong> ${badge(t('on'), 'success')}<p class="k-muted">${safe(t('codesLeft', {count: data.recoveryCodesLeft}))}</p></div>
        <button type="button" class="btn btn-secondary" data-codes>${safe(t('replaceCodes'))}</button></div>
        <div><div class="k-row"><strong>${safe(t('devices'))}</strong>${data.sessions.length > 1 ? `<button type="button" class="btn btn-secondary" data-others>${safe(t('signOutOthers'))}</button>` : ''}</div>
        <ul class="k-list">${data.sessions.map(item => `<li><div><strong>${safe(item.device)}</strong>${item.current ? ' ' + badge(t('thisDevice'), 'neutral') : ''}
          <p class="k-muted">${safe(t('lastActive', {time: formatDate(item.lastSeenAt)}))}</p></div>
          ${item.current ? '' : `<button type="button" class="btn btn-secondary btn-sm" data-revoke="${item.id}">${safe(t('signOut'))}</button>`}</li>`).join('')}</ul></div>
      </div></section>`);
    card.querySelector('[data-codes]').onclick = () => context.openConfirmation({
      title: t('replaceCodesTitle'), message: t('replaceCodesMessage'), submitLabel: t('replaceCodes'), type: 'standard',
      onConfirm: async () => {
        const result = await api('/api/admin/two-factor/recovery-codes', {method: 'POST', body: '{}'});
        if (!result.success) throw new Error(result.message || t('failed'));
        const view = sheet(t('codesTitle'), recoveryCodes(result.recoveryCodes, () => { view.close(); show('profile'); }), {compact: true, guard: false});
      },
    });
    card.querySelector('[data-others]')?.addEventListener('click', async () => {
      const result = await api('/api/admin/account/sessions/revoke-others', {method: 'POST', body: '{}'});
      if (!result.success) return toast(t('failed'), result.message, 'error');
      toast(t('othersSignedOut', {count: result.revoked})); show('profile');
    });
    card.querySelectorAll('[data-revoke]').forEach(button => button.onclick = async () => {
      const result = await api(`/api/admin/account/sessions/${button.dataset.revoke}/revoke`, {method: 'POST', body: '{}'});
      if (!result.success) return toast(t('failed'), result.message, 'error');
      toast(t('deviceSignedOut')); show('profile');
    });
    root.append(card);
  }

  /* Permission matrix shared by the role editor and per-admin adjustments. */
  function matrix(groups, selected, name) {
    return `<div class="k-matrix" role="group">${groups.map(group => `<fieldset class="k-matrix-row">
      <legend><strong>${safe(group.label)}</strong><span class="k-muted">${safe(group.description)}</span></legend>
      <div class="k-matrix-options">${group.capabilities.map(item => `<label class="form-check k-check"><input class="form-check-input" type="checkbox" name="${name}" value="${safe(item.key)}"${selected.includes(item.key) ? ' checked' : ''}>
        <span>${safe(item.label)}${item.risk === 'high' ? ' ' + badge(t('sensitive'), 'warning') : ''}</span></label>`).join('')}</div></fieldset>`).join('')}</div>`;
  }
  // Ticking a change or export permission also ticks view for that module; unticking view clears the others.
  function linkViewBoxes(form, name) {
    form.addEventListener('change', event => {
      const box = event.target;
      if (box.name !== name) return;
      const module = box.value.split('.')[0];
      const boxes = [...form.querySelectorAll(`input[name="${name}"]`)].filter(item => item.value.split('.')[0] === module);
      if (box.checked && !box.value.endsWith('.view')) { const view = boxes.find(item => item.value.endsWith('.view')); if (view) view.checked = true; }
      if (!box.checked && box.value.endsWith('.view')) boxes.forEach(item => { item.checked = false; });
    });
  }
  const checked = (form, name) => [...form.querySelectorAll(`input[name="${name}"]:checked`)].map(box => box.value);

  /* Roles */
  async function roles() {
    const data = await api('/api/admin/roles');
    if (data.viewGeneration !== undefined && context.active() !== 'roles') return;
    if (!data.success) return context.fail(data.message);
    const groups = data.groups;
    root.innerHTML = `<section class="card custom-card"><div class="card-header k-card-head"><p class="k-muted k-card-lead">${safe(t('rolesHelp'))}</p>
      <button type="button" class="btn btn-primary" data-create>${safe(t('createRole'))}</button></div>
      <div class="table-responsive"><table class="table k-table"><thead><tr><th scope="col">${safe(t('role'))}</th><th scope="col">${safe(t('permissions'))}</th><th scope="col">${safe(t('administrators'))}</th><th scope="col"><span class="visually-hidden">${safe(t('actions'))}</span></th></tr></thead>
      <tbody>${data.roles.map(role => `<tr><td><strong>${safe(role.name)}</strong> ${role.builtIn ? badge(t('builtIn'), 'neutral') : ''}<p class="k-muted">${safe(role.description)}</p></td>
        <td class="k-num">${role.capabilities.length}</td><td class="k-num">${role.adminCount}</td>
        <td class="k-cell-actions"><button type="button" class="btn btn-secondary btn-sm" data-edit="${role.id}">${safe(t('edit'))}</button><button type="button" class="btn btn-secondary btn-sm" data-copy-role="${role.id}">${safe(t('duplicate'))}</button></td></tr>`).join('')}</tbody></table></div></section>`;
    const editor = (role, duplicate = false) => {
      const editing = role && !duplicate;
      const form = el(`<form class="k-stack" novalidate>
        <div class="k-grid-2"><div><label class="form-label" for="k-role-name">${safe(t('roleName'))}</label><input class="form-control" id="k-role-name" name="name" maxlength="80" required value="${safe(duplicate ? t('copyOf', {name: role.name}) : role?.name || '')}"></div>
        <div><label class="form-label" for="k-role-description">${safe(t('description'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-role-description" name="description" maxlength="300" value="${safe(role?.description || '')}"></div></div>
        <div><h3 class="k-subtitle">${safe(t('permissions'))}</h3>${matrix(groups, role?.capabilities || [], 'capability')}</div>
        <p class="k-error" role="alert"></p>
        <div class="k-actions">${editing && !role.builtIn ? `<button type="button" class="btn btn-danger me-auto" data-delete>${safe(t('deleteRole'))}</button>` : ''}
          <button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(editing ? t('saveChanges') : t('createRole'))}</button></div></form>`);
      linkViewBoxes(form, 'capability');
      const view = sheet(editing ? t('editRole', {name: role.name}) : t('createRole'), form, {wide: true});
      form.querySelector('[data-cancel]').onclick = view.requestClose;
      form.querySelector('[data-delete]')?.addEventListener('click', () => context.openConfirmation({
        title: t('deleteRoleTitle', {name: role.name}), message: t('deleteRoleMessage'), submitLabel: t('deleteRole'),
        onConfirm: async () => {
          const result = await api('/api/admin/roles/' + role.id, {method: 'DELETE'});
          if (!result.success) throw new Error(result.message || t('failed'));
          view.close(); toast(t('roleDeleted')); show('roles');
        },
      }));
      form.onsubmit = async event => {
        event.preventDefault();
        const button = form.querySelector('[type=submit]');
        busy(button, true, t('saving'));
        const body = {name: form.name.value, description: form.description.value, capabilities: checked(form, 'capability'), ...(editing ? {version: role.version} : {})};
        const result = await api(editing ? '/api/admin/roles/' + role.id : '/api/admin/roles', {method: editing ? 'PUT' : 'POST', body: JSON.stringify(body)});
        busy(button, false);
        if (!result.success) { form.querySelector('.k-error').textContent = result.message || t('failed'); return; }
        view.close(); toast(editing ? t('roleSaved') : t('roleCreated')); show('roles');
      };
    };
    root.querySelector('[data-create]').onclick = () => editor(null);
    root.querySelectorAll('[data-edit]').forEach(button => button.onclick = () => editor(data.roles.find(role => role.id === Number(button.dataset.edit))));
    root.querySelectorAll('[data-copy-role]').forEach(button => button.onclick = () => editor(data.roles.find(role => role.id === Number(button.dataset.copyRole)), true));
    labelTables();
    context.stamp();
  }

  /* Administrators */
  async function admins() {
    const [list, roleData] = await Promise.all([api('/api/admin/admins'), api('/api/admin/roles')]);
    if (context.active() !== 'admins') return;
    if (!list.success || !roleData.success) return context.fail(list.message || roleData.message);
    const me = context.admin();
    const roleLabel = admin => admin.role === 'super_admin' ? t('superAdmin') : admin.role_name || t('customAccess');
    root.innerHTML = `<section class="card custom-card"><div class="card-header k-card-head"><p class="k-muted k-card-lead">${safe(t('adminsHelp'))}</p>
      <button type="button" class="btn btn-primary" data-create>${safe(t('addAdmin'))}</button></div>
      <div class="table-responsive"><table class="table k-table"><thead><tr><th scope="col">${safe(t('name'))}</th><th scope="col">${safe(t('role'))}</th><th scope="col">${safe(t('twoFactor'))}</th><th scope="col">${safe(t('status'))}</th><th scope="col">${safe(t('lastSignIn'))}</th><th scope="col"><span class="visually-hidden">${safe(t('actions'))}</span></th></tr></thead>
      <tbody>${list.admins.map(admin => `<tr><td><strong>${safe(admin.first_name + ' ' + admin.last_name)}</strong>${Number(admin.id) === Number(me.id) ? ' ' + badge(t('you'), 'neutral') : ''}<p class="k-muted">${safe(admin.email)}</p></td>
        <td>${safe(roleLabel(admin))}${admin.access_expires_at ? `<p class="k-muted">${safe(t('until', {time: formatDate(admin.access_expires_at)}))}</p>` : ''}</td>
        <td>${Number(admin.two_factor) ? badge(t('on'), 'success') : badge(t('notSetUp'), 'warning')}</td>
        <td>${admin.status === 'active' ? (admin.locked_until && new Date(admin.locked_until.replace(' ', 'T') + 'Z') > new Date() ? badge(t('locked'), 'warning') : badge(t('active'), 'success')) : badge(t('disabled'), 'danger')}</td>
        <td class="k-nowrap">${safe(admin.last_login_at ? formatDate(admin.last_login_at) : t('never'))}</td>
        <td class="k-cell-actions"><button type="button" class="btn btn-secondary btn-sm" data-manage="${admin.id}">${safe(t('manage'))}</button></td></tr>`).join('')}</tbody></table></div></section>`;
    root.querySelector('[data-create]').onclick = () => createAdmin(roleData.roles);
    root.querySelectorAll('[data-manage]').forEach(button => button.onclick = () => manageAdmin(list.admins.find(admin => Number(admin.id) === Number(button.dataset.manage)), roleData));
    labelTables();
    context.stamp();
  }

  function createAdmin(roleList) {
    const form = el(`<form class="k-stack" novalidate autocomplete="off">
      <div class="k-grid-2"><div><label class="form-label" for="k-new-first">${safe(t('firstName'))}</label><input class="form-control" id="k-new-first" name="firstName" maxlength="100" required autocomplete="off"></div>
      <div><label class="form-label" for="k-new-last">${safe(t('lastName'))}</label><input class="form-control" id="k-new-last" name="lastName" maxlength="100" required autocomplete="off"></div></div>
      <div><label class="form-label" for="k-new-email">${safe(t('email'))}</label><input class="form-control" id="k-new-email" name="email" type="email" maxlength="200" required autocomplete="off"></div>
      <div><label class="form-label" for="k-new-password">${safe(t('tempPassword'))}</label><input class="form-control" id="k-new-password" name="password" type="password" minlength="10" maxlength="128" required autocomplete="new-password"><p class="k-muted">${safe(t('tempPasswordHelp'))}</p></div>
      <fieldset><legend class="form-label">${safe(t('accessType'))}</legend>
        <label class="form-check k-check"><input class="form-check-input" type="radio" name="kind" value="admin" checked> <span>${safe(t('delegated'))}</span></label>
        <label class="form-check k-check"><input class="form-check-input" type="radio" name="kind" value="super_admin"> <span>${safe(t('superAdminFull'))}</span></label></fieldset>
      <div data-role-fields><label class="form-label" for="k-new-role">${safe(t('role'))}</label><select class="form-select" id="k-new-role" name="roleId">${roleList.map(role => `<option value="${role.id}">${safe(role.name)}</option>`).join('')}</select>
        <label class="form-label mt-3" for="k-new-purpose">${safe(t('purpose'))}</label><input class="form-control" id="k-new-purpose" name="purpose" maxlength="300" placeholder="${safe(t('purposeExample'))}"></div>
      <p class="k-error" role="alert"></p>
      <div class="k-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(t('addAdmin'))}</button></div></form>`);
    const view = sheet(t('addAdmin'), form);
    form.querySelector('[data-cancel]').onclick = view.requestClose;
    form.addEventListener('change', () => { form.querySelector('[data-role-fields]').hidden = form.kind.value !== 'admin'; });
    form.onsubmit = async event => {
      event.preventDefault();
      const error = form.querySelector('.k-error');
      if (!form.checkValidity()) { form.reportValidity(); return; }
      if (form.kind.value === 'admin' && form.purpose.value.trim().length < 10) { error.textContent = t('purposeRequired'); form.purpose.focus(); return; }
      const button = form.querySelector('[type=submit]');
      busy(button, true, t('saving'));
      const created = await api('/api/admin/admins', {method: 'POST', body: JSON.stringify({firstName: form.firstName.value, lastName: form.lastName.value, email: form.email.value, password: form.password.value, role: form.kind.value})});
      if (!created.success) { busy(button, false); error.textContent = created.message || t('failed'); return; }
      if (form.kind.value === 'admin') {
        const assigned = await api(`/api/admin/admins/${created.id}/access`, {method: 'PUT', body: JSON.stringify({roleId: Number(form.roleId.value), grants: [], denies: [], purpose: form.purpose.value, version: 0})});
        if (!assigned.success) toast(t('roleNotAssigned'), assigned.message, 'warning', 8000);
      }
      busy(button, false); view.close(); toast(t('adminCreated'), t('adminCreatedHelp')); show('admins');
    };
  }

  async function manageAdmin(admin, roleData) {
    const me = context.admin();
    const self = Number(admin.id) === Number(me.id);
    const delegated = admin.role === 'admin';
    const [access, sessions] = await Promise.all([
      delegated ? api(`/api/admin/admins/${admin.id}/permissions`) : Promise.resolve(null),
      api(`/api/admin/admins/${admin.id}/sessions`),
    ]);
    const overrides = access?.success ? access : {grants: [], denies: []};
    const panel = el(`<div class="k-stack"></div>`);
    const section = (title, html) => { const node = el(`<section class="k-section"><h3 class="k-subtitle">${safe(title)}</h3>${html}</section>`); panel.append(node); return node; };

    if (delegated) {
      const accessForm = el(`<form class="k-stack" novalidate>
        <div><label class="form-label" for="k-admin-role">${safe(t('role'))}</label><select class="form-select" id="k-admin-role" name="roleId"><option value="">${safe(t('noRole'))}</option>
          ${roleData.roles.map(role => `<option value="${role.id}"${Number(admin.role_id) === role.id ? ' selected' : ''}>${safe(role.name)}</option>`).join('')}</select></div>
        <details class="k-details"><summary>${safe(t('adjustments'))}</summary><p class="k-muted">${safe(t('adjustmentsHelp'))}</p>
          <h4 class="k-label">${safe(t('extraGrants'))}</h4>${matrix(roleData.groups, overrides.grants || [], 'grant')}
          <h4 class="k-label">${safe(t('removals'))}</h4>${matrix(roleData.groups, overrides.denies || [], 'deny')}</details>
        <div class="k-grid-2"><div><label class="form-label" for="k-admin-purpose">${safe(t('purpose'))}</label><input class="form-control" id="k-admin-purpose" name="purpose" maxlength="300" required value="${safe(admin.access_purpose || '')}"></div>
        <div><label class="form-label" for="k-admin-expiry">${safe(t('accessEnds'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-admin-expiry" name="expiresAt" type="datetime-local" value="${admin.access_expires_at ? safe(new Date(admin.access_expires_at.replace(' ', 'T') + 'Z').toISOString().slice(0, 16)) : ''}"><p class="k-muted">${safe(t('localTime'))}</p></div></div>
        <p class="k-error" role="alert"></p><div class="k-actions"><button class="btn btn-primary" type="submit">${safe(t('saveAccess'))}</button></div></form>`);
      linkViewBoxes(accessForm, 'grant');
      accessForm.onsubmit = async event => {
        event.preventDefault();
        const button = accessForm.querySelector('[type=submit]');
        busy(button, true, t('saving'));
        const expires = accessForm.expiresAt.value ? new Date(accessForm.expiresAt.value).toISOString().replace(/\.\d{3}Z$/, 'Z') : null;
        const result = await api(`/api/admin/admins/${admin.id}/access`, {method: 'PUT', body: JSON.stringify({
          roleId: accessForm.roleId.value ? Number(accessForm.roleId.value) : null, grants: checked(accessForm, 'grant'), denies: checked(accessForm, 'deny'),
          purpose: accessForm.purpose.value, expiresAt: expires, version: Number(overrides.assignment?.version ?? overrides.version ?? 0)})});
        busy(button, false);
        if (!result.success) { accessForm.querySelector('.k-error').textContent = result.message || t('failed'); return; }
        view.close(); toast(t('accessSaved'), t('accessSavedHelp')); show('admins');
      };
      section(t('access'), '').append(accessForm);
    } else {
      section(t('access'), `<p class="k-muted">${safe(t('superAccessHelp'))}</p>`);
    }

    const networkForm = el(`<form class="k-stack" novalidate><div><label class="form-label" for="k-admin-networks">${safe(t('allowedNetworks'))} <span class="k-muted">${safe(t('optional'))}</span></label>
      <textarea class="form-control" id="k-admin-networks" name="networks" rows="2" maxlength="1000" spellcheck="false">${safe(admin.allowed_networks || '')}</textarea><p class="k-muted">${safe(t('networksHelp'))}</p></div>
      <p class="k-error" role="alert"></p><div class="k-actions"><button class="btn btn-secondary" type="submit">${safe(t('saveNetworks'))}</button></div></form>`);
    networkForm.onsubmit = async event => {
      event.preventDefault();
      const result = await api(`/api/admin/admins/${admin.id}/networks`, {method: 'PUT', body: JSON.stringify({networks: networkForm.networks.value})});
      if (!result.success) { networkForm.querySelector('.k-error').textContent = result.message || t('failed'); return; }
      toast(t('networksSaved'));
    };
    section(t('networks'), '').append(networkForm);

    const twoFactor = section(t('twoFactor'), `<div class="k-row"><p>${Number(admin.two_factor) ? badge(t('on'), 'success') : badge(t('notSetUp'), 'warning')} <span class="k-muted">${safe(Number(admin.two_factor) ? t('twoFactorOnHelp') : t('twoFactorPendingHelp'))}</span></p>
      ${!self && Number(admin.two_factor) ? `<button type="button" class="btn btn-secondary" data-reset>${safe(t('resetAuthenticator'))}</button>` : ''}</div>`);
    twoFactor.querySelector('[data-reset]')?.addEventListener('click', () => context.openConfirmation({
      title: t('resetTitle', {name: admin.first_name}), message: t('resetMessage'), submitLabel: t('resetAuthenticator'),
      extra: `<label class="form-label" for="k-reset-reason">${safe(t('reason'))}</label><input class="form-control" id="k-reset-reason" maxlength="300" placeholder="${safe(t('reasonExample'))}">`,
      onConfirm: async () => {
        const result = await api(`/api/admin/admins/${admin.id}/two-factor/reset`, {method: 'POST', body: JSON.stringify({reason: document.getElementById('k-reset-reason')?.value || ''})});
        if (!result.success) throw new Error(result.message || t('failed'));
        view.close(); toast(t('resetDone')); show('admins');
      },
    }));

    const activeSessions = sessions.success ? sessions.sessions : [];
    const sessionNode = section(t('devices'), activeSessions.length
      ? `<ul class="k-list">${activeSessions.map(item => `<li><div><strong>${safe(item.device)}</strong><p class="k-muted">${safe(t('lastActive', {time: formatDate(item.lastSeenAt)}))}</p></div></li>`).join('')}</ul>${self ? '' : `<div class="k-actions is-start"><button type="button" class="btn btn-secondary" data-end>${safe(t('signOutEverywhere'))}</button></div>`}`
      : `<p class="k-muted">${safe(t('noDevices'))}</p>`);
    sessionNode.querySelector('[data-end]')?.addEventListener('click', async () => {
      const result = await api(`/api/admin/admins/${admin.id}/sessions/revoke`, {method: 'POST', body: '{}'});
      if (!result.success) return toast(t('failed'), result.message, 'error');
      view.close(); toast(t('everywhereSignedOut', {count: result.revoked})); show('admins');
    });

    if (!self && !Number(admin.is_bootstrap)) {
      const disable = admin.status === 'active';
      const statusNode = section(t('status'), `<div class="k-row"><p class="k-muted">${safe(disable ? t('disableHelp') : t('enableHelp'))}</p><button type="button" class="btn ${disable ? 'btn-danger' : 'btn-secondary'}" data-status>${safe(disable ? t('disableAdmin') : t('enableAdmin'))}</button></div>`);
      statusNode.querySelector('[data-status]').onclick = () => context.openConfirmation({
        title: disable ? t('disableTitle', {name: admin.first_name}) : t('enableTitle', {name: admin.first_name}),
        message: disable ? t('disableMessage') : t('enableMessage'), submitLabel: disable ? t('disableAdmin') : t('enableAdmin'), type: disable ? undefined : 'standard',
        onConfirm: async () => {
          const result = await api(`/api/admin/admins/${admin.id}/status`, {method: 'PATCH', body: JSON.stringify({status: disable ? 'disabled' : 'active'})});
          if (!result.success) throw new Error(result.message || t('failed'));
          view.close(); toast(disable ? t('adminDisabled') : t('adminEnabled')); show('admins');
        },
      });
    }
    const view = sheet(`${admin.first_name} ${admin.last_name}`, panel, {wide: delegated});
  }

  return {views: {admins, roles}, enrol, security, stepUp, sheet};
};
