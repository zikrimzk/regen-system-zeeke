/* Telegram notifications: the bot connection, what it sends, when, and what happened to each message. */
window.ReGenAdminTelegram = context => {
  const {root, api, safe, formatDate, toast} = context;
  const {t, number, badge, busy, labelTables, table, empty, field, switchRow, readOnly} = window.ReGenAdminKit('tg', context);
  const GROUPS = {people: ['registration', 'onboarding', 'ticket', 'ticketReply'], money: ['payment', 'paymentFailed', 'refund', 'claim'], system: ['error', 'report']};
  const EVENTS = Object.values(GROUPS).flat();
  const tones = {sent: 'success', pending: 'warning', failed: 'danger'};
  const card = (title, body, note = '') => `<section class="card custom-card"><div class="card-header"><div><h2 class="card-title">${safe(title)}</h2>${note ? `<p class="k-muted">${safe(note)}</p>` : ''}</div></div>${body}</section>`;
  const input = (id, name, extra) => `<input class="form-control" id="${id}" name="${name}" ${extra}>`;

  async function telegram() {
    const data = await api('/api/admin/telegram');
    if (context.active() !== 'telegram') return;
    if (!data.success) return context.fail(data.message);
    const s = data.settings, status = data.status;
    const manage = context.can('system.manage');
    const ready = s.tokenSet && s.chatId !== '';
    // The scheduled job runs every minute; ten quiet minutes means it has stopped.
    const workerAge = status.workerAt ? Date.now() - new Date(status.workerAt.replace(' ', 'T') + 'Z').getTime() : Infinity;
    const state = !s.enabled ? 'off' : workerAge > 600000 ? 'attention' : 'on';
    const message = state === 'off' ? t(ready ? 'offReady' : 'offSetup')
      : state === 'on' ? t('stateOn', {date: formatDate(status.workerAt)})
      : status.workerAt ? t('workerStale', {date: formatDate(status.workerAt)}) : t('workerNever');
    const action = (key, enabled) => `<button type="button" class="btn btn-secondary" data-action="${key}"${manage && enabled ? '' : ' disabled'}>${safe(t('action_' + key))}</button>`;
    const events = group => `<section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('group_' + group))}</h3>
      <div class="k-switch-grid k-tg-switches">${GROUPS[group].map(key => switchRow('event_' + key, t('event_' + key), t('eventHelp_' + key), s.events[key])).join('')}</div>
      ${group === 'system' ? `<div class="k-grid-2">${field('k-tg-level', t('errorLevel'), `<select class="form-select" id="k-tg-level" name="errorLevel">${['all', 'high'].map(key => `<option value="${key}"${s.errorLevel === key ? ' selected' : ''}>${safe(t('level_' + key))}</option>`).join('')}</select>`)}
        ${field('k-tg-report', t('reportTime'), input('k-tg-report', 'reportTime', `type="time" min="18:00" max="23:59" required value="${safe(s.reportTime)}" aria-describedby="k-tg-report-help"`), t('reportTimeHelp'))}</div>` : ''}</section>`;

    root.innerHTML = `<div class="k-stack k-tg">
      ${manage ? '' : `<p class="k-callout is-info">${safe(t('readOnly'))}</p>`}
      <section class="card custom-card"><div class="card-body k-row">
        <div class="k-grow" role="status"><div class="k-row is-start">${badge(t('badge_' + state), {off: 'neutral', on: 'success', attention: 'warning'}[state])}<h2 class="k-subtitle mb-0">${safe(t('title_' + state))}</h2></div>
          <p class="k-muted">${safe(message)}</p></div>
        <div class="k-actions">${action('test', ready)}${action('report', ready && s.enabled)}${action('run', ready && s.enabled)}${status.counts.failed ? action('retry', ready && s.enabled) : ''}</div></div></section>
      <form class="k-stack" novalidate>
        <div class="k-tg-pair">
          ${card(t('connection'), `<div class="card-body k-stack">
            ${switchRow('enabled', t('enabled'), t('enabledHelp'), s.enabled)}
            ${field('k-tg-token', t('token'), input('k-tg-token', 'token', 'type="password" maxlength="120" autocomplete="off" spellcheck="false" aria-describedby="k-tg-token-help"'), t(s.tokenSet ? 'tokenSaved' : 'tokenHelp'))}
            ${field('k-tg-chat', t('chatId'), input('k-tg-chat', 'chatId', `type="text" maxlength="40" autocomplete="off" spellcheck="false" value="${safe(s.chatId)}" aria-describedby="k-tg-chat-help"`), t('chatIdHelp'))}</div>`)}
          ${card(t('timing'), `<div class="card-body k-stack">
            ${switchRow('quietEnabled', t('quiet'), t('quietHelp'), s.quietEnabled)}
            <div class="k-grid-2" data-quiet>${field('k-tg-quiet-start', t('quietStart'), input('k-tg-quiet-start', 'quietStart', `type="time" required value="${safe(s.quietStart)}"`))}
              ${field('k-tg-quiet-end', t('quietEnd'), input('k-tg-quiet-end', 'quietEnd', `type="time" required value="${safe(s.quietEnd)}"`))}</div>
            ${switchRow('includeEmail', t('includeEmail'), t('includeEmailHelp'), s.includeEmail)}
            <p class="k-callout is-info">${safe(t('privacy'))}</p></div>`)}
        </div>
        ${card(t('what'), `<div class="card-body k-stack">${Object.keys(GROUPS).map(events).join('')}</div>`)}
        <p class="k-error" role="alert"></p>
        ${manage ? `<div class="k-actions"><button class="btn btn-primary" type="submit">${safe(t('save'))}</button></div>` : ''}
      </form>
      ${card(t('recent'), status.recent.length ? table([t('type'), t('status'), t('queuedAt'), t('result')], status.recent.map(row => `<tr>
          <td>${safe(t('event_' + row.event))}</td>
          <td>${badge(t('status_' + row.status), tones[row.status] || 'neutral')}</td>
          <td>${safe(formatDate(row.createdAt))}</td>
          <td>${safe(row.error || (row.sentAt ? t('deliveredAt', {date: formatDate(row.sentAt)}) : t('waiting')))}</td></tr>`)) : empty(t('noMessages'), t('noMessagesHelp')),
        t('counts', {sent: number(status.counts.sent), pending: number(status.counts.pending), failed: number(status.counts.failed)}))}
    </div>`;

    labelTables();
    const form = root.querySelector('form');
    readOnly(form, manage);
    const quiet = () => { form.querySelector('[data-quiet]').hidden = !form.elements.quietEnabled.checked; };
    form.elements.quietEnabled.addEventListener('change', quiet);
    quiet();
    form.onsubmit = async event => {
      event.preventDefault();
      if (!form.reportValidity()) return;
      const fields = form.elements;
      const body = {version: s.version, enabled: fields.enabled.checked, token: fields.token.value.trim(), chatId: fields.chatId.value.trim(),
        events: Object.fromEntries(EVENTS.map(key => [key, fields['event_' + key].checked])), errorLevel: fields.errorLevel.value,
        reportTime: fields.reportTime.value, quietEnabled: fields.quietEnabled.checked, quietStart: fields.quietStart.value,
        quietEnd: fields.quietEnd.value, includeEmail: fields.includeEmail.checked};
      const button = form.querySelector('[type=submit]');
      const error = form.querySelector('.k-error');
      error.textContent = '';
      busy(button, true, t('saving'));
      const result = await api('/api/admin/telegram/settings', {method: 'PUT', body: JSON.stringify(body)});
      busy(button, false);
      if (result.cancelled) return;
      if (!result.success) { error.textContent = result.message || t('notSaved'); return; }
      toast(t('saved'));
      telegram();
    };
    root.querySelectorAll('[data-action]').forEach(button => button.onclick = async () => {
      const key = button.dataset.action;
      busy(button, true, t('sending'));
      const result = await api('/api/admin/telegram/' + key, {method: 'POST', body: '{}'});
      busy(button, false);
      if (result.cancelled) return;
      if (!result.success) toast(t('notSent'), result.message || '', 'error');
      else if (result.failed) toast(t('notSent'), t('seeRecent'), 'error');
      else toast(key === 'test' ? t('testSent') : t('sentCount', {count: number(result.sent)}));
      // Keep anything typed but not yet saved.
      if (form.dataset.liveDirty !== 'true') await telegram();
      root.querySelector(`[data-action="${key}"]`)?.focus();
    });
    context.stamp();
  }

  return {views: {telegram}};
};
