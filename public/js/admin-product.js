/* Admin v3 phase A8: product controls — features and downtime, maintenance, AI settings, Mochi settings, templates. */
window.ReGenAdminProduct = context => {
  const {root, api, safe, formatDate, toast, sheet} = context;
  const t = (key, values = {}) => Object.entries(values).reduce(
    (text, [name, value]) => text.replaceAll('{' + name + '}', String(value)),
    ReGenText.get('prod.' + key, key));
  const number = value => new Intl.NumberFormat(ReGenText.locale).format(Number(value || 0));
  const badge = (label, tone) => `<span class="badge k-badge is-${tone}">${safe(label)}</span>`;
  const localInput = value => value ? new Date(value.replace(' ', 'T') + 'Z').toLocaleString('sv-SE', {timeZone: 'Asia/Kuala_Lumpur'}).slice(0, 16).replace(' ', 'T') : '';
  const fromLocal = value => value ? new Date(value + ':00+08:00').toISOString() : null;
  const labelTables = (scope = root) => scope.querySelectorAll('.k-table').forEach(table => {
    const headers = [...table.tHead.rows[0].cells].map(cell => cell.textContent.trim());
    for (const row of table.tBodies[0].rows) [...row.cells].forEach((cell, index) => {
      cell.dataset.label = headers[index] || '';
      if (index && !cell.classList.contains('k-cell-actions') && cell.childNodes.length > 1) { const wrap = document.createElement('div'); wrap.append(...cell.childNodes); cell.append(wrap); }
    });
  });
  const switchRow = (name, label, help, on, disabled = false) => `<label class="form-check form-switch k-check"><input class="form-check-input" type="checkbox" role="switch" name="${name}"${on ? ' checked' : ''}${disabled ? ' disabled' : ''}> <span><strong>${safe(label)}</strong>${help ? `<span class="k-muted d-block">${safe(help)}</span>` : ''}</span></label>`;
  const readOnly = (form, can) => { if (!can) { form.querySelectorAll('input,select,textarea').forEach(input => { input.disabled = true; }); form.querySelectorAll('[type=submit]').forEach(b => { b.hidden = true; }); } };

  /* ---------- Features and downtime ---------- */
  const AREAS = {documents: ['resume_create', 'resume_editor', 'templates', 'cover_letters', 'pdf_download', 'document_preview', 'photo_upload', 'resume_rename', 'document_settings'],
    ai: ['ai_assist', 'ai_refine', 'ai_review', 'ai_cover_letter'], account: ['registration', 'google_login', 'profile_edit', 'profile_email', 'profile_password', 'session_controls', 'self_delete', 'support', 'feedback']};
  const areaOf = key => Object.keys(AREAS).find(area => AREAS[area].includes(key)) || 'documents';
  const featureState = f => f.policyBlocked ? 'policy' : !f.visible ? 'hidden' : !f.enabled ? 'paused' : f.inDowntime ? 'downtime' : 'available';
  const stateTones = {available: 'success', paused: 'danger', hidden: 'neutral', downtime: 'warning', policy: 'neutral'};
  let featureSearch = '', featureArea = 'all';
  async function features() {
    const data = await api('/api/admin/features');
    if (context.active() !== 'features') return;
    if (!data.success) return context.fail(data.message);
    const list = Object.values(data.features);
    root.innerHTML = `
      <div class="k-toolbar"><div class="k-segmented" role="group" aria-label="${safe(t('area'))}">${['all', 'documents', 'ai', 'account'].map(a => `<button type="button" data-area="${a}" aria-pressed="${featureArea === a}">${safe(t('area_' + a))}</button>`).join('')}</div>
        <div class="k-grow k-search-field"><label class="visually-hidden" for="k-f-search">${safe(t('findFeature'))}</label><input class="form-control" id="k-f-search" type="search" placeholder="${safe(t('findFeature'))}" value="${safe(featureSearch)}"></div></div>
      <p class="k-muted k-result-count" role="status" data-count></p>
      <section class="card custom-card"><div class="table-responsive"><table class="table k-table"><thead><tr><th scope="col">${safe(t('feature'))}</th><th scope="col">${safe(t('state'))}</th><th scope="col">${safe(t('downtime'))}</th><th scope="col"><span class="visually-hidden">${safe(t('actions'))}</span></th></tr></thead><tbody>
        ${list.map(f => { const state = featureState(f); return `<tr data-feature="${safe(f.key)}" data-area="${areaOf(f.key)}"><td><strong>${safe(f.name)}</strong><p class="k-muted">${safe(t('area_' + areaOf(f.key)))}</p></td>
          <td>${badge(t('state_' + state), stateTones[state])}${state === 'policy' ? `<p class="k-muted">${safe(t('policyHelp_' + (f.key.startsWith('ai_') ? 'ai' : 'other')))}</p>` : ''}</td>
          <td>${f.inDowntime ? `<span>${safe(f.downtime.endsAt ? t('untilDate', {date: formatDate(f.downtime.endsAt)}) : t('untilEnded'))}</span>` : f.nextDowntime ? `<span>${safe(t('fromDate', {date: formatDate(f.nextDowntime.startsAt)}))}</span>${f.scheduledCount > 1 ? `<p class="k-muted">${safe(t('moreScheduled', {count: f.scheduledCount - 1}))}</p>` : ''}` : '<span class="k-muted">—</span>'}</td>
          <td class="k-cell-actions"><button type="button" class="btn btn-secondary btn-sm" data-manage="${safe(f.key)}">${safe(context.can('features.manage') ? t('manage') : t('view'))}</button></td></tr>`; }).join('')}
      </tbody></table></div></section>`;
    labelTables();
    const filter = () => {
      let shown = 0;
      root.querySelectorAll('tr[data-feature]').forEach(row => {
        const match = (featureArea === 'all' || row.dataset.area === featureArea) && row.textContent.toLowerCase().includes(featureSearch.toLowerCase());
        row.hidden = !match; if (match) shown++;
      });
      root.querySelector('[data-count]').textContent = t('countShown', {count: shown, available: list.filter(f => f.available).length, total: list.length});
    };
    root.querySelectorAll('[data-area]').forEach(button => { if (button.tagName === 'BUTTON') button.onclick = () => { featureArea = button.dataset.area; root.querySelectorAll('button[data-area]').forEach(b => b.setAttribute('aria-pressed', String(b === button))); filter(); }; });
    root.querySelector('#k-f-search').oninput = event => { featureSearch = event.target.value; filter(); };
    root.querySelectorAll('[data-manage]').forEach(button => button.onclick = () => featureEditor(data.features[button.dataset.manage], data.features));
    filter();
    context.stamp();
  }

  function featureEditor(feature, all) {
    const manage = context.can('features.manage');
    const name = key => all[key]?.name || key;
    const dependents = Object.values(all).filter(f => (f.needs || []).includes(feature.key)).map(f => f.name);
    const form = document.createElement('form');
    form.className = 'k-stack'; form.noValidate = true;
    form.innerHTML = `
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('availability'))}</h3>
        ${feature.policyBlocked ? `<p class="k-callout is-warning">${safe(t('policyHelp_' + (feature.key.startsWith('ai_') ? 'ai' : 'other')))}</p>` : ''}
        ${switchRow('enabled', t('enabled'), t('enabledHelp'), feature.enabled)}
        ${switchRow('visible', t('visible'), t('visibleHelp'), feature.visible)}
        <p class="k-callout is-warning" data-dependents hidden>${safe(t('alsoStops', {names: dependents.join(', ')}))}</p>
        ${(feature.needs || []).some(k => !all[k]?.available) ? `<p class="k-callout is-info">${safe(t('needsOff', {names: feature.needs.filter(k => !all[k]?.available).map(name).join(', ')}))}</p>` : ''}</section>
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('messageTitle'))}</h3><p class="k-muted">${safe(t('messageHelp'))}</p>
        <div class="k-grid-2"><div><label class="form-label" for="k-f-msg">${safe(t('english'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-f-msg" name="message" maxlength="300" lang="en" value="${safe(feature.message)}"></div>
        <div><label class="form-label" for="k-f-msg-ms">${safe(t('malay'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-f-msg-ms" name="messageMs" maxlength="300" lang="ms" value="${safe(feature.messageMs || '')}"></div></div>
        <div class="k-user-preview" aria-label="${safe(t('userPreview'))}"><p class="form-label">${safe(t('userPreview'))}</p><div class="k-user-preview-card"><strong data-preview-title></strong><p data-preview-message></p></div></div></section>
      <p class="k-error" role="alert"></p>
      ${manage ? `<div class="k-actions"><button class="btn btn-primary" type="submit">${safe(t('saveAvailability'))}</button></div>` : ''}`;
    const downtime = document.createElement('section');
    downtime.className = 'k-section k-stack';
    downtime.innerHTML = `<h3 class="k-subtitle">${safe(t('downtime'))}</h3><p class="k-muted">${safe(t('downtimeHelp'))}</p><div data-windows><p class="k-muted">${safe(t('loading'))}</p></div>
      ${manage ? `<details class="k-details"><summary>${safe(t('scheduleDowntime'))}</summary><form class="k-stack mt-3" data-new-window novalidate>
        <div class="k-grid-2"><div><label class="form-label" for="k-d-start">${safe(t('starts'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-d-start" name="startsAt" type="datetime-local"><p class="k-muted">${safe(t('startsHelp'))}</p></div>
        <div><label class="form-label" for="k-d-end">${safe(t('ends'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-d-end" name="endsAt" type="datetime-local"><p class="k-muted">${safe(t('endsHelp'))}</p></div></div>
        <div class="k-grid-2"><div><label class="form-label" for="k-d-msg">${safe(t('downtimeMessage'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-d-msg" name="message" maxlength="300" lang="en"></div>
        <div><label class="form-label" for="k-d-msg-ms">${safe(t('downtimeMessageMs'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-d-msg-ms" name="messageMs" maxlength="300" lang="ms"></div></div>
        <p class="k-muted">${safe(t('malaysiaTime'))}</p><p class="k-error" role="alert"></p>
        <div class="k-actions is-start"><button class="btn btn-secondary" type="submit">${safe(t('addDowntime'))}</button></div></form></details>` : ''}`;
    const wrapper = document.createElement('div');
    wrapper.className = 'k-stack';
    wrapper.append(form, downtime);
    const view = sheet(feature.name, wrapper, {wide: true});
    readOnly(form, manage);
    const sync = () => {
      const turningOff = !form.enabled.checked || !form.visible.checked;
      form.querySelector('[data-dependents]').hidden = !(turningOff && dependents.length);
      form.querySelector('[data-preview-title]').textContent = t('unavailableTitle');
      form.querySelector('[data-preview-message]').textContent = form.message.value.trim() || t('defaultMessage', {name: feature.name});
    };
    form.addEventListener('input', sync); form.addEventListener('change', sync); sync();
    form.onsubmit = event => {
      event.preventDefault();
      const body = {enabled: form.enabled.checked, visible: form.visible.checked, message: form.message.value, messageMs: form.messageMs.value, version: feature.version};
      const off = !body.enabled || !body.visible;
      const save = async () => {
        const result = await api('/api/admin/features/' + feature.key, {method: 'PUT', body: JSON.stringify(body)});
        if (!result.success) throw new Error(result.message || t('failed'));
        view.close(); toast(t('featureSaved')); features();
      };
      if (!off || (feature.enabled === body.enabled && feature.visible === body.visible)) return save().catch(error => { form.querySelector('.k-error').textContent = error.message; });
      context.openConfirmation({title: t('turnOffTitle', {name: feature.name}), message: t('turnOffMessage') + (dependents.length ? ' ' + t('alsoStops', {names: dependents.join(', ')}) : ''), submitLabel: t('turnOff'), type: 'danger', onConfirm: save});
    };
    const windows = async () => {
      const host = downtime.querySelector('[data-windows]');
      const data = await api(`/api/admin/features/${feature.key}/downtimes`);
      if (!host.isConnected) return;
      if (!data.success) { host.innerHTML = `<p class="k-error">${safe(data.message)}</p>`; return; }
      const row = w => `<li><div><strong>${safe(formatDate(w.startsAt))} – ${safe(w.endsAt ? formatDate(w.endsAt) : t('untilEnded'))}</strong> ${badge(t('window_' + w.state), {active: 'warning', scheduled: 'info', ended: 'neutral', cancelled: 'neutral'}[w.state])}<p class="k-muted">${safe([w.message, w.createdBy].filter(Boolean).join(' · ') || t('defaultMessageShort'))}</p></div>
        ${manage && ['active', 'scheduled'].includes(w.state) ? `<button type="button" class="btn btn-secondary btn-sm" data-end="${w.id}" data-state="${w.state}">${safe(w.state === 'active' ? t('endNow') : t('cancelWindow'))}</button>` : ''}</li>`;
      host.innerHTML = (data.current.length ? `<ul class="k-list">${data.current.map(row).join('')}</ul>` : `<p class="k-muted">${safe(t('noDowntime'))}</p>`)
        + (data.past.length ? `<details class="k-details mt-3"><summary>${safe(t('pastDowntime', {count: data.past.length}))}</summary><ul class="k-list">${data.past.map(row).join('')}</ul></details>` : '');
      host.querySelectorAll('[data-end]').forEach(button => button.onclick = () => context.openConfirmation({
        title: button.dataset.state === 'active' ? t('endTitle') : t('cancelTitle'), message: button.dataset.state === 'active' ? t('endMessage', {name: feature.name}) : t('cancelMessage'),
        submitLabel: button.dataset.state === 'active' ? t('endNow') : t('cancelWindow'), type: 'standard',
        onConfirm: async () => {
          const result = await api(`/api/admin/features/downtimes/${button.dataset.end}/end`, {method: 'POST', body: '{}'});
          if (!result.success) throw new Error(result.message || t('failed'));
          toast(result.result === 'ended' ? t('downtimeEnded') : t('downtimeCancelled')); windows(); features();
        }}));
    };
    const add = downtime.querySelector('[data-new-window]');
    if (add) add.onsubmit = async event => {
      event.preventDefault();
      const error = add.querySelector('.k-error'); error.textContent = '';
      if (add.endsAt.value && add.startsAt.value && add.endsAt.value <= add.startsAt.value) { error.textContent = t('endAfterStart'); return; }
      const body = {startsAt: fromLocal(add.startsAt.value), endsAt: fromLocal(add.endsAt.value), message: add.message.value, messageMs: add.messageMs.value};
      const result = await api(`/api/admin/features/${feature.key}/downtimes`, {method: 'POST', body: JSON.stringify(body)});
      if (!result.success) { error.textContent = result.message || t('failed'); return; }
      add.reset(); add.closest('details').open = false;
      toast(body.startsAt ? t('downtimeScheduled') : t('downtimeStarted')); windows(); features();
    };
    windows();
  }

  /* ---------- Maintenance ---------- */
  const maintenanceTones = {off: 'success', completed: 'success', scheduled: 'info', active: 'warning'};
  async function maintenance() {
    const response = await api('/api/admin/maintenance');
    if (context.active() !== 'maintenance') return;
    if (!response.success) return context.fail(response.message);
    const m = response.maintenance;
    const manage = context.can('system.manage');
    const mode = m.state === 'completed' ? 'off' : m.mode;
    root.innerHTML = `
      <section class="card custom-card"><div class="card-body k-row"><div><div class="k-row is-start">${badge(t('mstate_' + m.state), maintenanceTones[m.state])}<h2 class="k-subtitle mb-0">${safe(t('mtitle_' + m.state))}</h2></div>
        <p class="k-muted">${safe(m.state === 'scheduled' ? t('mbegins', {date: formatDate(m.startsAt)}) : m.state === 'active' ? (m.endsAt ? t('mendsAt', {date: formatDate(m.endsAt)}) : t('mactiveHelp')) : t('mopenHelp'))}</p></div>
        ${manage && ['active', 'scheduled'].includes(m.state) ? `<button type="button" class="btn btn-primary" data-restore>${safe(m.state === 'active' ? t('restoreNow') : t('cancelScheduled'))}</button>` : ''}</div></section>
      <form class="k-email-editor k-maintenance" novalidate>
        <div class="k-stack">
          <section class="card custom-card"><div class="card-body k-stack"><h3 class="k-subtitle">${safe(t('whenTitle'))}</h3>
            <fieldset class="k-stack"><legend class="visually-hidden">${safe(t('whenTitle'))}</legend>${['off', 'immediate', 'scheduled'].map(v => `<label class="form-check k-check"><input class="form-check-input" type="radio" name="mode" value="${v}"${mode === v ? ' checked' : ''}> <span><strong>${safe(t('mode_' + v))}</strong><span class="k-muted d-block">${safe(t('modeHelp_' + v))}</span></span></label>`).join('')}</fieldset>
            <div data-timing class="k-stack">
              <div data-start><label class="form-label" for="k-m-start">${safe(t('starts'))}</label><input class="form-control" id="k-m-start" name="startsAt" type="datetime-local" value="${localInput(m.startsAt)}"></div>
              ${switchRow('autoEnd', t('autoEnd'), t('autoEndHelp'), Boolean(m.endsAt) && new Date(m.endsAt.replace(' ', 'T') + 'Z') > new Date())}
              <div data-end class="k-stack"><div><label class="form-label" for="k-m-end">${safe(t('ends'))}</label><input class="form-control" id="k-m-end" name="endsAt" type="datetime-local" value="${localInput(m.endsAt)}"></div>
                <div class="k-chips" role="group" aria-label="${safe(t('quickDuration'))}">${[30, 60, 120, 240].map(min => `<button type="button" class="btn btn-secondary btn-sm" data-duration="${min}">${safe(t('duration_' + min))}</button>`).join('')}</div></div>
              ${switchRow('showEstimate', t('showEstimate'), t('showEstimateHelp'), Boolean(m.estimatedAt))}
              <div data-estimate><label class="form-label" for="k-m-est">${safe(t('estimatedReturn'))}</label><input class="form-control" id="k-m-est" name="estimatedAt" type="datetime-local" value="${localInput(m.estimatedAt)}"></div>
              <p class="k-muted">${safe(t('malaysiaTime'))}</p></div></div></section>
          <section class="card custom-card"><div class="card-body k-stack"><h3 class="k-subtitle">${safe(t('pageWording'))}</h3>
            <div><label class="form-label" for="k-m-title">${safe(t('pageTitle'))}</label><input class="form-control" id="k-m-title" name="title" minlength="3" maxlength="120" required lang="en" value="${safe(m.title)}"></div>
            <div><label class="form-label" for="k-m-msg">${safe(t('pageMessage'))}</label><textarea class="form-control" id="k-m-msg" name="message" rows="4" minlength="10" maxlength="2000" required lang="en">${safe(m.message)}</textarea></div>
            <details class="k-details"${m.titleMs ? ' open' : ''}><summary>${safe(t('malayVersion'))}</summary><div class="k-stack mt-3"><p class="k-muted">${safe(t('malayVersionHelp'))}</p>
              <div><label class="form-label" for="k-m-title-ms">${safe(t('pageTitle'))}</label><input class="form-control" id="k-m-title-ms" name="titleMs" maxlength="120" lang="ms" value="${safe(m.titleMs || '')}"></div>
              <div><label class="form-label" for="k-m-msg-ms">${safe(t('pageMessage'))}</label><textarea class="form-control" id="k-m-msg-ms" name="messageMs" rows="4" maxlength="2000" lang="ms">${safe(m.messageMs || '')}</textarea></div></div></details>
          </div></section>
          <p class="k-error" role="alert"></p>
          <div class="k-row"><p class="k-muted" data-summary aria-live="polite"></p>${manage ? `<button class="btn btn-primary" type="submit">${safe(t('applyMaintenance'))}</button>` : ''}</div>
        </div>
        <aside class="k-email-preview"><div class="k-row"><p class="form-label">${safe(t('userPreview'))}</p><div class="k-segmented" role="group" aria-label="${safe(t('previewLanguage'))}"><button type="button" data-lang="en" aria-pressed="true">${safe(t('english'))}</button><button type="button" data-lang="ms" aria-pressed="false">${safe(t('malay'))}</button></div></div>
          <div class="k-maintenance-preview"><span class="k-maintenance-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span><h2 data-p-title></h2><p data-p-message></p><small data-p-estimate></small></div>
          <a class="btn btn-secondary" data-full-preview href="/api/admin/maintenance/preview" target="_blank" rel="noopener">${safe(t('openFullPreview'))}</a><p class="k-muted">${safe(t('fullPreviewHelp'))}</p></aside>
      </form>`;
    const form = root.querySelector('form');
    let previewLang = 'en';
    const refresh = () => {
      const value = form.mode.value, paused = value !== 'off';
      form.querySelector('[data-timing]').hidden = !paused;
      form.querySelector('[data-start]').hidden = value !== 'scheduled';
      form.querySelector('[data-end]').hidden = !form.autoEnd.checked;
      form.querySelector('[data-estimate]').hidden = !form.showEstimate.checked;
      const ms = previewLang === 'ms' && form.titleMs.value.trim() && form.messageMs.value.trim();
      form.querySelector('[data-p-title]').textContent = ms ? form.titleMs.value : form.title.value;
      form.querySelector('[data-p-message]').textContent = ms ? form.messageMs.value : form.message.value;
      const est = form.showEstimate.checked ? form.estimatedAt.value : form.autoEnd.checked ? form.endsAt.value : '';
      form.querySelector('[data-p-estimate]').textContent = est ? t(previewLang === 'ms' ? 'returnMs' : 'returnEn', {date: formatDate(new Date(est + ':00+08:00').toISOString().slice(0, 19).replace('T', ' '))}) : '';
      form.querySelector('[data-full-preview]').href = '/api/admin/maintenance/preview' + (previewLang === 'ms' ? '?lang=ms' : '?lang=en');
      form.querySelector('[data-summary]').textContent = t(value === 'off' ? 'summaryOff' : value === 'scheduled' ? 'summaryScheduled' : form.autoEnd.checked ? 'summaryAuto' : 'summaryManual');
    };
    form.addEventListener('input', refresh); form.addEventListener('change', refresh);
    form.querySelectorAll('[data-lang]').forEach(button => button.onclick = () => { previewLang = button.dataset.lang; form.querySelectorAll('[data-lang]').forEach(b => b.setAttribute('aria-pressed', String(b === button))); refresh(); });
    form.querySelectorAll('[data-duration]').forEach(button => button.onclick = () => {
      const start = form.mode.value === 'scheduled' && form.startsAt.value ? new Date(form.startsAt.value + ':00+08:00') : new Date();
      form.endsAt.value = new Date(start.getTime() + Number(button.dataset.duration) * 60000).toLocaleString('sv-SE', {timeZone: 'Asia/Kuala_Lumpur'}).slice(0, 16).replace(' ', 'T');
      form.autoEnd.checked = true; form.dataset.liveDirty = 'true'; refresh();
    });
    const submit = body => context.openConfirmation({
      title: t(body.mode === 'off' ? 'confirmOff' : body.mode === 'scheduled' ? 'confirmScheduled' : 'confirmNow'), message: t(body.mode === 'off' ? 'summaryOff' : body.mode === 'scheduled' ? 'summaryScheduled' : body.endsAt ? 'summaryAuto' : 'summaryManual'),
      submitLabel: t('applyMaintenance'), type: body.mode === 'off' ? 'standard' : 'danger',
      onConfirm: async () => {
        const result = await api('/api/admin/maintenance', {method: 'PUT', body: JSON.stringify(body)});
        if (!result.success) throw new Error(result.message || t('failed'));
        delete form.dataset.liveDirty; toast(t('maintenanceSaved')); maintenance();
      }});
    form.onsubmit = event => {
      event.preventDefault();
      const error = form.querySelector('.k-error'); error.textContent = '';
      if (!form.checkValidity()) return form.reportValidity();
      const value = form.mode.value;
      if ((form.titleMs.value.trim() === '') !== (form.messageMs.value.trim() === '')) { error.textContent = t('malayBoth'); return; }
      if (value === 'scheduled' && !form.startsAt.value) { error.textContent = t('chooseStart'); form.startsAt.focus(); return; }
      if (value !== 'off' && form.autoEnd.checked && !form.endsAt.value) { error.textContent = t('chooseEnd'); form.endsAt.focus(); return; }
      submit({mode: value, title: form.title.value, message: form.message.value, titleMs: form.titleMs.value, messageMs: form.messageMs.value,
        startsAt: value === 'scheduled' ? fromLocal(form.startsAt.value) : null, endsAt: value !== 'off' && form.autoEnd.checked ? fromLocal(form.endsAt.value) : null,
        estimatedAt: value !== 'off' && form.showEstimate.checked ? fromLocal(form.estimatedAt.value) : null, version: m.version});
    };
    root.querySelector('[data-restore]')?.addEventListener('click', () => submit({mode: 'off', title: m.title, message: m.message, titleMs: m.titleMs || '', messageMs: m.messageMs || '', startsAt: null, endsAt: null, estimatedAt: null, version: m.version}));
    readOnly(form, manage);
    refresh();
    context.stamp();
  }
  window.addEventListener('regen:maintenance', () => { const form = root.querySelector('form.k-maintenance'); if (context.active() === 'maintenance' && form && !form.dataset.liveDirty) maintenance(); });

  /* ---------- AI settings ---------- */
  async function ai() {
    const response = await api('/api/admin/settings/ai');
    if (context.active() !== 'ai') return;
    if (!response.success) return context.fail(response.message);
    const s = response.settings || {};
    const manage = context.can('ai.manage');
    root.innerHTML = `
      <form class="k-stack k-narrow" novalidate>
        <section class="card custom-card"><div class="card-body k-stack"><div class="k-row"><h2 class="k-subtitle mb-0">${safe(t('aiTools'))}</h2>${badge(s.aiEnabled ? t('on') : t('off'), s.aiEnabled ? 'success' : 'danger')}</div>
          ${switchRow('aiEnabled', t('aiEnabled'), t('aiEnabledHelp'), s.aiEnabled)}
          <p class="k-callout is-warning" data-ai-off hidden>${safe(t('aiOffWarning'))}</p></div></section>
        <section class="card custom-card"><div class="card-body k-stack"><h2 class="k-subtitle">${safe(t('allowance'))}</h2><p class="k-muted">${safe(t('allowanceHelp'))}</p>
          <div class="k-grid-2"><div><label class="form-label" for="k-ai-limit">${safe(t('defaultCoin'))}</label><input class="form-control" id="k-ai-limit" name="aiDefaultLimit" type="number" inputmode="numeric" min="1" max="1000" step="1" required value="${Number(s.aiDefaultLimit || 10)}"></div>
          <div><label class="form-label" for="k-ai-hours">${safe(t('renewalHours'))}</label><input class="form-control" id="k-ai-hours" name="aiRenewalHours" type="number" inputmode="numeric" min="1" max="720" step="1" required value="${Number(s.aiRenewalHours || 24)}"></div></div>
          ${switchRow('aiRenewable', t('renewable'), t('renewableHelp'), s.aiRenewable !== false)}
          <p class="k-callout is-info" data-policy aria-live="polite"></p></div></section>
        <p class="k-error" role="alert"></p>
        ${manage ? `<div class="k-actions"><button class="btn btn-primary" type="submit">${safe(t('saveAi'))}</button></div>` : ''}
        <section class="card custom-card"><div class="card-body k-stack"><h2 class="k-subtitle">${safe(t('elsewhere'))}</h2>
          <ul class="k-list">${[['users', 'perAccount'], ['featureprices', 'perAction'], ['features', 'perTool']].map(([v, k]) => `<li><div><strong>${safe(t(k))}</strong><p class="k-muted">${safe(t(k + 'Help'))}</p></div><a class="btn btn-secondary btn-sm" href="/admin/${v}" data-go="${v}">${safe(t('open'))}</a></li>`).join('')}</ul>
          <p class="k-muted">${safe(t('providerHelp'))}</p></div></section>
      </form>`;
    const form = root.querySelector('form');
    const refresh = () => {
      form.aiRenewalHours.disabled = !form.aiRenewable.checked || !manage;
      form.querySelector('[data-ai-off]').hidden = form.aiEnabled.checked || !s.aiEnabled;
      const valid = form.aiDefaultLimit.validity.valid && (!form.aiRenewable.checked || form.aiRenewalHours.validity.valid);
      form.querySelector('[data-policy]').textContent = !form.aiEnabled.checked ? t('policyOff') : !valid ? t('policyInvalid')
        : form.aiRenewable.checked ? t('policyRenew', {coin: form.aiDefaultLimit.value, hours: form.aiRenewalHours.value}) : t('policyFixed', {coin: form.aiDefaultLimit.value});
    };
    form.addEventListener('input', refresh); form.addEventListener('change', refresh);
    form.querySelectorAll('[data-go]').forEach(link => link.onclick = event => { if (event.button || event.metaKey || event.ctrlKey) return; event.preventDefault(); context.show(link.dataset.go, true); });
    const save = async body => {
      const result = await api('/api/admin/settings/ai', {method: 'PUT', body: JSON.stringify(body)});
      if (!result.success) throw new Error(result.message || t('failed'));
      delete form.dataset.liveDirty; toast(t('aiSaved')); ai();
    };
    form.onsubmit = event => {
      event.preventDefault();
      const error = form.querySelector('.k-error'); error.textContent = '';
      if (!form.checkValidity()) return form.reportValidity();
      const body = {aiEnabled: form.aiEnabled.checked, aiRenewable: form.aiRenewable.checked, aiDefaultLimit: Number(form.aiDefaultLimit.value), aiRenewalHours: Number(form.aiRenewalHours.value), aiCosts: s.aiCosts || {assist: 1, refine: 1, cover_letter: 1, review: 1}};
      if (s.aiEnabled && !body.aiEnabled) return context.openConfirmation({title: t('aiOffTitle'), message: t('aiOffWarning'), submitLabel: t('turnAiOff'), type: 'danger', onConfirm: () => save(body)});
      save(body).catch(e => { error.textContent = e.message; });
    };
    readOnly(form, manage);
    refresh();
    context.stamp();
  }

  /* ---------- Mochi settings ---------- */
  async function mochi() {
    const response = await api('/api/admin/settings/mochi');
    if (context.active() !== 'mochi') return;
    if (!response.success) return context.fail(response.message);
    const m = response.mochi;
    const manage = context.can('system.manage');
    const used = Number(response.usedToday || 0), budget = Number(m.dailyBudget ?? 500);
    root.innerHTML = `
      <section class="card custom-card"><div class="card-body k-row"><div class="k-row is-start"><img src="/img/mochi-coach.webp" width="56" height="56" alt=""><div><h2 class="k-subtitle mb-0">${safe(t('mochiTitle'))}</h2><p class="k-muted">${safe(response.available ? t('mochiAvailable') : t('mochiUnavailable'))} · ${safe(m.enabled && m.preview ? t('onLanding') : t('notOnLanding'))}</p></div></div>
        <div class="k-usage"><p class="k-muted">${safe(budget === 0 ? t('aiPaused') : t('usedToday', {used: number(used), budget: number(budget)}))}</p><meter min="0" max="${Math.max(1, budget)}" value="${Math.min(used, Math.max(1, budget))}" aria-label="${safe(t('budgetUsed'))}"></meter></div></div></section>
      <form class="k-stack" novalidate>
        <div class="k-split">
          <section class="card custom-card"><div class="card-body k-stack"><h3 class="k-subtitle">${safe(t('availability'))}</h3>
            ${switchRow('enabled', t('mochiEnabled'), t('mochiEnabledHelp'), m.enabled !== false)}
            ${switchRow('preview', t('mochiLanding'), t('mochiLandingHelp'), m.preview !== false)}
            <div class="k-grid-2"><div><label class="form-label" for="k-mo-start">${safe(t('from'))}</label><input class="form-control" id="k-mo-start" name="start" type="time" value="${safe(m.start || '')}"></div>
            <div><label class="form-label" for="k-mo-end">${safe(t('until'))}</label><input class="form-control" id="k-mo-end" name="end" type="time" value="${safe(m.end || '')}"></div></div>
            <p class="k-muted">${safe(t('hoursHelp'))}</p>
            <a class="k-link" href="${safe(response.landingPreviewUrl)}" target="_blank" rel="noopener">${safe(t('openLanding'))}</a></div></section>
          <section class="card custom-card"><div class="card-body k-stack"><h3 class="k-subtitle">${safe(t('play'))}</h3>
            ${switchRow('autoplay', t('autoplay'), t('autoplayHelp'), m.autoplay !== false)}
            ${switchRow('naps', t('naps'), t('napsHelp'), m.naps !== false)}
            ${switchRow('editorReactions', t('reactions'), t('reactionsHelp'), m.editorReactions !== false)}
            ${switchRow('sound', t('sound'), t('soundHelp'), m.sound !== false)}
            <div class="k-grid-2"><div><label class="form-label" for="k-mo-pace">${safe(t('pace'))}</label><select class="form-select" id="k-mo-pace" name="pace">${['calm', 'balanced', 'playful'].map(p => `<option value="${p}"${(m.pace || 'balanced') === p ? ' selected' : ''}>${safe(t('pace_' + p))}</option>`).join('')}</select></div>
            <div><label class="form-label" for="k-mo-health">${safe(t('health'))}</label><input class="form-control" id="k-mo-health" name="health" type="number" inputmode="numeric" min="0" max="100" step="1" required value="${Number(m.health)}"><p class="k-muted">${safe(t('healthHelp'))}</p></div></div></div></section>
        </div>
        <section class="card custom-card"><div class="card-body k-stack"><h3 class="k-subtitle">${safe(t('aiSpending'))}</h3><p class="k-muted">${safe(t('aiSpendingHelp'))}</p>
          <div class="k-grid-3"><div><label class="form-label" for="k-mo-budget">${safe(t('dailyBudget'))}</label><input class="form-control" id="k-mo-budget" name="dailyBudget" type="number" inputmode="numeric" min="0" max="100000" step="1" required value="${budget}"><p class="k-muted">${safe(t('dailyBudgetHelp'))}</p></div>
          <div><label class="form-label" for="k-mo-tokens">${safe(t('perAccountDaily'))}</label><input class="form-control" id="k-mo-tokens" name="dailyTokens" type="number" inputmode="numeric" min="0" max="1000" step="1" required value="${Number(m.dailyTokens)}"><p class="k-muted">${safe(t('perAccountDailyHelp'))}</p></div>
          <div><label class="form-label" for="k-mo-feedback">${safe(t('feedbackSeconds'))}</label><input class="form-control" id="k-mo-feedback" name="feedbackSeconds" type="number" inputmode="numeric" min="45" max="600" step="1" required value="${Number(m.feedbackSeconds ?? 90)}"></div></div>
          ${switchRow('liveFeedback', t('liveFeedback'), t('liveFeedbackHelp'), m.liveFeedback !== false)}</div></section>
        <p class="k-error" role="alert"></p>
        ${manage ? `<div class="k-actions"><button class="btn btn-primary" type="submit">${safe(t('saveMochi'))}</button></div>` : ''}
      </form>`;
    const form = root.querySelector('form');
    form.onsubmit = async event => {
      event.preventDefault();
      const error = form.querySelector('.k-error'); error.textContent = '';
      if (!form.checkValidity()) return form.reportValidity();
      if ((form.start.value === '') !== (form.end.value === '') || (form.start.value && form.start.value === form.end.value)) { error.textContent = t('bothTimes'); return; }
      const body = {...Object.fromEntries(['enabled', 'preview', 'autoplay', 'naps', 'editorReactions', 'sound', 'liveFeedback'].map(k => [k, form.elements[k].checked])),
        health: Number(form.health.value), dailyTokens: Number(form.dailyTokens.value), dailyBudget: Number(form.dailyBudget.value), feedbackSeconds: Number(form.feedbackSeconds.value), pace: form.pace.value, start: form.start.value, end: form.end.value};
      const button = form.querySelector('[type=submit]'); button.disabled = true;
      const result = await api('/api/admin/settings/mochi', {method: 'PUT', body: JSON.stringify(body)});
      button.disabled = false;
      if (!result.success) { error.textContent = result.message || t('failed'); return; }
      delete form.dataset.liveDirty; toast(t('mochiSaved')); mochi();
    };
    readOnly(form, manage);
    context.stamp();
  }

  /* ---------- Templates ---------- */
  let templateSearch = '', templateVisibility = 'all';
  async function templates() {
    const data = await api('/api/admin/templates');
    if (context.active() !== 'templates') return;
    if (!data.success) return context.fail(data.message);
    const items = data.items;
    const manage = context.can('templates.manage'), resumes = context.can('templates.resumes');
    root.innerHTML = `
      <section class="card custom-card"><div class="card-body"><dl class="k-stats">${[[t('visibleDesigns'), `${items.filter(i => i.visible).length} / ${items.length}`], [t('peopleUsing'), number(items.reduce((s, i) => s + i.currentUsers, 0))], [t('savedResumes'), number(items.reduce((s, i) => s + i.savedResumes, 0))]].map(([l, v]) => `<div class="k-stat"><dt>${safe(l)}</dt><dd>${safe(v)}</dd></div>`).join('')}</dl></div></section>
      <div class="k-toolbar"><div class="k-segmented" role="group" aria-label="${safe(t('show'))}">${['all', 'visible', 'hidden'].map(v => `<button type="button" data-visibility="${v}" aria-pressed="${templateVisibility === v}">${safe(t('vis_' + v))}</button>`).join('')}</div>
        <div class="k-grow k-search-field"><label class="visually-hidden" for="k-t-search">${safe(t('findDesign'))}</label><input class="form-control" id="k-t-search" type="search" placeholder="${safe(t('findDesign'))}" value="${safe(templateSearch)}"></div></div>
      <p class="k-muted k-result-count" role="status" data-count></p>
      <section class="card custom-card"><div class="table-responsive"><table class="table k-table"><thead><tr><th scope="col">${safe(t('design'))}</th><th scope="col">${safe(t('shown'))}</th><th scope="col">${safe(t('order'))}</th><th scope="col">${safe(t('usage'))}</th><th scope="col"><span class="visually-hidden">${safe(t('actions'))}</span></th></tr></thead><tbody>
        ${items.map(i => `<tr data-template="${safe(i.id)}" data-visible="${i.visible}"><td><div class="k-design"><img src="/img/templates/${safe(i.id)}-320.webp" width="40" height="57" alt="" loading="lazy"><div><strong>${safe(i.name)}</strong><p class="k-muted">${safe(t('tier_' + i.tier))}</p></div></div></td>
          <td>${i.visible ? badge(t('visible'), 'success') : badge(t('hidden'), 'neutral')}${i.popular ? ' ' + badge(t('popular'), 'info') : ''}</td>
          <td class="k-num">${safe(number(i.sortOrder))}</td>
          <td><span>${safe(t('usingNow', {count: number(i.currentUsers)}))}</span><p class="k-muted">${safe(t('savedCount', {count: number(i.savedResumes)}))}</p></td>
          <td class="k-cell-actions"><button type="button" class="btn btn-secondary btn-sm" data-preview="${safe(i.id)}">${safe(t('preview'))}</button>${manage ? `<button type="button" class="btn btn-secondary btn-sm" data-settings="${safe(i.id)}">${safe(t('settings'))}</button>` : ''}${resumes && i.savedResumes ? `<button type="button" class="btn btn-secondary btn-sm" data-resumes="${safe(i.id)}">${safe(t('savedResumes'))}</button>` : ''}</td></tr>`).join('')}
      </tbody></table></div></section>
      <p class="k-muted">${safe(t('templatesNote'))}</p>`;
    labelTables();
    const filter = () => {
      let shown = 0;
      root.querySelectorAll('tr[data-template]').forEach(row => {
        const match = (templateVisibility === 'all' || String(templateVisibility === 'visible') === row.dataset.visible) && row.textContent.toLowerCase().includes(templateSearch.toLowerCase());
        row.hidden = !match; if (match) shown++;
      });
      root.querySelector('[data-count]').textContent = t('designsShown', {count: shown});
    };
    root.querySelectorAll('[data-visibility]').forEach(button => button.onclick = () => { templateVisibility = button.dataset.visibility; root.querySelectorAll('[data-visibility]').forEach(b => b.setAttribute('aria-pressed', String(b === button))); filter(); });
    root.querySelector('#k-t-search').oninput = event => { templateSearch = event.target.value; filter(); };
    const find = id => items.find(i => i.id === id);
    root.querySelectorAll('[data-preview]').forEach(button => button.onclick = () => {
      const item = find(button.dataset.preview);
      sheet(t('previewOf', {name: item.name}), `<div class="k-email-frame k-template-frame"><iframe title="${safe(t('previewOf', {name: item.name}))}" src="/api/admin/templates/${safe(item.id)}/preview" sandbox="allow-same-origin" referrerpolicy="no-referrer"></iframe></div><p class="k-muted mt-2">${safe(t('previewSample'))}</p>`, {wide: true, guard: false});
    });
    root.querySelectorAll('[data-settings]').forEach(button => button.onclick = () => templateSettings(find(button.dataset.settings)));
    root.querySelectorAll('[data-resumes]').forEach(button => button.onclick = () => savedResumes(find(button.dataset.resumes)));
    filter();
    context.stamp();
  }

  function templateSettings(item) {
    const form = document.createElement('form');
    form.className = 'k-stack'; form.noValidate = true;
    form.innerHTML = `${switchRow('visible', t('visibleToUsers'), t('visibleToUsersHelp'), item.visible)}
      ${switchRow('popular', t('popularBadge'), t('popularBadgeHelp'), item.popular)}
      <div><label class="form-label" for="k-t-order">${safe(t('order'))}</label><input class="form-control k-num-input" id="k-t-order" name="sortOrder" type="number" inputmode="numeric" min="0" max="1000" step="1" required value="${Number(item.sortOrder)}"><p class="k-muted">${safe(t('orderHelp'))}</p></div>
      <p class="k-muted">${safe(t('hideNote'))}</p>
      <p class="k-error" role="alert"></p><div class="k-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(t('saveChanges'))}</button></div>`;
    const view = sheet(item.name, form, {compact: true});
    form.querySelector('[data-cancel]').onclick = view.requestClose;
    form.onsubmit = async event => {
      event.preventDefault();
      if (!form.checkValidity()) return form.reportValidity();
      const result = await api('/api/admin/templates/' + item.id, {method: 'PATCH', body: JSON.stringify({visible: form.visible.checked, popular: form.popular.checked, sortOrder: Number(form.sortOrder.value), version: item.version})});
      if (!result.success) { form.querySelector('.k-error').textContent = result.message || t('failed'); return; }
      view.close(); toast(t('templateSaved')); templates();
    };
  }

  function savedResumes(item) {
    const body = document.createElement('div');
    body.className = 'k-stack';
    body.innerHTML = `<p class="k-callout is-warning">${safe(t('privateNote'))}</p>
      <form class="k-inline-form" data-find novalidate><div class="k-grow"><label class="form-label" for="k-r-q">${safe(t('findResume'))}</label><input class="form-control" id="k-r-q" name="q" type="search" maxlength="120" autocomplete="off"></div><button class="btn btn-secondary" type="submit">${safe(t('search'))}</button></form>
      <div data-results aria-live="polite"><p class="k-muted">${safe(t('loading'))}</p></div>`;
    const view = sheet(t('savedResumesOf', {name: item.name}), body, {wide: true, guard: false});
    let page = 1, query = '', serial = 0;
    const load = async () => {
      const mine = ++serial;
      const data = await api(`/api/admin/templates/${item.id}/resumes?page=${page}&q=${encodeURIComponent(query)}`);
      const host = body.querySelector('[data-results]');
      if (mine !== serial || !host.isConnected) return;
      if (!data.success) { host.innerHTML = `<p class="k-error">${safe(data.message)}</p>`; return; }
      page = data.page;
      host.innerHTML = data.items.length ? `<div class="table-responsive"><table class="table k-table"><thead><tr><th scope="col">${safe(t('person'))}</th><th scope="col">${safe(t('resumeTitle'))}</th><th scope="col">${safe(t('updated'))}</th><th scope="col"><span class="visually-hidden">${safe(t('actions'))}</span></th></tr></thead><tbody>
        ${data.items.map(r => `<tr><td><strong>${safe(r.first_name + ' ' + r.last_name)}</strong><p class="k-muted">#${Number(r.user_id)}</p></td><td>${safe(r.title)}</td><td class="k-nowrap-md">${safe(formatDate(r.updated_at))}</td>
          <td class="k-cell-actions"><a class="btn btn-secondary btn-sm" href="/api/admin/templates/${safe(item.id)}/resumes/${Number(r.id)}/pdf" target="_blank" rel="noopener">${safe(t('openPdf'))}</a></td></tr>`).join('')}</tbody></table></div>
        ${data.pages > 1 ? `<nav class="k-pager"><button type="button" class="btn btn-secondary" data-page="${page - 1}"${page <= 1 ? ' disabled' : ''}>${safe(t('previous'))}</button><span class="k-muted">${safe(t('pageOf', {page, pages: data.pages}))}</span><button type="button" class="btn btn-secondary" data-page="${page + 1}"${page >= data.pages ? ' disabled' : ''}>${safe(t('next'))}</button></nav>` : ''}`
        : `<p class="k-muted">${safe(t('noResumes'))}</p>`;
      labelTables(host);
      host.querySelectorAll('[data-page]').forEach(b => b.onclick = () => { page = Number(b.dataset.page); load(); });
    };
    body.querySelector('[data-find]').onsubmit = event => { event.preventDefault(); query = event.currentTarget.q.value.trim(); page = 1; load(); };
    load();
    return view;
  }

  return {views: {features, maintenance, ai, mochi, templates}};
};
