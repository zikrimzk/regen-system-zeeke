/* Onboarding: totals, each account's answers, the questions people are asked and how the flow behaves. */
window.ReGenAdminOnboarding = context => {
  const {root, api, safe, formatDate, toast, show, sheet, openConfirmation} = context;
  const kit = window.ReGenAdminKit('onb', {root, safe});
  const {t, number, badge, busy, table, empty, pager, field, switchRow, labelTables, readOnly} = kit;
  const TABS = ['results', 'people', 'questions', 'settings'];
  const malay = () => ReGenText.locale.startsWith('ms');
  const pick = (item, base) => item[base + (malay() ? 'Ms' : 'En')];
  const tones = {claimed: 'success', no_offer: 'neutral', declined: 'warning', waiting: 'warning', answering: 'info', not_started: 'neutral'};
  const filters = {days: 0, status: '', q: '', page: 1};
  let data = null;
  let sequence = 0;
  const tabNow = () => { const tab = new URLSearchParams(location.search).get('tab'); return TABS.includes(tab) && (tab !== 'people' || context.can('users.view')) ? tab : 'results'; };

  async function onboarding() {
    const ticket = ++sequence;
    const result = await api('/api/admin/onboarding?days=' + filters.days);
    if (context.active() !== 'onboarding' || ticket !== sequence) return;
    if (!result.success) return context.fail(result.message);
    data = result;
    const tab = tabNow();
    const segment = (label, buttons) => `<div class="k-segmented" role="group" aria-label="${safe(label)}">${buttons.join('')}</div>`;
    root.innerHTML = `<div class="k-toolbar">${segment(t('sections'), TABS.filter(key => key !== 'people' || context.can('users.view'))
      .map(key => `<button type="button" data-tab="${key}" aria-pressed="${key === tab}">${safe(t('tab_' + key))}</button>`))}${tab === 'results'
      ? segment(t('period'), [0, 7, 30, 90].map(days => `<button type="button" data-days="${days}" aria-pressed="${filters.days === days}">${safe(days ? t('lastDays', {days}) : t('allTime'))}</button>`)) : ''}</div><div class="k-stack" data-panel></div>`;
    // Switching views redraws the toolbar, so keyboard focus is returned to the control that was used.
    const refocus = selector => onboarding().then(() => root.querySelector(selector)?.focus());
    root.querySelectorAll('[data-days]').forEach(button => button.onclick = () => { filters.days = Number(button.dataset.days); refocus(`[data-days="${filters.days}"]`); });
    root.querySelectorAll('[data-tab]').forEach(button => button.onclick = () => {
      history.replaceState(null, '', '/admin/onboarding' + (button.dataset.tab === 'results' ? '' : '?tab=' + button.dataset.tab));
      refocus(`[data-tab="${button.dataset.tab}"]`);
    });
    ({results, people, questions, settings})[tab](root.querySelector('[data-panel]'));
    context.stamp();
  }

  function results(panel) {
    const {funnel, neverClaimed, details} = data.totals;
    const open = data.offers.find(offer => offer.state === 'available');
    const percent = (part, whole) => whole ? Math.round(part * 100 / whole) : 0;
    const share = (part, whole) => whole ? percent(part, whole) + '%' : '–';
    const meter = (part, whole) => `<span class="k-onb-meter" aria-hidden="true"><span style="width:${percent(part, whole)}%"></span></span>`;
    const [state, tone] = !data.settings.enabled ? ['statusOff', 'neutral'] : open ? ['statusOn', 'success'] : ['statusNoOffer', 'warning'];
    const stage = (key, index) => `<div><dt>${safe(t(key))}</dt><dd>${safe(number(funnel[key]))}</dd>${meter(funnel[key], funnel.started)}<dd class="k-onb-share">${index ? safe(t('ofStarted', {share: share(funnel[key], funnel.started)})) : '&nbsp;'}</dd></div>`;
    panel.innerHTML = `
      <p class="k-onb-status">${badge(t(state), tone)} <span>${safe(!data.settings.enabled ? t('flowOff') : open ? t('offerOpen', {name: open.name, count: number(open.remaining)}) : t('offerNone'))}</span></p>
      <section class="card custom-card"><dl class="k-onb-funnel">${['started', 'answered', 'offered', 'claimed'].map(stage).join('')}</dl>
        <div class="k-onb-foot"><dl>${['noOffer', 'declined', 'answering', 'waiting'].map(key => `<div><dt>${safe(t(key))}</dt><dd>${safe(number(funnel[key]))}</dd></div>`).join('')}</dl>
          <p class="k-muted">${safe(t('neverClaimed', {count: number(neverClaimed)}))}</p></div></section>
      <div class="k-onb-grid">${data.totals.questions.map(question => {
        const total = question.answers.reduce((sum, answer) => sum + answer.people, 0);
        return `<section class="card custom-card"><div class="card-body"><h2 class="k-subtitle">${safe(pick(question, 'title'))}</h2><p class="k-muted">${safe(t('responses', {count: number(total)}))}${question.active ? '' : ' · ' + safe(t('hidden'))}</p>
          ${total ? `<ul class="k-onb-answers">${question.answers.map(answer => `<li><span class="k-onb-label">${safe(answer[malay() ? 'ms' : 'en'])}</span>
            <span class="k-onb-count">${safe(number(answer.people))} · ${safe(share(answer.people, total))}</span>${meter(answer.people, total)}
            <span class="k-onb-claimed k-muted">${safe(t('claimedRate', {share: share(answer.claimed, answer.people)}))}</span></li>`).join('')}</ul>` : `<p class="k-muted k-onb-none">${safe(t('noAnswers'))}</p>`}</div></section>`;
      }).join('')}</div>
      <section class="card custom-card"><div class="card-body"><h2 class="k-subtitle">${safe(t('writtenTitle'))}</h2><p class="k-muted">${safe(t('writtenHelp'))}</p>
        ${details.length ? `<ul class="k-list">${details.map(row => `<li><div><strong>${safe(row.detail)}</strong><p class="k-muted">${safe(malay() ? row.title_ms : row.title_en)} · ${safe(formatDate(row.answered_at))}</p></div>
          ${context.can('users.view') ? `<button type="button" class="btn btn-secondary btn-sm" data-user="${Number(row.user_id)}">${safe(t('openUser'))}</button>` : ''}</li>`).join('')}</ul>` : `<p class="k-muted k-onb-none">${safe(t('noWritten'))}</p>`}</div></section>`;
    bindUsers(panel);
  }

  const bindUsers = scope => scope.querySelectorAll('[data-user]').forEach(button => button.onclick = () => {
    history.pushState(null, '', '/admin/users/' + button.dataset.user + '?tab=onboarding');
    show('users');
  });

  function people(panel) {
    panel.innerHTML = `<form class="k-toolbar" data-search role="search">
        <div class="k-grow"><label class="form-label" for="k-onb-q">${safe(t('searchPeople'))}</label><input class="form-control" id="k-onb-q" name="q" type="search" maxlength="120" value="${safe(filters.q)}"></div>
        <div><label class="form-label" for="k-onb-status">${safe(t('status'))}</label><select class="form-select" id="k-onb-status" name="status">${['', 'answering', 'waiting', 'claimed', 'no_offer', 'declined'].map(key => `<option value="${key}"${filters.status === key ? ' selected' : ''}>${safe(key ? t('status_' + key) : t('allStatuses'))}</option>`).join('')}</select></div>
        <button type="submit" class="btn btn-secondary">${safe(t('search'))}</button></form>
      <section class="card custom-card" data-results aria-live="polite"><p class="card-body k-muted">${safe(t('loading'))}</p></section>`;
    const form = panel.querySelector('[data-search]');
    const host = panel.querySelector('[data-results]');
    let request = 0;
    const load = async () => {
      const ticket = ++request;
      const result = await api('/api/admin/onboarding/responses?' + new URLSearchParams({page: filters.page, status: filters.status, q: filters.q}));
      if (!host.isConnected || ticket !== request) return;
      if (!result.success) { host.innerHTML = `<p class="card-body k-error" role="alert">${safe(result.message || t('failed'))}</p>`; return; }
      host.innerHTML = result.items.length ? table([t('person'), t('status'), t('answersColumn'), t('startedOn')], result.items.map(item => `<tr>
          <td><button type="button" class="k-row-link" data-user="${item.userId}">${safe(item.name || item.email)}</button><p class="k-muted">${safe(item.email)}</p></td>
          <td>${badge(t('status_' + item.status), tones[item.status])}</td>
          <td>${item.answers.length ? `<ul class="k-inline-list">${item.answers.map(answer => `<li>${safe(answer)}</li>`).join('')}</ul>` : `<span class="k-muted">${safe(t('noAnswers'))}</span>`}</td>
          <td>${safe(formatDate(item.startedAt))}</td></tr>`)) + pager(result.page, Math.ceil(result.total / result.pageSize)) : empty(t('noPeople'), filters.q || filters.status ? t('noPeopleFiltered') : '');
      labelTables(host);
      bindUsers(host);
      host.querySelectorAll('[data-page]').forEach(button => button.onclick = () => { filters.page = Number(button.dataset.page); load(); });
    };
    form.onsubmit = event => { event.preventDefault(); filters.q = form.elements.q.value.trim(); filters.status = form.elements.status.value; filters.page = 1; load(); };
    form.elements.status.onchange = () => form.requestSubmit();
    form.elements.q.addEventListener('search', () => { if (!form.elements.q.value) form.requestSubmit(); });
    load();
  }

  function questions(panel) {
    const manage = context.can('onboarding.manage');
    const list = data.questions;
    const arrow = path => `<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${path}"/></svg>`;
    const mover = (index, by, label, path, enabled) => `<button type="button" class="btn btn-secondary btn-sm k-onb-move" data-move="${index}" data-by="${by}"${enabled ? '' : ' disabled'} aria-label="${safe(label)}" title="${safe(label)}">${arrow(path)}</button>`;
    panel.innerHTML = `<section class="card custom-card"><div class="card-body k-row k-card-head"><p class="k-muted k-onb-help">${safe(t('questionsHelp'))}</p>
        ${manage ? `<button type="button" class="btn btn-primary" data-add>${safe(t('addQuestion'))}</button>` : ''}</div>
      ${list.length ? `<ol class="k-onb-questions">${list.map((question, index) => {
        const shown = question.options.filter(option => option.active);
        return `<li><span class="k-onb-order" aria-hidden="true">${index + 1}</span>
        <div class="k-onb-question"><h2>${safe(pick(question, 'title'))}</h2>
          <p class="k-muted">${question.active ? badge(t('shown'), 'success') : badge(t('hidden'), 'neutral')}${question.kind === 'goal' ? ' ' + badge(t('decidesDestination'), 'info') : ''} <span>${safe(t('answerCount', {count: number(shown.length)}))}</span></p>
          <p class="k-muted k-onb-preview">${safe(shown.map(option => option[malay() ? 'ms' : 'en']).join(' · '))}</p></div>
        <div class="k-onb-actions">${manage ? mover(index, -1, t('moveUpNamed', {title: pick(question, 'title')}), 'M12 19V5m-6 6 6-6 6 6', index > 0)
          + mover(index, 1, t('moveDownNamed', {title: pick(question, 'title')}), 'M12 5v14m-6-6 6 6 6-6', index < list.length - 1) : ''}
          <button type="button" class="btn btn-secondary btn-sm" data-edit="${question.id}">${safe(manage ? t('edit') : t('view'))}</button></div></li>`;
      }).join('')}</ol>` : empty(t('noQuestions'))}</section>`;
    panel.querySelectorAll('[data-edit]').forEach(button => button.onclick = () => editor(list.find(question => question.id === Number(button.dataset.edit))));
    panel.querySelector('[data-add]')?.addEventListener('click', () => editor(null));
    panel.querySelectorAll('[data-move]').forEach(button => button.onclick = async () => {
      const from = Number(button.dataset.move);
      const to = from + Number(button.dataset.by);
      const ids = list.map(question => question.id);
      [ids[from], ids[to]] = [ids[to], ids[from]];
      button.disabled = true;
      const result = await api('/api/admin/onboarding/order', {method: 'PUT', body: JSON.stringify({ids})});
      if (!result.success) toast(t('failed'), result.message || '', 'error');
      await onboarding();
      const moved = root.querySelector(`[data-edit="${list[from].id}"]`);
      moved?.focus();
    });
  }

  function editor(question) {
    const manage = context.can('onboarding.manage');
    const goal = question?.kind === 'goal';
    const form = document.createElement('form');
    form.className = 'k-stack';
    form.noValidate = true;
    form.innerHTML = `<div class="k-grid-2">
        ${field('k-onb-title-en', t('titleEn'), `<input class="form-control" id="k-onb-title-en" name="titleEn" lang="en" maxlength="200" required value="${safe(question?.titleEn || '')}">`)}
        ${field('k-onb-title-ms', t('titleMs'), `<input class="form-control" id="k-onb-title-ms" name="titleMs" lang="ms" maxlength="200" required value="${safe(question?.titleMs || '')}">`)}</div>
      ${switchRow('active', t('shownLabel'), t('shownHelp'), question ? question.active : true)}
      <div><h3 class="k-subtitle">${safe(t('answersTitle'))}</h3><p class="k-muted">${safe(t('answersHelp'))}</p></div>
      <ol class="k-onb-options" data-options></ol>
      ${manage ? `<div class="k-actions is-start"><button type="button" class="btn btn-secondary btn-sm" data-add-answer>${safe(t('addAnswer'))}</button></div>` : ''}
      <p class="k-error" role="alert"></p>
      ${manage ? `<div class="k-actions"><button type="submit" class="btn btn-primary">${safe(t('saveQuestion'))}</button></div>` : ''}`;
    const list = form.querySelector('[data-options]');
    let serial = 0;
    const row = option => {
      const id = 'k-onb-a' + (serial++);
      const item = document.createElement('li');
      item.dataset.key = option.key || '';
      item.innerHTML = `<fieldset><legend class="visually-hidden">${safe(t('answer'))}</legend><div class="k-grid-2">
          ${field(id + '-en', t('english'), `<input class="form-control" id="${id}-en" data-en lang="en" maxlength="200" value="${safe(option.en || '')}">`)}
          ${field(id + '-ms', t('malay'), `<input class="form-control" id="${id}-ms" data-ms lang="ms" maxlength="200" value="${safe(option.ms || '')}">`)}</div>
        ${goal ? field(id + '-to', t('leadsTo'), `<select class="form-select" id="${id}-to" data-destination>${['resume', 'cover_letter', 'templates', 'overview'].map(key => `<option value="${key}"${(option.destination || 'overview') === key ? ' selected' : ''}>${safe(t('to_' + key))}</option>`).join('')}</select>`) : ''}
        <div class="k-onb-flags"><label class="form-check k-check"><input class="form-check-input" type="checkbox" data-active${option.active === false ? '' : ' checked'}> <span>${safe(t('answerShown'))}</span></label>
          <label class="form-check k-check"><input class="form-check-input" type="checkbox" data-detail${option.detail ? ' checked' : ''}> <span>${safe(t('askDetail'))}</span></label>
          ${option.key ? '' : `<button type="button" class="btn btn-secondary btn-sm" data-remove>${safe(t('remove'))}</button>`}</div></fieldset>`;
      item.querySelector('[data-remove]')?.addEventListener('click', () => { item.remove(); form.querySelector('[data-add-answer]').focus(); });
      list.append(item);
      return item;
    };
    (question?.options || [{}, {}]).forEach(row);
    const view = sheet(question ? t('editQuestion') : t('addQuestion'), form, {wide: true});
    readOnly(form, manage);
    form.querySelector('[data-add-answer]')?.addEventListener('click', () => row({}).querySelector('[data-en]').focus());
    form.onsubmit = async event => {
      event.preventDefault();
      const submit = form.querySelector('[type="submit"]');
      if (submit.disabled) return;
      const body = {titleEn: form.elements.titleEn.value, titleMs: form.elements.titleMs.value, active: form.elements.active.checked, version: question?.version,
        options: [...list.children].map(item => ({key: item.dataset.key, en: item.querySelector('[data-en]').value, ms: item.querySelector('[data-ms]').value,
          active: item.querySelector('[data-active]').checked, detail: item.querySelector('[data-detail]').checked, destination: item.querySelector('[data-destination]')?.value ?? null}))};
      busy(submit, true, t('saving'));
      const result = await api('/api/admin/onboarding/questions' + (question ? '/' + question.id : ''), {method: question ? 'PUT' : 'POST', body: JSON.stringify(body)});
      busy(submit, false);
      if (!result.success) { form.querySelector('.k-error').textContent = result.message || t('failed'); return; }
      view.close();
      toast(t('questionSaved'));
      onboarding();
    };
  }

  function settings(panel) {
    const manage = context.can('onboarding.manage');
    const current = data.settings;
    const radio = (value, label, help) => `<label class="form-check k-check"><input class="form-check-input" type="radio" name="audience" value="${value}"${current.audience === value ? ' checked' : ''}> <span><strong>${safe(label)}</strong><span class="k-muted d-block">${safe(help)}</span></span></label>`;
    panel.innerHTML = `<form class="card custom-card k-narrow k-onb-settings" novalidate><div class="card-body k-stack">
      ${switchRow('enabled', t('enabled'), t('enabledHelp'), current.enabled)}
      <fieldset class="k-stack"><legend class="k-subtitle">${safe(t('audience'))}</legend>${radio('all', t('audienceAll'), t('audienceAllHelp'))}${radio('new', t('audienceNew'), current.audience === 'new' && current.since ? t('audienceSince', {date: formatDate(current.since)}) : t('audienceNewHelp'))}</fieldset>
      ${switchRow('requireClaim', t('requireClaim'), t('requireClaimHelp'), current.requireClaim)}
      <p class="k-error" role="alert"></p>
      ${manage ? `<div class="k-actions"><button type="submit" class="btn btn-primary">${safe(t('saveSettings'))}</button></div>` : ''}</div></form>`;
    const form = panel.querySelector('form');
    readOnly(form, manage);
    form.onsubmit = event => {
      event.preventDefault();
      const body = {enabled: form.elements.enabled.checked, requireClaim: form.elements.requireClaim.checked, audience: form.elements.audience.value, version: current.version};
      const save = async () => {
        const result = await api('/api/admin/onboarding/settings', {method: 'PUT', body: JSON.stringify(body)});
        if (!result.success) throw new Error(result.message || t('failed'));
        delete form.dataset.liveDirty;
        toast(t('settingsSaved'));
        onboarding();
      };
      const report = error => { form.querySelector('.k-error').textContent = error.message; };
      // Holding accounts that were free to use the product is confirmed first.
      const widens = body.enabled && (!current.enabled || (body.audience === 'all' && current.audience !== 'all') || (body.requireClaim && !current.requireClaim));
      if (!widens) return save().catch(report);
      openConfirmation({title: t('confirmTitle'), message: t('confirmText'), submitLabel: t('saveSettings'), type: 'primary', onConfirm: save});
    };
  }

  return {views: {onboarding}};
};
