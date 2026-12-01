/* Admin v3 phase A7: email templates (English and Malay), broadcasts and the delivery log. */
window.ReGenAdminEmail = context => {
  const {root, api, safe, formatDate, toast, sheet} = context;
  const t = (key, values = {}) => Object.entries(values).reduce(
    (text, [name, value]) => text.replaceAll('{' + name + '}', String(value)),
    ReGenText.get('mail.' + key, key));
  const number = value => new Intl.NumberFormat(ReGenText.locale).format(Number(value || 0));
  const badge = (label, tone) => `<span class="badge k-badge is-${tone}">${safe(label)}</span>`;
  const fromLocal = value => value ? new Date(value + ':00+08:00').toISOString() : null;
  const labelTables = (scope = root) => scope.querySelectorAll('.k-table').forEach(table => {
    const headers = [...table.tHead.rows[0].cells].map(cell => cell.textContent.trim());
    for (const row of table.tBodies[0].rows) [...row.cells].forEach((cell, index) => {
      cell.dataset.label = headers[index] || '';
      if (index && !cell.classList.contains('k-cell-actions') && cell.childNodes.length > 1) { const wrap = document.createElement('div'); wrap.append(...cell.childNodes); cell.append(wrap); }
    });
  });
  const pager = (page, pages) => pages > 1 ? `<nav class="card-body k-pager"><button type="button" class="btn btn-secondary" data-page="${page - 1}"${page <= 1 ? ' disabled' : ''}>${safe(t('previous'))}</button><span class="k-muted">${safe(t('pageOf', {page, pages}))}</span><button type="button" class="btn btn-secondary" data-page="${page + 1}"${page >= pages ? ' disabled' : ''}>${safe(t('next'))}</button></nav>` : '';
  const languageName = locale => t('language_' + locale);

  /* ---------- Email templates ---------- */
  async function emailtemplates() {
    const data = await api('/api/admin/email/templates');
    if (context.active() !== 'emailtemplates') return;
    if (!data.success) return context.fail(data.message);
    const manage = context.can('email.manage');
    const state = lang => lang.customised ? `${badge(t('customised'), 'info')}<p class="k-muted">${safe(formatDate(lang.updatedAt))}${lang.updatedBy ? ' · ' + safe(lang.updatedBy) : ''}</p>` : `<span class="k-muted">${safe(t('builtIn'))}</span>`;
    root.innerHTML = `
      ${data.mailConfigured ? '' : `<div class="k-callout is-warning is-page" role="status"><p>${safe(t('mailNotConfigured'))}</p></div>`}
      <section class="card custom-card"><div class="table-responsive"><table class="table k-table"><thead><tr><th scope="col">${safe(t('email'))}</th><th scope="col">${safe(languageName('en'))}</th><th scope="col">${safe(languageName('ms'))}</th><th scope="col"><span class="visually-hidden">${safe(t('actions'))}</span></th></tr></thead><tbody>
        ${data.items.map(item => `<tr><td><strong>${safe(t('template_' + item.key))}</strong><p class="k-muted">${safe(t('templateHelp_' + item.key))}</p></td>
          <td>${state(item.languages.en)}</td><td>${state(item.languages.ms)}</td>
          <td class="k-cell-actions"><button type="button" class="btn btn-secondary btn-sm" data-edit="${safe(item.key)}">${safe(manage ? t('edit') : t('view'))}</button></td></tr>`).join('')}
      </tbody></table></div></section>`;
    labelTables();
    root.querySelectorAll('[data-edit]').forEach(button => button.onclick = () => templateEditor(data.items.find(item => item.key === button.dataset.edit), data));
    context.stamp();
  }

  function templateEditor(item, data) {
    const manage = context.can('email.manage');
    let locale = ReGenText.locale?.startsWith('ms') ? 'ms' : 'en';
    let dirty = false, sequence = 0, timer = null, focused = null;
    const form = document.createElement('form');
    form.className = 'k-stack'; form.noValidate = true;
    const field = name => {
      const long = name === 'intro' || name === 'detail';
      const control = long ? `<textarea class="form-control" id="k-et-${name}" name="${name}" rows="${name === 'detail' ? 5 : 3}"></textarea>` : `<input class="form-control" id="k-et-${name}" name="${name}" autocomplete="off">`;
      const required = item.required[name] ? `<p class="k-muted">${safe(t('keepVariable', {names: item.required[name].map(v => '{' + v + '}').join(', ')}))}</p>` : '';
      return `<div><label class="form-label" for="k-et-${name}">${safe(t('field_' + name))}${['intro', 'detail'].includes(name) ? ` <span class="k-muted">${safe(t('optional'))}</span>` : ''}</label>${control}${required}</div>`;
    };
    form.innerHTML = `
      <div class="k-row"><div class="k-segmented" role="group" aria-label="${safe(t('language'))}">${['en', 'ms'].map(l => `<button type="button" data-locale="${l}" aria-pressed="${l === locale}">${safe(languageName(l))}</button>`).join('')}</div>
        <span class="k-muted" data-status aria-live="polite"></span></div>
      <div class="k-email-editor">
        <div class="k-stack">
          ${item.fields.map(field).join('')}
          ${item.variables.length ? `<div><p class="form-label" id="k-et-vars">${safe(t('variables'))}</p><div class="k-chips" role="group" aria-labelledby="k-et-vars">${item.variables.map(v => `<button type="button" class="btn btn-secondary btn-sm" data-variable="${v}" title="${safe(t('variable_' + v))}">{${v}}</button>`).join('')}</div><p class="k-muted">${safe(t('variablesHelp'))}</p></div>` : ''}
          <p class="k-error" role="alert"></p>
        </div>
        <div class="k-email-preview"><div class="k-row"><p class="form-label">${safe(t('preview'))}</p><div class="k-segmented" role="group" aria-label="${safe(t('previewWidth'))}"><button type="button" data-width="desktop" aria-pressed="true">${safe(t('desktop'))}</button><button type="button" data-width="phone" aria-pressed="false">${safe(t('phone'))}</button></div></div>
          <p class="k-muted" data-subject></p>
          <div class="k-email-frame"><iframe title="${safe(t('previewTitle'))}" sandbox="" referrerpolicy="no-referrer" loading="lazy"></iframe></div>
          <p class="k-muted">${safe(t('previewHelp'))}</p></div>
      </div>
      <div class="k-actions k-sticky-actions">
        ${manage ? `<button type="button" class="btn btn-secondary k-me-auto" data-reset>${safe(t('useBuiltIn'))}</button><button type="button" class="btn btn-secondary" data-test${data.mailConfigured ? '' : ` disabled title="${safe(t('testNeedsMail'))}"`}>${safe(t('sendTest', {address: data.testAddress}))}</button>` : ''}
        <button type="button" class="btn btn-secondary" data-cancel>${safe(manage ? t('cancel') : t('close'))}</button>${manage ? `<button class="btn btn-primary" type="submit">${safe(t('saveChanges'))}</button>` : ''}</div>`;
    const view = sheet(t('editTemplate', {name: t('template_' + item.key)}), form, {wide: true});
    view.dialog.classList.add('is-xwide');
    form.querySelector('[data-cancel]').onclick = view.requestClose;
    const error = form.querySelector('.k-error');
    const frame = form.querySelector('iframe');
    const values = () => Object.fromEntries(item.fields.map(name => [name, form.elements[name].value]));
    const lang = () => item.languages[locale];
    const fill = () => {
      for (const name of item.fields) form.elements[name].value = lang().fields[name] ?? '';
      form.querySelectorAll('[data-locale]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.locale === locale)));
      form.querySelector('[data-status]').textContent = lang().customised ? t('customisedOn', {date: formatDate(lang().updatedAt)}) : t('usingBuiltIn');
      const reset = form.querySelector('[data-reset]'); if (reset) reset.hidden = !lang().customised;
      form.querySelectorAll('input,textarea').forEach(input => { input.lang = locale; input.disabled = !manage; });
      dirty = false; error.textContent = ''; preview();
    };
    const preview = async () => {
      const mine = ++sequence;
      const result = await api(`/api/admin/email/templates/${item.key}/${locale}/preview`, {method: 'POST', body: JSON.stringify({fields: values()})});
      if (mine !== sequence || !frame.isConnected) return;
      if (!result.success) { error.textContent = result.message || t('failed'); return; }
      error.textContent = '';
      form.querySelector('[data-subject]').textContent = t('subjectLine', {subject: result.subject});
      frame.srcdoc = result.html;
    };
    form.addEventListener('focusin', event => { if (event.target.matches('input,textarea')) focused = event.target; });
    form.addEventListener('input', () => { dirty = true; clearTimeout(timer); timer = setTimeout(preview, 400); });
    form.querySelectorAll('[data-variable]').forEach(button => button.onclick = () => {
      const target = focused || form.elements[item.fields.includes('detail') ? 'detail' : item.fields[0]];
      if (!target || target.disabled) return;
      const text = '{' + button.dataset.variable + '}';
      const start = target.selectionStart ?? target.value.length, end = target.selectionEnd ?? target.value.length;
      target.setRangeText(text, start, end, 'end'); target.focus(); target.dispatchEvent(new Event('input', {bubbles: true}));
    });
    form.querySelectorAll('[data-locale]').forEach(button => button.onclick = () => {
      if (button.dataset.locale === locale) return;
      if (dirty) { error.textContent = t('saveFirst'); return; }
      locale = button.dataset.locale; fill();
    });
    form.querySelectorAll('[data-width]').forEach(button => button.onclick = () => {
      form.querySelectorAll('[data-width]').forEach(b => b.setAttribute('aria-pressed', String(b === button)));
      form.querySelector('.k-email-frame').classList.toggle('is-phone', button.dataset.width === 'phone');
    });
    form.querySelector('[data-test]')?.addEventListener('click', async event => {
      const button = event.currentTarget; button.disabled = true;
      const result = await api(`/api/admin/email/templates/${item.key}/${locale}/test`, {method: 'POST', body: JSON.stringify({fields: values()})});
      button.disabled = false;
      if (!result.success) { error.textContent = result.message || t('failed'); return; }
      toast(t('testSent'), t('testSentHelp', {address: result.sentTo}));
    });
    form.querySelector('[data-reset]')?.addEventListener('click', () => context.openConfirmation({
      title: t('resetTitle'), message: t('resetMessage', {language: languageName(locale)}), submitLabel: t('useBuiltIn'), type: 'standard',
      onConfirm: async () => {
        const result = await api(`/api/admin/email/templates/${item.key}/${locale}`, {method: 'DELETE'});
        if (!result.success) throw new Error(result.message || t('failed'));
        view.close(); toast(t('restored')); emailtemplates();
      }}));
    form.onsubmit = async event => {
      event.preventDefault();
      error.textContent = '';
      const button = form.querySelector('[type=submit]'); button.disabled = true;
      const result = await api(`/api/admin/email/templates/${item.key}/${locale}`, {method: 'PUT', body: JSON.stringify({...values(), version: lang().version})});
      button.disabled = false;
      if (!result.success) { error.textContent = result.message || t('failed'); return; }
      view.close(); toast(t('saved', {language: languageName(locale)})); emailtemplates();
    };
    fill();
  }

  /* ---------- Broadcasts ---------- */
  let broadcastPage = 1;
  const broadcastTones = {scheduled: 'info', queued: 'neutral', sending: 'warning', sent: 'success', cancelled: 'neutral'};
  async function broadcasts() {
    const data = await api('/api/admin/email/broadcasts?page=' + broadcastPage);
    if (context.active() !== 'broadcasts') return;
    if (!data.success) return context.fail(data.message);
    const manage = context.can('notifications.manage');
    const pages = Math.max(1, Math.ceil(data.total / data.pageSize));
    root.innerHTML = `
      ${manage ? `<div class="k-actions k-toolbar"><button type="button" class="btn btn-primary" data-create>${safe(t('newBroadcast'))}</button></div>` : ''}
      <section class="card custom-card">${data.items.length ? `<div class="table-responsive"><table class="table k-table"><thead><tr><th scope="col">${safe(t('message'))}</th><th scope="col">${safe(t('audience'))}</th><th scope="col">${safe(t('when'))}</th><th scope="col">${safe(t('results'))}</th><th scope="col">${safe(t('status'))}</th><th scope="col"><span class="visually-hidden">${safe(t('actions'))}</span></th></tr></thead><tbody>
        ${data.items.map(b => `<tr><td><strong>${safe(b.title)}</strong><p class="k-muted">${safe(b.titleMs ? t('bothLanguages') : t('englishOnly'))} · ${safe(b.sendEmail ? t('inboxAndEmail') : t('inboxOnly'))}</p></td>
          <td><span>${safe(b.segmentName || t('everyone'))}</span><p class="k-muted">${safe(t('audience_' + b.audience))}</p></td>
          <td class="k-nowrap-md">${safe(formatDate(b.scheduledAt || b.createdAt))}${b.createdBy ? `<p class="k-muted">${safe(b.createdBy)}</p>` : ''}</td>
          <td><span>${safe(t('deliveredRead', {count: number(b.delivered), read: number(b.read)}))}</span>${b.sendEmail ? `<p class="k-muted">${safe(t('emailResults', {accepted: number(b.emails.accepted), queued: number(b.emails.queued), failed: number(b.emails.failed), skipped: number(b.emails.skipped)}))}</p>` : ''}</td>
          <td>${badge(t('state_' + b.state), broadcastTones[b.state] || 'neutral')}</td>
          <td class="k-cell-actions">${manage && ['scheduled', 'queued'].includes(b.state) ? `<button type="button" class="btn btn-secondary btn-sm" data-cancel-broadcast="${b.id}">${safe(t('cancelBroadcast'))}</button>` : ''}</td></tr>`).join('')}
      </tbody></table></div>` : `<div class="card-body k-empty"><p><strong>${safe(t('noBroadcasts'))}</strong></p><p class="k-muted">${safe(t('noBroadcastsHelp'))}</p></div>`}
      ${pager(broadcastPage, pages)}</section>`;
    labelTables();
    root.querySelectorAll('[data-page]').forEach(button => button.onclick = () => { broadcastPage = Number(button.dataset.page); broadcasts(); });
    root.querySelector('[data-create]')?.addEventListener('click', () => composer(data));
    root.querySelectorAll('[data-cancel-broadcast]').forEach(button => button.onclick = () => context.openConfirmation({
      title: t('cancelTitle'), message: t('cancelMessage'), submitLabel: t('cancelBroadcast'), type: 'danger',
      onConfirm: async () => {
        const result = await api(`/api/admin/email/broadcasts/${button.dataset.cancelBroadcast}/cancel`, {method: 'POST', body: '{}'});
        if (!result.success) throw new Error(result.message || t('failed'));
        toast(t('broadcastCancelled')); broadcasts();
      }}));
    context.stamp();
  }

  function composer(data) {
    const form = document.createElement('form');
    form.className = 'k-stack'; form.noValidate = true;
    form.innerHTML = `
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(languageName('en'))}</h3>
        <div><label class="form-label" for="k-b-title">${safe(t('title'))}</label><input class="form-control" id="k-b-title" name="title" maxlength="180" required lang="en"></div>
        <div><label class="form-label" for="k-b-body">${safe(t('message'))}</label><textarea class="form-control" id="k-b-body" name="body" rows="5" maxlength="10000" required lang="en"></textarea></div></section>
      <details class="k-details"><summary>${safe(t('addMalay'))}</summary><div class="k-stack mt-3"><p class="k-muted">${safe(t('malayHelp'))}</p>
        <div><label class="form-label" for="k-b-title-ms">${safe(t('title'))}</label><input class="form-control" id="k-b-title-ms" name="titleMs" maxlength="180" lang="ms"></div>
        <div><label class="form-label" for="k-b-body-ms">${safe(t('message'))}</label><textarea class="form-control" id="k-b-body-ms" name="bodyMs" rows="5" maxlength="10000" lang="ms"></textarea></div></div></details>
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('audience'))}</h3>
        <div class="k-grid-2"><div><label class="form-label" for="k-b-audience">${safe(t('accounts'))}</label><select class="form-select" id="k-b-audience" name="audience">${['active', 'verified'].map(a => `<option value="${a}">${safe(t('audience_' + a))}</option>`).join('')}</select></div>
        <div><label class="form-label" for="k-b-segment">${safe(t('segment'))}</label><select class="form-select" id="k-b-segment" name="segment"><option value="">${safe(t('everyone'))}</option>${data.segments.map(s => `<option value="${s.id}">${safe(s.name)}</option>`).join('')}</select></div></div>
        <label class="form-check form-switch k-check"><input class="form-check-input" type="checkbox" role="switch" name="sendEmail"> <span><strong>${safe(t('alsoEmail'))}</strong><span class="k-muted d-block">${safe(data.policy.announcement ? t('alsoEmailHelp') : t('emailOff'))}</span></span></label>
        <p class="k-callout is-info" data-estimate aria-live="polite">${safe(t('counting'))}</p></section>
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('sendTime'))}</h3>
        <fieldset><legend class="visually-hidden">${safe(t('sendTime'))}</legend>${['now', 'later'].map((w, i) => `<label class="form-check k-check"><input class="form-check-input" type="radio" name="when" value="${w}"${i ? '' : ' checked'}> <span>${safe(t('send_' + w))}</span></label>`).join('')}</fieldset>
        <div class="k-grid-2" data-later hidden><div><label class="form-label" for="k-b-at">${safe(t('sendAt'))}</label><input class="form-control" id="k-b-at" name="scheduledAt" type="datetime-local"><p class="k-muted">${safe(t('malaysiaTime'))}</p></div></div></section>
      <label class="form-check k-check"><input class="form-check-input" type="checkbox" name="confirm" required> <span>${safe(t('confirmSend'))}</span></label>
      <p class="k-error" role="alert"></p>
      <div class="k-actions k-sticky-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(t('sendNow'))}</button></div>`;
    const view = sheet(t('newBroadcast'), form, {wide: true});
    form.querySelector('[data-cancel]').onclick = view.requestClose;
    let estimate = null, sequence = 0;
    const count = async () => {
      const mine = ++sequence;
      const box = form.querySelector('[data-estimate]');
      const result = await api('/api/admin/email/broadcasts/estimate', {method: 'POST', body: JSON.stringify({audience: form.audience.value, segmentId: form.segment.value ? Number(form.segment.value) : null})});
      if (mine !== sequence || !box.isConnected) return;
      estimate = result.success ? result : null;
      box.textContent = !result.success ? (result.message || t('failed'))
        : form.sendEmail.checked ? t('reachEmail', {count: number(result.recipients), emails: number(result.emails)}) : t('reach', {count: number(result.recipients)});
    };
    const sync = event => {
      const later = form.when.value === 'later';
      form.querySelector('[data-later]').hidden = !later;
      form.querySelector('[type=submit]').textContent = later ? t('schedule') : t('sendNow');
      if (!event || ['audience', 'segment', 'sendEmail'].includes(event.target.name)) count();
    };
    form.addEventListener('change', sync); sync();
    form.onsubmit = async event => {
      event.preventDefault();
      const error = form.querySelector('.k-error');
      error.textContent = '';
      if (form.title.value.trim().length < 3 || form.body.value.trim().length < 5) { error.textContent = t('writeEnglish'); form.title.focus(); return; }
      if ((form.titleMs.value.trim() === '') !== (form.bodyMs.value.trim() === '')) { error.textContent = t('malayBoth'); return; }
      if (form.when.value === 'later' && !form.scheduledAt.value) { error.textContent = t('chooseTime'); form.scheduledAt.focus(); return; }
      if (!estimate?.recipients) { error.textContent = t('nobody'); return; }
      if (!form.confirm.checked) { error.textContent = t('confirmFirst'); return; }
      const body = {title: form.title.value, body: form.body.value, titleMs: form.titleMs.value, bodyMs: form.bodyMs.value, audience: form.audience.value,
        segmentId: form.segment.value ? Number(form.segment.value) : null, sendEmail: form.sendEmail.checked,
        scheduledAt: form.when.value === 'later' ? fromLocal(form.scheduledAt.value) : null, confirm: true};
      const button = form.querySelector('[type=submit]'); button.disabled = true;
      const result = await api('/api/admin/email/broadcasts', {method: 'POST', body: JSON.stringify(body)});
      button.disabled = false;
      if (!result.success) { error.textContent = result.message || t('failed'); return; }
      view.close(); toast(body.scheduledAt ? t('broadcastScheduled') : t('broadcastQueued'), t('broadcastQueuedHelp')); broadcasts();
    };
  }

  /* ---------- Delivery log ---------- */
  // The exact-address filter stays in memory: an email address never goes into the page URL or browser history.
  const FILTERS = ['purpose', 'status', 'from', 'to', 'page'];
  let addressFilter = '';
  async function deliverylog() {
    const params = new URLSearchParams(location.search);
    const query = new URLSearchParams(FILTERS.filter(k => params.get(k)).map(k => [k, params.get(k)]));
    if (addressFilter) query.set('email', addressFilter);
    const data = await api('/api/admin/email/deliveries?' + query);
    if (context.active() !== 'deliverylog') return;
    if (!data.success) return context.fail(data.message);
    const q = data.queue;
    const purposeLabel = p => ReGenText.get('mail.purpose_' + p, p.replaceAll('_', ' '));
    const pages = Math.max(1, Math.ceil(data.total / data.pageSize));
    const canRetry = context.can('notifications.manage');
    root.innerHTML = `
      ${data.mailConfigured ? '' : `<div class="k-callout is-warning is-page" role="status"><p>${safe(t('mailNotConfigured'))}</p></div>`}
      <section class="card custom-card"><div class="card-body k-stack"><dl class="k-stats">${[[t('waiting'), q.counts.pending + q.counts.sending], [t('accepted24'), data.lastDay.accepted], [t('failed24'), data.lastDay.failed], [t('needsAttention'), q.counts.failed + q.counts.uncertain]].map(([l, v]) => `<div class="k-stat"><dt>${safe(l)}</dt><dd>${safe(number(v))}</dd></div>`).join('')}</dl>
        <p class="k-muted">${safe(q.workerAt ? t('workerRan', {date: formatDate(q.workerAt)}) : t('workerNever'))} ${safe(t('acceptedHelp'))}</p></div></section>
      <div class="k-split">
        <section class="card custom-card"><div class="card-header"><h2 class="card-title">${safe(t('channels'))}</h2></div><form class="card-body k-stack" data-policy novalidate>
          <p class="k-muted">${safe(t('channelsHelp'))}</p>
          ${['account', 'support', 'announcement'].map(k => `<label class="form-check form-switch k-check"><input class="form-check-input" type="checkbox" role="switch" name="${k}"${data.policy[k] ? ' checked' : ''}${canRetry ? '' : ' disabled'}> <span><strong>${safe(t('channel_' + k))}</strong><span class="k-muted d-block">${safe(t('channelHelp_' + k))}</span></span></label>`).join('')}
          ${canRetry ? `<div class="k-actions is-start"><button class="btn btn-secondary" type="submit">${safe(t('saveChannels'))}</button></div>` : ''}</form></section>
        <section class="card custom-card"><div class="card-header"><h2 class="card-title">${safe(t('attention'))}</h2></div><div class="card-body">
          ${q.attention.length ? `<ul class="k-list">${q.attention.map(a => `<li><div><strong>${safe(a.recipient)}</strong><p class="k-muted">${safe(t('kind_' + a.kind))} · ${safe(t('outbox_' + a.status))} · ${safe(t('attempts', {count: a.attempts}))}</p></div>${canRetry && a.status === 'failed' ? `<button type="button" class="btn btn-secondary btn-sm" data-retry="${a.id}">${safe(t('retry'))}</button>` : ''}</li>`).join('')}</ul><p class="k-muted">${safe(t('uncertainHelp'))}</p>` : `<p class="k-muted">${safe(t('nothingNeedsAttention'))}</p>`}
        </div></section>
      </div>
      <section class="card custom-card"><div class="card-header"><h2 class="card-title">${safe(t('history'))}</h2></div>
        <form class="card-body k-filter-grid" data-filters novalidate>
          <div><label class="form-label" for="k-d-purpose">${safe(t('emailKind'))}</label><select class="form-select" id="k-d-purpose" name="purpose"><option value="">${safe(t('allKinds'))}</option>${data.purposes.map(p => `<option value="${safe(p)}"${params.get('purpose') === p ? ' selected' : ''}>${safe(purposeLabel(p))}</option>`).join('')}</select></div>
          <div><label class="form-label" for="k-d-status">${safe(t('result'))}</label><select class="form-select" id="k-d-status" name="status"><option value="">${safe(t('allResults'))}</option>${['accepted', 'failed'].map(s => `<option value="${s}"${params.get('status') === s ? ' selected' : ''}>${safe(t('result_' + s))}</option>`).join('')}</select></div>
          <div><label class="form-label" for="k-d-from">${safe(t('from'))}</label><input class="form-control" id="k-d-from" name="from" type="date" value="${safe(params.get('from') || '')}"></div>
          <div><label class="form-label" for="k-d-to">${safe(t('to'))}</label><input class="form-control" id="k-d-to" name="to" type="date" value="${safe(params.get('to') || '')}"></div>
          <div><label class="form-label" for="k-d-email">${safe(t('exactAddress'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-d-email" name="email" type="email" autocomplete="off" aria-describedby="k-d-email-error" value="${safe(addressFilter)}"><p class="k-error" id="k-d-email-error" role="alert"></p></div>
          <div class="k-actions is-start k-filter-actions"><button class="btn btn-primary" type="submit">${safe(t('apply'))}</button><button class="btn btn-secondary" type="button" data-clear>${safe(t('clear'))}</button></div>
        </form>
        <p class="card-body k-muted k-result-count" role="status">${safe(t('resultCount', {count: number(data.total)}))}</p>
        ${data.items.length ? `<div class="table-responsive"><table class="table k-table"><thead><tr><th scope="col">${safe(t('when'))}</th><th scope="col">${safe(t('emailKind'))}</th><th scope="col">${safe(t('recipient'))}</th><th scope="col">${safe(t('result'))}</th></tr></thead><tbody>
          ${data.items.map(row => `<tr><td class="k-nowrap-md">${safe(formatDate(row.created_at))}</td><td>${safe(purposeLabel(row.purpose))}</td><td>${safe(row.recipient_mask)}</td><td>${badge(t('result_' + row.status), row.status === 'accepted' ? 'success' : 'danger')}</td></tr>`).join('')}
        </tbody></table></div>` : `<div class="card-body"><p class="k-muted">${safe(t('noDeliveries'))}</p></div>`}
        ${pager(data.page, pages)}</section>`;
    labelTables();
    const go = values => { addressFilter = values.email || ''; const next = new URLSearchParams(Object.entries(values).filter(([k, v]) => v && k !== 'email')); history.replaceState(null, '', '/admin/deliverylog' + (next.toString() ? '?' + next : '')); deliverylog(); };
    root.querySelector('[data-filters]').onsubmit = event => { event.preventDefault(); const form = event.currentTarget;
      const email = form.elements.email.value.trim(), error = form.querySelector('#k-d-email-error');
      error.textContent = email && (!form.elements.email.checkValidity() || !email.includes('@')) ? t('fullAddress') : '';
      form.elements.email.setAttribute('aria-invalid', String(Boolean(error.textContent)));
      if (error.textContent) { form.elements.email.focus(); return; }
      go(Object.fromEntries(['purpose', 'status', 'from', 'to', 'email'].map(k => [k, form.elements[k].value.trim()]))); };
    root.querySelector('[data-clear]').onclick = () => go({});
    root.querySelectorAll('[data-page]').forEach(button => button.onclick = () => go({...Object.fromEntries(query), email: addressFilter, page: button.dataset.page}));
    root.querySelector('[data-policy]').onsubmit = async event => {
      event.preventDefault();
      const form = event.currentTarget;
      const result = await api('/api/admin/notifications/policy', {method: 'PUT', body: JSON.stringify(Object.fromEntries(['account', 'support', 'announcement'].map(k => [k, form.elements[k].checked])))});
      if (!result.success) return toast(t('failed'), result.message || '', 'danger');
      toast(t('channelsSaved'));
    };
    root.querySelectorAll('[data-retry]').forEach(button => button.onclick = () => context.openConfirmation({
      title: t('retryTitle'), message: t('retryMessage'), submitLabel: t('retry'), type: 'standard',
      onConfirm: async () => {
        const result = await api('/api/admin/notifications/retry', {method: 'POST', body: JSON.stringify({id: Number(button.dataset.retry)})});
        if (!result.success) throw new Error(result.message || t('failed'));
        toast(t('retryQueued')); deliverylog();
      }}));
    context.stamp();
  }

  return {views: {emailtemplates, broadcasts, deliverylog}};
};
