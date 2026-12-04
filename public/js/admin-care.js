/* Admin v3 phase A9: support requests (queues, response targets, saved replies, internal notes) and feedback triage. */
window.ReGenAdminCare = context => {
  const {root, api, safe, formatDate, toast, sheet} = context;
  const t = (key, values = {}) => Object.entries(values).reduce(
    (text, [name, value]) => text.replaceAll('{' + name + '}', String(value)),
    ReGenText.get('care.' + key, key));
  const number = value => new Intl.NumberFormat(ReGenText.locale).format(Number(value || 0));
  const badge = (label, tone) => `<span class="badge k-badge is-${tone}">${safe(label)}</span>`;
  const labelTables = (scope = root) => scope.querySelectorAll('.k-table').forEach(table => {
    const headers = [...table.tHead.rows[0].cells].map(cell => cell.textContent.trim());
    for (const row of table.tBodies[0].rows) [...row.cells].forEach((cell, index) => {
      cell.dataset.label = headers[index] || '';
      if (index && !cell.classList.contains('k-cell-actions') && cell.childNodes.length > 1) { const wrap = document.createElement('div'); wrap.append(...cell.childNodes); cell.append(wrap); }
    });
  });
  const pager = (page, pages) => pages > 1 ? `<nav class="card-body k-pager"><button type="button" class="btn btn-secondary" data-page="${page - 1}"${page <= 1 ? ' disabled' : ''}>${safe(t('previous'))}</button><span class="k-muted">${safe(t('pageOf', {page, pages}))}</span><button type="button" class="btn btn-secondary" data-page="${page + 1}"${page >= pages ? ' disabled' : ''}>${safe(t('next'))}</button></nav>` : '';
  const STATUSES = ['open', 'in_progress', 'waiting_user', 'resolved', 'closed'];
  const PRIORITIES = ['urgent', 'high', 'normal', 'low'];
  const CATEGORIES = ['account', 'ai', 'resume', 'cover_letter', 'billing', 'technical', 'other'];
  const statusTone = {open: 'info', in_progress: 'warning', waiting_user: 'neutral', resolved: 'success', closed: 'neutral'};
  const priorityTone = {urgent: 'danger', high: 'warning', normal: 'neutral', low: 'neutral'};
  const slaTone = {on_track: 'success', due_soon: 'warning', breached: 'danger', met: 'success', late: 'danger'};
  const option = (value, label, selected) => `<option value="${safe(value)}"${String(selected ?? '') === String(value) ? ' selected' : ''}>${safe(label)}</option>`;
  const relative = value => {
    if (!value) return '';
    const minutes = Math.round((new Date(value.replace(' ', 'T') + 'Z') - Date.now()) / 60000);
    const abs = Math.abs(minutes);
    const amount = abs < 60 ? t('minutes', {count: abs}) : abs < 2880 ? t('hours', {count: Math.round(abs / 60)}) : t('days', {count: Math.round(abs / 1440)});
    return minutes >= 0 ? t('inTime', {time: amount}) : t('agoTime', {time: amount});
  };
  const slaBadge = sla => sla ? badge(t('sla_' + sla.state), slaTone[sla.state] || 'neutral') : '';

  /* ---------- Support queue ---------- */
  const filters = {queue: 'needs_reply', search: '', priority: '', category: '', assignee: '', sort: 'due', page: 1};
  let openTicket = null, config = null;
  const drafts = new Map();

  async function support() {
    const ticketId = Number(new URLSearchParams(location.search).get('ticket') || 0);
    if (ticketId) return ticket(ticketId);
    openTicket = null;
    const query = new URLSearchParams(Object.entries(filters).filter(([, v]) => v !== '' && v !== null));
    const data = await api('/api/admin/tickets?' + query);
    if (context.active() !== 'support') return;
    if (!data.success) return context.fail(data.message);
    const pages = Math.max(1, Math.ceil(data.total / data.pageSize));
    const counted = key => data.counts[key] !== undefined ? ` <span class="k-count-pill">${number(data.counts[key])}</span>` : '';
    root.innerHTML = `
      <div class="k-toolbar"><div class="k-segmented" role="group" aria-label="${safe(t('queue'))}">${['needs_reply', 'mine', 'unassigned', 'breached', 'waiting', 'done', 'all'].map(q => `<button type="button" data-queue="${q}" aria-pressed="${filters.queue === q}">${safe(t('queue_' + q))}${counted(q)}</button>`).join('')}</div>
        ${context.can('support.manage') ? `<button type="button" class="btn btn-secondary" data-settings>${safe(t('settings'))}</button>` : ''}</div>
      <section class="card custom-card"><form class="card-body k-filter-grid" data-filters novalidate>
        <div><label class="form-label" for="k-s-search">${safe(t('search'))}</label><input class="form-control" id="k-s-search" name="search" type="search" maxlength="100" value="${safe(filters.search)}" placeholder="${safe(t('searchExample'))}"></div>
        <div><label class="form-label" for="k-s-priority">${safe(t('priority'))}</label><select class="form-select" id="k-s-priority" name="priority">${option('', t('any'), filters.priority)}${PRIORITIES.map(p => option(p, t('priority_' + p), filters.priority)).join('')}</select></div>
        <div><label class="form-label" for="k-s-category">${safe(t('category'))}</label><select class="form-select" id="k-s-category" name="category">${option('', t('any'), filters.category)}${CATEGORIES.map(c => option(c, t('category_' + c), filters.category)).join('')}</select></div>
        <div><label class="form-label" for="k-s-assignee">${safe(t('assignee'))}</label><select class="form-select" id="k-s-assignee" name="assignee">${option('', t('anyone'), filters.assignee)}${data.assignees.map(a => option(a.id, a.first_name + ' ' + a.last_name, filters.assignee)).join('')}</select></div>
        <div><label class="form-label" for="k-s-sort">${safe(t('sort'))}</label><select class="form-select" id="k-s-sort" name="sort">${['due', 'updated', 'oldest'].map(s => option(s, t('sort_' + s), filters.sort)).join('')}</select></div>
        <div class="k-actions is-start k-filter-actions"><button class="btn btn-primary" type="submit">${safe(t('apply'))}</button><button class="btn btn-secondary" type="button" data-clear>${safe(t('clear'))}</button></div>
      </form>
      <p class="card-body k-muted k-result-count" role="status">${safe(t('resultCount', {count: number(data.total)}))}</p>
      ${data.items.length ? `<div class="table-responsive"><table class="table k-table"><thead><tr><th scope="col">${safe(t('request'))}</th><th scope="col">${safe(t('priority'))}</th><th scope="col">${safe(t('status'))}</th><th scope="col">${safe(t('target'))}</th><th scope="col">${safe(t('assignee'))}</th><th scope="col"><span class="visually-hidden">${safe(t('actions'))}</span></th></tr></thead><tbody>
        ${data.items.map(i => `<tr><td><strong>#${Number(i.id)} ${safe(i.subject)}</strong><p class="k-muted">${safe(i.first_name + ' ' + i.last_name)} · ${safe(t('category_' + i.category))}${i.last_author === 'user' && ['open', 'in_progress'].includes(i.status) ? ' · ' + safe(t('userReplied', {time: relative(i.last_message_at)})) : ''}</p></td>
          <td>${badge(t('priority_' + i.priority), priorityTone[i.priority])}</td>
          <td>${badge(t('status_' + i.status), statusTone[i.status])}</td>
          <td>${slaBadge(i.sla)}${i.sla.nextDue ? `<p class="k-muted">${safe(t(i.first_response_at ? 'resolveBy' : 'replyBy', {time: relative(i.sla.nextDue)}))}</p>` : ''}</td>
          <td>${i.assignee_name ? safe(i.assignee_name) : `<span class="k-muted">${safe(t('unassigned'))}</span>`}</td>
          <td class="k-cell-actions"><a class="btn btn-secondary btn-sm" href="/admin/support?ticket=${Number(i.id)}" data-open="${Number(i.id)}">${safe(t('open'))}</a></td></tr>`).join('')}
      </tbody></table></div>` : `<div class="card-body k-empty"><p><strong>${safe(t('empty_' + data.queue))}</strong></p><p class="k-muted">${safe(t('emptyHelp'))}</p></div>`}
      ${pager(data.page, pages)}</section>`;
    labelTables();
    root.querySelectorAll('[data-queue]').forEach(button => button.onclick = () => { filters.queue = button.dataset.queue; filters.page = 1; support(); });
    const form = root.querySelector('[data-filters]');
    form.onsubmit = event => { event.preventDefault(); for (const k of ['search', 'priority', 'category', 'assignee', 'sort']) filters[k] = form.elements[k].value.trim(); filters.page = 1; support(); };
    root.querySelector('[data-clear]').onclick = () => { Object.assign(filters, {search: '', priority: '', category: '', assignee: '', sort: 'due', page: 1}); support(); };
    root.querySelectorAll('[data-page]').forEach(button => button.onclick = () => { filters.page = Number(button.dataset.page); support(); });
    root.querySelectorAll('[data-open]').forEach(link => link.onclick = event => { if (event.button || event.metaKey || event.ctrlKey) return; event.preventDefault(); history.pushState(null, '', link.getAttribute('href')); ticket(Number(link.dataset.open)); });
    root.querySelector('[data-settings]')?.addEventListener('click', settings);
    context.stamp();
  }

  /* ---------- One request ---------- */
  async function ticket(id, messagePage = 1, live = false) {
    const existing = root.querySelector('form[data-reply]');
    // Keep only unsent text (and its note switch) as a draft; a sent reply never comes back.
    if (existing && openTicket?.id === id && existing.body.value.trim()) drafts.set(id, {body: existing.body.value, internalNote: existing.internalNote.checked});
    const meta = root.querySelector('form[data-meta]');
    const [data, conf] = await Promise.all([api(`/api/admin/tickets/${id}?messagePage=${messagePage}`), config ? Promise.resolve({success: true, configuration: config}) : api('/api/admin/tickets/configuration')]);
    if (context.active() !== 'support') return;
    if (!data.success) return context.fail(data.message);
    if (conf.success) config = conf.configuration;
    // A live update must never discard changes being made to status, priority or assignee.
    if (live && meta?.dataset.liveDirty === 'true') {
      root.querySelector('[data-thread]').innerHTML = thread(data.messages);
      if (!root.querySelector('.live-update-note')) meta.insertAdjacentHTML('beforebegin', `<p class="k-callout is-info live-update-note">${safe(t('liveUpdated'))}</p>`);
      return;
    }
    const tk = data.ticket;
    openTicket = tk;
    const manage = context.can('support.manage');
    const closed = tk.status === 'closed';
    const replies = (config?.replies || []).map((r, i) => ({...r, index: i})).sort((a, b) => (a.language === tk.language ? -1 : 0) - (b.language === tk.language ? -1 : 0));
    const paging = data.messagePagination;
    root.innerHTML = `
      <div class="k-row"><span class="k-back"><a class="k-link" href="/admin/support" data-back>${safe(t('backToQueue'))}</a></span><span class="k-muted">${safe(t('opened', {date: formatDate(tk.created_at)}))}</span></div>
      <section class="card custom-card"><div class="card-body k-stack"><h2 class="k-subtitle mb-0">#${Number(tk.id)} ${safe(tk.subject)}</h2>
        <div class="k-row is-start">${badge(t('status_' + tk.status), statusTone[tk.status])} ${badge(t('priority_' + tk.priority), priorityTone[tk.priority])} ${slaBadge(tk.sla)} <span class="k-muted">${safe(t('category_' + tk.category))}</span></div></div></section>
      <div class="k-care-layout">
        <div class="k-stack">
          <section class="card custom-card"><div class="card-header"><h3 class="card-title">${safe(t('conversation'))}</h3></div><div class="card-body">
            ${paging.pages > 1 ? `<div class="k-row"><button type="button" class="btn btn-secondary btn-sm" data-older${paging.page >= paging.pages ? ' disabled' : ''}>${safe(t('older'))}</button><span class="k-muted">${safe(t('pageOf', {page: paging.page, pages: paging.pages}))}</span><button type="button" class="btn btn-secondary btn-sm" data-newer${paging.page <= 1 ? ' disabled' : ''}>${safe(t('newer'))}</button></div>` : ''}
            <ol class="k-thread" data-thread>${thread(data.messages)}</ol></div></section>
          ${closed ? `<section class="card custom-card"><div class="card-body k-row"><p class="mb-0">${safe(t('closedHelp'))}</p>${manage ? `<button type="button" class="btn btn-primary" data-reopen>${safe(t('reopen'))}</button>` : ''}</div></section>`
            : manage ? `<form class="card custom-card" data-reply novalidate><div class="card-body k-stack">
              <h3 class="k-subtitle mb-0">${safe(t('reply'))}</h3>
              ${replies.length ? `<div><label class="form-label" for="k-t-saved">${safe(t('savedReply'))}</label><select class="form-select" id="k-t-saved" data-saved>${option('', t('chooseSaved'))}${replies.map(r => option(r.index, r.title + (r.language !== 'en' ? ' (' + t('language_' + r.language) + ')' : ''))).join('')}</select><p class="k-muted">${safe(t('savedHelp'))}</p></div>` : ''}
              <div><label class="form-label" for="k-t-body">${safe(t('message'))}</label><textarea class="form-control" id="k-t-body" name="body" rows="6" maxlength="10000"${tk.language ? ` lang="${safe(tk.language)}"` : ''}></textarea>${tk.language === 'ms' ? `<p class="k-muted">${safe(t('prefersMalay'))}</p>` : ''}</div>
              <label class="form-check form-switch k-check"><input class="form-check-input" type="checkbox" role="switch" name="internalNote"> <span><strong>${safe(t('internalNote'))}</strong><span class="k-muted d-block">${safe(t('internalNoteHelp'))}</span></span></label>
              <div class="k-grid-2"><div><label class="form-label" for="k-t-after">${safe(t('statusAfter'))}</label><select class="form-select" id="k-t-after" name="status">${STATUSES.map(s => option(s, t('status_' + s), tk.status === 'open' ? 'waiting_user' : tk.status)).join('')}</select></div></div>
              <p class="k-error" role="alert"></p>
              <div class="k-actions"><button class="btn btn-primary" type="submit" data-send>${safe(t('sendReply'))}</button></div></div></form>` : ''}
        </div>
        <aside class="k-stack">
          <form class="card custom-card" data-meta novalidate><div class="card-body k-stack"><h3 class="k-subtitle mb-0">${safe(t('details'))}</h3>
            <div><label class="form-label" for="k-t-status">${safe(t('status'))}</label><select class="form-select" id="k-t-status" name="status"${closed || !manage ? ' disabled' : ''}>${STATUSES.map(s => option(s, t('status_' + s), tk.status)).join('')}</select></div>
            <div><label class="form-label" for="k-t-priority">${safe(t('priority'))}</label><select class="form-select" id="k-t-priority" name="priority"${closed || !manage ? ' disabled' : ''}>${PRIORITIES.map(p => option(p, t('priority_' + p), tk.priority)).join('')}</select></div>
            <div><label class="form-label" for="k-t-assignee">${safe(t('assignee'))}</label><select class="form-select" id="k-t-assignee" name="assignedAdminId"${closed || !manage ? ' disabled' : ''}>${option('', t('unassigned'), tk.assigned_admin_id ?? '')}${data.assignees.map(a => option(a.id, a.first_name + ' ' + a.last_name, tk.assigned_admin_id ?? '')).join('')}</select></div>
            <p class="k-error" role="alert"></p>
            ${manage && !closed ? `<div class="k-actions is-start"><button class="btn btn-secondary" type="submit">${safe(t('saveDetails'))}</button>${!tk.assigned_admin_id ? `<button class="btn btn-secondary" type="button" data-take>${safe(t('takeIt'))}</button>` : ''}</div>` : ''}</div></form>
          <section class="card custom-card"><div class="card-body k-stack"><h3 class="k-subtitle mb-0">${safe(t('targets'))}</h3>
            <dl class="k-facts"><div><dt>${safe(t('firstReply'))}</dt><dd>${slaBadge({state: tk.sla.first})} <span class="k-muted">${safe(tk.first_response_at ? formatDate(tk.first_response_at) : t('dueTime', {time: formatDate(tk.sla.firstDue)}))}</span></dd></div>
            <div><dt>${safe(t('resolution'))}</dt><dd>${slaBadge({state: tk.sla.resolve})} <span class="k-muted">${safe(tk.resolved_at ? formatDate(tk.resolved_at) : t('dueTime', {time: formatDate(tk.sla.resolveDue)}))}</span></dd></div></dl></div></section>
          <section class="card custom-card"><div class="card-body k-stack"><h3 class="k-subtitle mb-0">${safe(t('requester'))}</h3>
            <p class="mb-0"><strong>${safe(tk.first_name + ' ' + tk.last_name)}</strong><br><span class="k-muted">${safe(tk.email)}${tk.language ? ' · ' + safe(t('language_' + tk.language)) : ''}</span></p>
            ${context.can('users.view') ? `<a class="btn btn-secondary btn-sm" href="/admin/users/${Number(tk.user_id)}" data-profile>${safe(t('openAccount'))}</a>` : ''}
            <dl class="k-facts">${[[t('device'), [tk.clientContext?.browser, tk.clientContext?.device, tk.clientContext?.operatingSystem].filter(Boolean).join(' · ')], [t('screen'), tk.clientContext?.width ? tk.clientContext.width + ' × ' + tk.clientContext.height : ''], [t('page'), tk.clientContext?.page]].filter(([, v]) => v).map(([k, v]) => `<div><dt>${safe(k)}</dt><dd>${safe(v)}</dd></div>`).join('') || `<p class="k-muted">${safe(t('noContext'))}</p>`}</dl>
            ${(data.recentSignIns || []).length ? `<details class="k-details"><summary>${safe(t('recentSignIns'))}</summary><ul class="k-list">${data.recentSignIns.map(s => `<li><span>${safe(formatDate(s.at))}</span><span class="k-muted">${safe([s.client?.browser, s.client?.device].filter(Boolean).join(' · '))}</span></li>`).join('')}</ul></details>` : ''}</div></section>
        </aside>
      </div>`;
    const reply = root.querySelector('form[data-reply]');
    if (reply) {
      const draft = drafts.get(id);
      if (draft) { reply.body.value = draft.body; reply.internalNote.checked = draft.internalNote; }
      const syncNote = () => { reply.querySelector('[data-send]').textContent = reply.internalNote.checked ? t('addNote') : t('sendReply'); reply.status.closest('div').hidden = reply.internalNote.checked; reply.classList.toggle('is-note', reply.internalNote.checked); };
      reply.internalNote.onchange = syncNote; syncNote();
      reply.querySelector('[data-saved]')?.addEventListener('change', event => {
        const chosen = config.replies[Number(event.target.value)];
        if (!chosen) return;
        const text = chosen.body.replaceAll('{firstName}', tk.first_name).replaceAll('{ticket}', '#' + tk.id);
        reply.body.value = reply.body.value.trim() ? reply.body.value.trimEnd() + '\n\n' + text : text;
        reply.body.focus(); event.target.value = ''; reply.dataset.liveDirty = 'true';
      });
      reply.onsubmit = async event => {
        event.preventDefault();
        const error = reply.querySelector('.k-error'); error.textContent = '';
        if (!reply.body.value.trim()) { error.textContent = t('writeSomething'); reply.body.focus(); return; }
        const note = reply.internalNote.checked;
        const body = {body: reply.body.value, internalNote: note, status: note ? tk.status : reply.status.value, priority: tk.priority, assignedAdminId: tk.assigned_admin_id ? Number(tk.assigned_admin_id) : null, version: Number(tk.version)};
        const button = reply.querySelector('[data-send]'); button.disabled = true;
        const result = await api('/api/admin/tickets/' + id, {method: 'PATCH', body: JSON.stringify(body)});
        button.disabled = false;
        if (!result.success) { error.textContent = result.message || t('failed'); return; }
        drafts.delete(id); reply.reset(); toast(note ? t('noteAdded') : t('replySent')); ticket(id);
      };
    }
    const meta2 = root.querySelector('form[data-meta]');
    const saveMeta = async assignTo => {
      const error = meta2.querySelector('.k-error'); error.textContent = '';
      const body = {body: '', internalNote: false, status: meta2.status.value, priority: meta2.priority.value, assignedAdminId: assignTo !== undefined ? assignTo : (meta2.assignedAdminId.value ? Number(meta2.assignedAdminId.value) : null), version: Number(tk.version)};
      const result = await api('/api/admin/tickets/' + id, {method: 'PATCH', body: JSON.stringify(body)});
      if (!result.success) { error.textContent = result.message || t('failed'); return; }
      toast(t('detailsSaved')); ticket(id);
    };
    meta2.onsubmit = event => { event.preventDefault(); saveMeta(); };
    root.querySelector('[data-take]')?.addEventListener('click', () => saveMeta(Number(context.admin?.()?.id || 0) || null));
    root.querySelector('[data-reopen]')?.addEventListener('click', () => context.openConfirmation({title: t('reopenTitle', {id}), message: t('reopenMessage'), submitLabel: t('reopen'), type: 'standard',
      onConfirm: async () => { const result = await api(`/api/admin/tickets/${id}/reopen`, {method: 'POST', body: JSON.stringify({version: Number(tk.version)})}); if (!result.success) throw new Error(result.message || t('failed')); toast(t('reopened')); ticket(id); }}));
    root.querySelector('[data-older]')?.addEventListener('click', () => ticket(id, paging.page + 1));
    root.querySelector('[data-newer]')?.addEventListener('click', () => ticket(id, paging.page - 1));
    root.querySelector('[data-back]').onclick = event => { if (event.button || event.metaKey || event.ctrlKey) return; event.preventDefault(); history.pushState(null, '', '/admin/support'); support(); };
    root.querySelector('[data-profile]')?.addEventListener('click', event => { if (event.button || event.metaKey || event.ctrlKey) return; event.preventDefault(); history.pushState(null, '', `/admin/users/${tk.user_id}`); context.show('users'); });
    if (!live) root.querySelector('h2')?.focus?.();
    context.stamp();
  }

  const thread = messages => messages.map(m => {
    const kind = Number(m.internal_note) ? 'note' : m.author_type === 'admin' ? 'staff' : 'user';
    const who = kind === 'note' ? t('internalNoteBy', {name: m.author_name || t('team')}) : kind === 'staff' ? (m.author_name || t('team')) : t('requesterLabel');
    return `<li class="k-message is-${kind}"><div class="k-row"><strong>${safe(who)}</strong><time class="k-muted" datetime="${safe(m.created_at)}">${safe(formatDate(m.created_at))}</time></div>${m.body ? `<p class="k-message-body">${safe(m.body)}</p>` : ''}${window.ReGenAttachments?.render(m.attachments || []) || ''}</li>`;
  }).join('') || `<li class="k-muted">${safe(t('noMessages'))}</li>`;

  /* ---------- Support settings: response targets and saved replies ---------- */
  async function settings() {
    const result = await api('/api/admin/tickets/configuration');
    if (!result.success) return toast(t('failed'), result.message || '', 'danger');
    const c = result.configuration;
    const form = document.createElement('form');
    form.className = 'k-stack'; form.noValidate = true;
    const replyRow = (r = {title: '', body: '', language: 'en'}) => `<fieldset class="k-reply-row k-stack"><legend class="visually-hidden">${safe(t('savedReply'))}</legend>
      <div class="k-grid-2"><div><label class="form-label">${safe(t('replyTitle'))}<input class="form-control" data-title maxlength="100" value="${safe(r.title)}"></label></div>
      <div><label class="form-label">${safe(t('language'))}<select class="form-select" data-language>${['en', 'ms'].map(l => option(l, t('language_' + l), r.language)).join('')}</select></label></div></div>
      <div><label class="form-label">${safe(t('message'))}<textarea class="form-control" data-body rows="4" maxlength="3000">${safe(r.body)}</textarea></label></div>
      <div class="k-actions is-start"><button type="button" class="btn btn-secondary btn-sm" data-remove>${safe(t('removeReply'))}</button></div></fieldset>`;
    form.innerHTML = `
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('targets'))}</h3><p class="k-muted">${safe(t('targetsHelp'))}</p>
        <div class="table-responsive"><table class="table k-table"><thead><tr><th scope="col">${safe(t('priority'))}</th><th scope="col">${safe(t('firstReplyHours'))}</th><th scope="col">${safe(t('resolutionHours'))}</th></tr></thead><tbody>
          ${PRIORITIES.map(p => `<tr><td><strong>${safe(t('priority_' + p))}</strong></td><td><label class="visually-hidden" for="k-sla-${p}-f">${safe(t('firstReplyHours'))} · ${safe(t('priority_' + p))}</label><input class="form-control k-num-input" id="k-sla-${p}-f" name="${p}-first" type="number" inputmode="numeric" min="1" max="720" step="1" required value="${Number(c.sla[p].first)}"></td>
            <td><label class="visually-hidden" for="k-sla-${p}-r">${safe(t('resolutionHours'))} · ${safe(t('priority_' + p))}</label><input class="form-control k-num-input" id="k-sla-${p}-r" name="${p}-resolve" type="number" inputmode="numeric" min="1" max="2160" step="1" required value="${Number(c.sla[p].resolve)}"></td></tr>`).join('')}
        </tbody></table></div></section>
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('welcome'))}</h3>
        <div><label class="form-label" for="k-set-msg">${safe(t('welcomeLabel'))}</label><textarea class="form-control" id="k-set-msg" name="message" rows="3" maxlength="500" required>${safe(c.message)}</textarea><p class="k-muted">${safe(t('welcomeHelp'))}</p></div></section>
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('savedReplies'))}</h3><p class="k-muted">${safe(t('savedRepliesHelp'))}</p>
        <div class="k-stack" data-replies>${c.replies.map(replyRow).join('')}</div>
        <div class="k-actions is-start"><button type="button" class="btn btn-secondary" data-add>${safe(t('addReply'))}</button></div></section>
      <p class="k-error" role="alert"></p>
      <div class="k-actions k-sticky-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(t('saveSettings'))}</button></div>`;
    const view = sheet(t('settingsTitle'), form, {wide: true});
    labelTables(form);
    form.querySelector('[data-cancel]').onclick = view.requestClose;
    const list = form.querySelector('[data-replies]');
    const bind = () => list.querySelectorAll('[data-remove]').forEach(b => b.onclick = () => { b.closest('fieldset').remove(); form.dispatchEvent(new Event('input')); });
    form.querySelector('[data-add]').onclick = () => {
      if (list.children.length >= 50) { form.querySelector('.k-error').textContent = t('tooManyReplies'); return; }
      list.insertAdjacentHTML('beforeend', replyRow()); bind(); list.lastElementChild.querySelector('[data-title]').focus();
    };
    bind();
    form.onsubmit = async event => {
      event.preventDefault();
      const error = form.querySelector('.k-error'); error.textContent = '';
      if (!form.checkValidity()) return form.reportValidity();
      const sla = Object.fromEntries(PRIORITIES.map(p => [p, {first: Number(form.elements[p + '-first'].value), resolve: Number(form.elements[p + '-resolve'].value)}]));
      if (PRIORITIES.some(p => sla[p].resolve < sla[p].first)) { error.textContent = t('resolveAfterFirst'); return; }
      const replies = [...list.querySelectorAll('fieldset')].map(f => ({title: f.querySelector('[data-title]').value.trim(), body: f.querySelector('[data-body]').value.trim(), language: f.querySelector('[data-language]').value}));
      if (replies.some(r => !r.title || !r.body)) { error.textContent = t('replyIncomplete'); return; }
      const saved = await api('/api/admin/tickets/configuration', {method: 'PUT', body: JSON.stringify({sla, message: form.message.value, replies, version: c.version})});
      if (!saved.success) { error.textContent = saved.message || t('failed'); return; }
      config = null; view.close(); toast(t('settingsSaved'));
      if (context.active() === 'support') openTicket ? ticket(openTicket.id) : support();
    };
  }

  /* ---------- Feedback triage ---------- */
  const fb = {status: 'new', area: '', rating: '', search: '', page: 1};
  const fbTone = {new: 'info', reviewed: 'neutral', planned: 'warning', resolved: 'success'};
  const yearAgo = () => new Date(Date.now() - 364 * 86400000).toISOString().slice(0, 10);
  async function feedback() {
    const query = new URLSearchParams({...Object.fromEntries(Object.entries(fb).filter(([, v]) => v !== '')), from: yearAgo(), to: new Date().toISOString().slice(0, 10)});
    const data = await api('/api/admin/feedback?' + query);
    if (context.active() !== 'feedback') return;
    if (!data.success) return context.fail(data.message);
    const pages = Math.max(1, Math.ceil(data.total / 25));
    const stars = n => '★'.repeat(Number(n)) + '☆'.repeat(5 - Number(n));
    root.innerHTML = `
      <div class="k-toolbar"><div class="k-segmented" role="group" aria-label="${safe(t('status'))}">${['new', 'reviewed', 'planned', 'resolved', ''].map(s => `<button type="button" data-fb-status="${s}" aria-pressed="${fb.status === s}">${safe(t(s ? 'fb_' + s : 'all'))}${s ? ` <span class="k-count-pill">${number(data.counts[s])}</span>` : ''}</button>`).join('')}</div>
        ${context.can('feedback.manage') ? `<button type="button" class="btn btn-secondary" data-policy>${safe(t('rewards'))}</button>` : ''}</div>
      <section class="card custom-card"><form class="card-body k-filter-grid" data-filters novalidate>
        <div><label class="form-label" for="k-f-search">${safe(t('search'))}</label><input class="form-control" id="k-f-search" name="search" type="search" maxlength="100" value="${safe(fb.search)}" placeholder="${safe(t('fbSearchExample'))}"></div>
        <div><label class="form-label" for="k-f-area">${safe(t('area'))}</label><select class="form-select" id="k-f-area" name="area">${option('', t('any'), fb.area)}${['overall', 'resume', 'ai', 'templates', 'downloads', 'cover_letters', 'account', 'support'].map(a => option(a, t('area_' + a), fb.area)).join('')}</select></div>
        <div><label class="form-label" for="k-f-rating">${safe(t('rating'))}</label><select class="form-select" id="k-f-rating" name="rating">${option('', t('any'), fb.rating)}${['low', 'mid', 'high'].map(r => option(r, t('rating_' + r), fb.rating)).join('')}</select></div>
        <div class="k-actions is-start k-filter-actions"><button class="btn btn-primary" type="submit">${safe(t('apply'))}</button><button class="btn btn-secondary" type="button" data-clear>${safe(t('clear'))}</button></div>
      </form>
      <p class="card-body k-muted k-result-count" role="status">${safe(t('fbCount', {count: number(data.total)}))}</p>
      ${data.items.length ? `<ul class="k-list k-feedback-list">${data.items.map(f => `<li><div class="k-stack k-gap-1"><div class="k-row is-start"><span class="k-stars" aria-label="${safe(t('ratingOf', {count: f.rating}))}">${stars(f.rating)}</span>${badge(t('fb_' + f.status), fbTone[f.status])}<span class="k-muted">${safe(t('area_' + f.area))} · ${safe(formatDate(f.created_at))}</span></div>
          <p class="k-message-body mb-0">${safe(f.comment)}</p><p class="k-muted mb-0">${safe(f.first_name + ' ' + f.last_name)}${f.admin_note ? ' · ' + safe(t('noteLabel', {note: f.admin_note})) : ''}</p></div>
          <button type="button" class="btn btn-secondary btn-sm" data-review="${Number(f.id)}">${safe(context.can('feedback.manage') ? t('review') : t('view'))}</button></li>`).join('')}</ul>`
        : `<div class="card-body k-empty"><p><strong>${safe(t('fbEmpty'))}</strong></p></div>`}
      ${pager(fb.page, pages)}</section>`;
    root.querySelectorAll('[data-fb-status]').forEach(b => b.onclick = () => { fb.status = b.dataset.fbStatus; fb.page = 1; feedback(); });
    const form = root.querySelector('[data-filters]');
    form.onsubmit = event => { event.preventDefault(); for (const k of ['search', 'area', 'rating']) fb[k] = form.elements[k].value.trim(); fb.page = 1; feedback(); };
    root.querySelector('[data-clear]').onclick = () => { Object.assign(fb, {area: '', rating: '', search: '', page: 1}); feedback(); };
    root.querySelectorAll('[data-page]').forEach(b => b.onclick = () => { fb.page = Number(b.dataset.page); feedback(); });
    root.querySelectorAll('[data-review]').forEach(b => b.onclick = () => review(data.items.find(f => Number(f.id) === Number(b.dataset.review))));
    root.querySelector('[data-policy]')?.addEventListener('click', () => policy(data.policy));
    context.stamp();
  }

  async function review(item) {
    const manage = context.can('feedback.manage');
    const form = document.createElement('form');
    form.className = 'k-stack'; form.noValidate = true;
    form.innerHTML = `<div class="k-row is-start"><span class="k-stars">${'★'.repeat(Number(item.rating))}${'☆'.repeat(5 - Number(item.rating))}</span><span class="k-muted">${safe(t('area_' + item.area))} · ${safe(formatDate(item.created_at))}</span></div>
      ${item.functionality_rating || item.ease_rating ? `<p class="k-muted mb-0">${safe([item.functionality_rating ? t('functionality', {count: item.functionality_rating}) : '', item.ease_rating ? t('ease', {count: item.ease_rating}) : ''].filter(Boolean).join(' · '))}</p>` : ''}
      <blockquote class="k-quote">${safe(item.comment)}</blockquote>
      <p class="k-muted mb-0">${safe(item.first_name + ' ' + item.last_name)} · ${safe(item.email)}</p>
      <fieldset${manage ? '' : ' disabled'}><legend class="form-label">${safe(t('status'))}</legend><div class="k-segmented" role="radiogroup">${['new', 'reviewed', 'planned', 'resolved'].map(s => `<label class="k-seg-radio"><input type="radio" name="status" value="${s}"${item.status === s ? ' checked' : ''}> <span>${safe(t('fb_' + s))}</span></label>`).join('')}</div></fieldset>
      <div><label class="form-label" for="k-fb-note">${safe(t('internalNoteFb'))} <span class="k-muted">${safe(t('optional'))}</span></label><textarea class="form-control" id="k-fb-note" name="note" rows="3" maxlength="5000"${manage ? '' : ' disabled'}>${safe(item.admin_note || '')}</textarea><p class="k-muted">${safe(t('noteHelp'))}</p></div>
      <div data-history><p class="k-muted">${safe(t('loading'))}</p></div>
      <p class="k-error" role="alert"></p>
      <div class="k-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(manage ? t('cancel') : t('close'))}</button>${manage ? `<button class="btn btn-primary" type="submit">${safe(t('saveReview'))}</button>` : ''}</div>`;
    const view = sheet(t('feedbackTitle', {id: item.id}), form);
    form.querySelector('[data-cancel]').onclick = view.requestClose;
    const history = await api(`/api/admin/feedback/${item.id}/reviews`);
    const host = form.querySelector('[data-history]');
    if (host.isConnected) host.innerHTML = history.success && history.items.length ? `<details class="k-details"><summary>${safe(t('history', {count: history.items.length}))}</summary><ul class="k-list">${history.items.map(h => `<li><div><strong>${safe(t('fb_' + h.status))}</strong><p class="k-muted">${safe([h.admin_name, formatDate(h.created_at)].filter(Boolean).join(' · '))}</p>${h.note ? `<p class="k-message-body mb-0">${safe(h.note)}</p>` : ''}</div></li>`).join('')}</ul></details>` : '';
    form.onsubmit = async event => {
      event.preventDefault();
      const result = await api('/api/admin/feedback/' + item.id, {method: 'PATCH', body: JSON.stringify({status: form.querySelector('[name=status]:checked').value, note: form.note.value, version: Number(item.version)})});
      if (!result.success) { form.querySelector('.k-error').textContent = result.message || t('failed'); return; }
      view.close(); toast(t('reviewSaved')); feedback();
    };
  }

  function policy(p) {
    const form = document.createElement('form');
    form.className = 'k-stack'; form.noValidate = true;
    form.innerHTML = `<label class="form-check form-switch k-check"><input class="form-check-input" type="checkbox" role="switch" name="enabled"${p.enabled ? ' checked' : ''}> <span><strong>${safe(t('fbEnabled'))}</strong><span class="k-muted d-block">${safe(t('fbEnabledHelp'))}</span></span></label>
      <label class="form-check form-switch k-check"><input class="form-check-input" type="checkbox" role="switch" name="downloadPrompt"${p.downloadPrompt ? ' checked' : ''}> <span><strong>${safe(t('fbPrompt'))}</strong><span class="k-muted d-block">${safe(t('fbPromptHelp'))}</span></span></label>
      <div class="k-grid-2"><div><label class="form-label" for="k-p-reward">${safe(t('rewardCoin'))}</label><input class="form-control" id="k-p-reward" name="reward" type="number" inputmode="numeric" min="0" max="1000" step="1" required value="${Number(p.reward)}"></div>
      <div><label class="form-label" for="k-p-limit">${safe(t('rewardLimit'))}</label><input class="form-control" id="k-p-limit" name="rewardLimit" type="number" inputmode="numeric" min="0" max="100" step="1" required value="${Number(p.rewardLimit)}"><p class="k-muted">${safe(t('rewardLimitHelp'))}</p></div></div>
      <p class="k-error" role="alert"></p><div class="k-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(t('saveSettings'))}</button></div>`;
    const view = sheet(t('rewards'), form, {compact: true});
    form.querySelector('[data-cancel]').onclick = view.requestClose;
    form.onsubmit = async event => {
      event.preventDefault();
      if (!form.checkValidity()) return form.reportValidity();
      const result = await api('/api/admin/feedback/policy', {method: 'PUT', body: JSON.stringify({enabled: form.enabled.checked, downloadPrompt: form.downloadPrompt.checked, reward: Number(form.reward.value), rewardLimit: Number(form.rewardLimit.value)})});
      if (!result.success) { form.querySelector('.k-error').textContent = result.message || t('failed'); return; }
      view.close(); toast(t('settingsSaved')); feedback();
    };
  }

  // Live updates: keep any unsent reply and changed details while the conversation refreshes.
  const refresh = () => openTicket ? ticket(Number(openTicket.id), 1, true) : support();
  return {views: {support, feedback}, refresh};
};
