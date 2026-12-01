/* Admin v3 phase A11: sales overview, payment history, store presentation, and the packages panel on a user's profile. */
window.ReGenAdminSales = context => {
  const {root, api, safe, formatDate, toast, sheet, openConfirmation} = context;
  const {t, number, money, badge, el, busy, labelTables, table, empty, field, switchRow, readOnly, pager} = window.ReGenAdminKit('sales', context);
  const statusTone = {paid: 'success', refunded: 'neutral', partially_refunded: 'warning', pending: 'info', creating: 'info', failed: 'danger', unavailable: 'danger', link_expired: 'neutral', cancelled: 'neutral'};
  const statusBadge = status => badge(t('status_' + status), statusTone[status] || 'neutral');
  const TABS = ['overview', 'payments', 'presentation'];
  const go = view => event => { if (event.button || event.metaKey || event.ctrlKey) return; event.preventDefault(); context.show(view, true); };
  let filters = {q: '', status: '', days: '', mode: ''}, page = 1, period = {days: '30', mode: ''}, sequence = 0;

  async function sales() {
    const q = new URLSearchParams(location.search);
    const tab = TABS.includes(q.get('tab')) ? q.get('tab') : 'overview';
    const mine = ++sequence;
    const url = tab === 'payments' ? '/api/admin/store/payments?' + new URLSearchParams({...filters, page})
      : tab === 'overview' ? '/api/admin/store/payment-analytics?' + new URLSearchParams(period) : '/api/admin/store?view=settings';
    const data = await api(url);
    if (mine !== sequence || !['sales', 'store'].includes(context.active())) return;
    const head = `<div class="k-toolbar"><div class="k-segmented" role="tablist" aria-label="${safe(t('sections'))}">${TABS.map(k => `<button type="button" role="tab" data-tab="${k}" aria-selected="${k === tab}" aria-pressed="${k === tab}">${safe(t('tab_' + k))}</button>`).join('')}</div></div>`;
    if (!data.success) { root.innerHTML = head + `<p class="k-callout is-warning is-page">${safe(data.message)}</p>`; bindTabs(); return; }
    root.innerHTML = head + (tab === 'overview' ? overview(data) : tab === 'payments' ? payments(data) : presentation(data));
    bindTabs();
    labelTables();
    if (tab === 'overview') bindOverview(); else if (tab === 'payments') bindPayments(); else bindPresentation(data);
    context.stamp();
  }
  const bindTabs = () => root.querySelectorAll('[data-tab]').forEach(button => button.onclick = () => {
    const q = new URLSearchParams(location.search); q.set('tab', button.dataset.tab);
    history.replaceState(null, '', location.pathname + '?' + q); page = 1; sales();
  });

  /* Overview */
  function overview(d) {
    period.mode = d.mode;
    const c = d.checkout, tt = d.totals;
    const setup = c.configured === null ? 'gatewayElsewhere' : c.configured ? (c.mode === 'sandbox' ? 'gatewayTest' : 'gatewayLive') : 'gatewayMissing';
    return `${d.mode === 'sandbox' ? `<p class="k-callout is-warning is-page">${safe(t('testNote'))}</p>` : ''}
      <section class="card custom-card"><div class="card-header"><h2 class="card-title">${safe(t('checkout'))}</h2></div><div class="card-body"><dl class="k-facts">
        <div><dt>${safe(t('gateway'))}</dt><dd>${badge(t(setup), c.configured ? 'success' : c.configured === null ? 'neutral' : 'danger')}</dd></div>
        <div><dt>${safe(t('returnUrl'))}</dt><dd>${c.candidateOrigin ? `<code class="k-code">${safe(c.candidateOrigin + '/payments/result')}</code>` : safe(t('returnUrlHelp'))}</dd></div></dl>
        <p class="k-muted mb-0">${safe(t('verifyHelp'))}</p></div></section>
      <section class="card custom-card"><div class="card-header k-row"><h2 class="card-title">${safe(t('packageSales'))}</h2><a class="btn btn-secondary btn-sm" href="/admin/reports?report=revenue" data-go-report>${safe(t('revenueReport'))}</a></div>
        <form class="card-body k-inline-form" data-period novalidate>
          ${field('k-sp-days', t('period'), `<select class="form-select" id="k-sp-days" name="days">${['7', '30', '90'].map(v => `<option value="${v}"${period.days === v ? ' selected' : ''}>${safe(t('lastDays', {count: v}))}</option>`).join('')}</select>`)}
          ${field('k-sp-mode', t('mode'), `<select class="form-select" id="k-sp-mode" name="mode">${['live', 'sandbox'].map(v => `<option value="${v}"${period.mode === v ? ' selected' : ''}>${safe(t('mode_' + v))}</option>`).join('')}</select>`)}
          <div class="k-actions"><button class="btn btn-secondary" type="submit">${safe(t('show'))}</button></div></form>
        <div class="card-body k-stack"><dl class="k-stats">
          <div class="k-stat"><dt>${safe(t('started'))}</dt><dd>${safe(number(tt.orders))}</dd></div>
          <div class="k-stat"><dt>${safe(t('paid'))}</dt><dd>${safe(number(tt.paid))}</dd></div>
          <div class="k-stat"><dt>${safe(t('completion'))}</dt><dd>${tt.orders ? Math.round(100 * tt.paid / tt.orders) + '%' : '—'}</dd></div>
          <div class="k-stat"><dt>${safe(t('buyers'))}</dt><dd>${safe(number(tt.buyers))}</dd></div>
          ${d.currencies.map(r => `<div class="k-stat"><dt>${safe(t('net', {currency: r.currency}))}</dt><dd>${safe(money(r.net, r.currency))}</dd><p class="k-muted mb-0">${safe(t('grossRefunds', {gross: money(r.gross, r.currency), refunds: money(r.refunds, r.currency)}))}</p></div>`).join('')}</dl></div>
        ${d.packages.length ? table([t('package'), t('paid'), t('gross'), t('refunds'), t('netShort')], d.packages.map(p => `<tr><td><strong>${safe(p.name)}</strong></td><td class="k-num">${safe(number(p.paid))}</td><td class="k-num">${safe(money(p.gross, p.currency))}</td><td class="k-num">${safe(money(p.refunds, p.currency))}</td><td class="k-num">${safe(money(p.net, p.currency))}</td></tr>`)) : empty(t('noSales'))}</section>`;
  }
  function bindOverview() {
    const form = root.querySelector('[data-period]');
    form.onsubmit = event => { event.preventDefault(); period = {days: form.days.value, mode: form.mode.value}; sales(); };
    root.querySelector('[data-go-report]').onclick = event => {
      if (event.button || event.metaKey || event.ctrlKey) return;
      event.preventDefault(); history.pushState(null, '', '/admin/reports?report=revenue'); context.show('reports');
    };
  }

  /* Payment history */
  function payments(d) {
    page = d.page;
    const pages = Math.max(1, Math.ceil(d.total / d.pageSize));
    const statuses = ['paid', 'pending', 'creating', 'failed', 'refunded', 'partially_refunded', 'unavailable', 'link_expired', 'cancelled'];
    return `<section class="card custom-card">
      <form class="card-body k-filter-grid" data-filters role="search" novalidate>
        ${field('k-pf-q', t('search'), `<input class="form-control" id="k-pf-q" name="q" type="search" maxlength="80" value="${safe(filters.q)}" aria-describedby="k-pf-q-help">`, t('searchHelp'))}
        ${field('k-pf-status', t('status'), `<select class="form-select" id="k-pf-status" name="status"><option value="">${safe(t('allStatuses'))}</option>${statuses.map(s => `<option value="${s}"${filters.status === s ? ' selected' : ''}>${safe(t('status_' + s))}</option>`).join('')}</select>`)}
        ${field('k-pf-days', t('period'), `<select class="form-select" id="k-pf-days" name="days"><option value="">${safe(t('allTime'))}</option>${['7', '30', '90'].map(v => `<option value="${v}"${filters.days === v ? ' selected' : ''}>${safe(t('lastDays', {count: v}))}</option>`).join('')}</select>`)}
        ${field('k-pf-mode', t('mode'), `<select class="form-select" id="k-pf-mode" name="mode"><option value="">${safe(t('allModes'))}</option>${['live', 'sandbox'].map(v => `<option value="${v}"${filters.mode === v ? ' selected' : ''}>${safe(t('mode_' + v))}</option>`).join('')}</select>`)}
        <div class="k-filter-actions"><button class="btn btn-primary" type="submit">${safe(t('apply'))}</button><button class="btn btn-secondary" type="button" data-clear>${safe(t('clear'))}</button></div></form>
      ${d.items.length ? `<p class="card-body k-muted mb-0" role="status">${safe(t('showing', {from: number((page - 1) * d.pageSize + 1), to: number((page - 1) * d.pageSize + d.items.length), total: number(d.total)}))}</p>` + table([t('order'), t('account'), t('amount'), t('status')], d.items.map(p => `<tr>
          <td><strong>${safe(p.package)}</strong><p class="k-muted mb-0">${safe(formatDate(p.createdAt))}</p><details class="k-details"><summary>${safe(t('details'))}</summary><dl class="k-facts">
            <div><dt>${safe(t('reference'))}</dt><dd><code class="k-code">${safe(p.reference)}</code></dd></div>
            ${p.paidAt ? `<div><dt>${safe(t('paidAt'))}</dt><dd>${safe(formatDate(p.paidAt))}</dd></div>` : ''}
            <div><dt>${safe(t('requestId'))}</dt><dd><code class="k-code">${safe(p.requestId || '—')}</code></dd></div>
            <div><dt>${safe(t('chargeId'))}</dt><dd><code class="k-code">${safe(p.chargeId || '—')}</code></dd></div></dl></details></td>
          <td>${p.userId ? `<a class="k-link" href="/admin/users/${Number(p.userId)}" data-user="${Number(p.userId)}">${safe(t('accountId', {id: p.userId}))}</a>` : `<span class="k-muted">${safe(t('accountRemoved'))}</span>`}${p.delivered ? `<p class="k-muted mb-0">${safe(t('delivered'))}</p>` : ''}</td>
          <td class="k-num"><strong>${safe(money(p.amountMinor, p.currency))}</strong>${p.refundedMinor ? `<p class="k-muted mb-0">${safe(t('refunded', {amount: money(p.refundedMinor, p.currency)}))}</p>` : ''}</td>
          <td>${statusBadge(p.status)}<p class="k-muted mb-0">${safe(t('mode_' + p.mode))}</p></td></tr>`)) + pager(page, pages)
        : empty(t('noPayments'), t('noPaymentsHelp'))}</section>`;
  }
  function bindPayments() {
    const form = root.querySelector('[data-filters]');
    form.onsubmit = event => { event.preventDefault(); filters = Object.fromEntries(new FormData(form)); page = 1; sales(); };
    form.querySelector('[data-clear]').onclick = () => { filters = {q: '', status: '', days: '', mode: ''}; page = 1; sales(); };
    root.querySelectorAll('[data-page]').forEach(button => button.onclick = () => { page = Number(button.dataset.page); sales(); });
    root.querySelectorAll('[data-user]').forEach(link => link.onclick = event => {
      if (event.button || event.metaKey || event.ctrlKey) return;
      event.preventDefault(); history.pushState(null, '', link.getAttribute('href')); context.show('users');
    });
  }

  /* Store presentation */
  const COLORS = ['emerald', 'gold', 'sapphire', 'amethyst', 'rose', 'slate'];
  function presentation(d) {
    const p = d.policy, manage = context.can('pricing.manage');
    return `<section class="card custom-card"><div class="card-header k-row"><h2 class="card-title">${safe(t('presentation'))}</h2>
        <div class="k-actions"><a class="btn btn-secondary btn-sm" href="${safe(d.presentationLinks.store)}" target="_blank" rel="noopener">${safe(t('openStore'))}</a><a class="btn btn-secondary btn-sm" href="${safe(d.presentationLinks.landing)}" target="_blank" rel="noopener">${safe(t('openLanding'))}</a></div></div>
      <form class="card-body k-stack" data-presentation novalidate>
        <p class="k-muted mb-0">${safe(t('presentationHelp'))}</p>
        <div class="k-switches">${switchRow('enabled', t('publishStore'), t('publishStoreHelp'), p.enabled)}${switchRow('showOnLanding', t('showLanding'), t('showLandingHelp'), p.showOnLanding)}</div>
        ${field('k-st-title', t('heading'), `<input class="form-control" id="k-st-title" name="title" maxlength="100" required value="${safe(p.title)}">`)}
        ${field('k-st-desc', t('intro'), `<input class="form-control" id="k-st-desc" name="description" maxlength="400" value="${safe(p.description)}">`, '', true)}
        ${field('k-st-notice', t('notice'), `<input class="form-control" id="k-st-notice" name="notice" maxlength="300" value="${safe(p.notice)}" aria-describedby="k-st-notice-help">`, t('noticeHelp'), true)}
        ${field('k-st-coin', t('coinColor'), `<select class="form-select" id="k-st-coin" name="coinColor">${COLORS.map(c => `<option value="${c}"${(p.coinColor || 'emerald') === c ? ' selected' : ''}>${safe(t('color_' + c))}</option>`).join('')}</select>`)}
        <p class="k-error" role="alert"></p>
        ${manage ? `<div class="k-actions"><button class="btn btn-primary" type="submit">${safe(t('savePresentation'))}</button></div>` : ''}</form></section>`;
  }
  function bindPresentation(d) {
    const form = root.querySelector('[data-presentation]');
    readOnly(form, context.can('pricing.manage'));
    form.onsubmit = async event => {
      event.preventDefault();
      if (!form.reportValidity()) return;
      const button = form.querySelector('[type=submit]');
      busy(button, true, t('saving'));
      const result = await api('/api/admin/store/policy', {method: 'PUT', body: JSON.stringify({title: form.title.value, description: form.description.value, notice: form.notice.value, enabled: form.enabled.checked, showOnLanding: form.showOnLanding.checked, coinColor: form.coinColor.value, version: d.policy.version})});
      busy(button, false);
      if (result.cancelled) return;
      if (!result.success) { form.querySelector('.k-error').textContent = result.message || t('notSaved'); return; }
      toast(t('presentationSaved')); sales();
    };
  }

  /* ---------- Packages panel on a user's profile ---------- */
  function userPackages(panel, user) {
    let page = 1, data = null, generation = 0;
    const manage = () => context.can('users.packages');
    const endpoint = '/api/admin/users/' + Number(user.id) + '/packages';
    const utc = value => value ? new Date(value + ':00+08:00').toISOString().replace(/\.\d{3}Z$/, 'Z') : null;
    const local = value => value ? new Date(value.replace(' ', 'T') + 'Z').toLocaleString('sv-SE', {timeZone: 'Asia/Kuala_Lumpur'}).slice(0, 16).replace(' ', 'T') : '';
    const rule = price => price.mode === 'free' ? t('rule_free') : price.mode === 'package_only' ? t('rule_package') : price.mode === 'unlock' ? t('rule_unlock', {cost: number(price.cost)}) : t('rule_perUse', {cost: number(price.cost)});
    const featureState = f => !f.enabled ? t('removed') : f.remaining === null ? t(f.unlimited ? 'unlimited' : 'included') : t('usesLeft', {left: number(f.remaining), total: number(f.included)});
    async function load() {
      const mine = ++generation;
      const result = await api(endpoint + '?page=' + page);
      if (!panel.isConnected || mine !== generation) return;
      if (!result.success) { panel.innerHTML = `<section class="card custom-card"><div class="card-body"><p class="k-callout is-warning is-page mb-0">${safe(result.message)}</p></div></section>`; return; }
      data = result;
      const pages = Math.max(1, Math.ceil(data.total / data.pageSize));
      panel.innerHTML = `<section class="card custom-card"><div class="card-header k-row"><h2 class="card-title">${safe(t('packages'))}</h2>${manage() ? `<button type="button" class="btn btn-primary btn-sm" data-add>${safe(t('addPackage'))}</button>` : ''}</div>
        <div class="card-body k-stack"><p class="k-muted mb-0">${safe(t('packagesHelp'))}</p>${manage() ? '' : `<p class="k-muted mb-0">${safe(t('packagesReadOnly'))}</p>`}
        <details class="k-details"><summary>${safe(t('effective'))}</summary><p class="k-muted">${safe(t('effectiveHelp'))}</p><dl class="k-facts">${Object.values(data.prices).map(price => `<div><dt>${safe(price.name)}</dt><dd>${data.controls[price.key === 'cover_letter_create' ? 'cover_letters' : price.key]?.available === false ? safe(t('unavailable')) : safe(rule(price))}</dd></div>`).join('')}</dl></details></div>
        ${data.items.length ? `<ul class="k-list k-grants">${data.items.map(g => `<li><div class="k-grow k-stack">
          <div class="k-row"><div><strong>${safe(g.package_name)}</strong><p class="k-muted mb-0">${safe(t('grantLine', {id: g.id, expiry: g.expires_at ? t('expires', {date: formatDate(g.expires_at)}) : t('noExpiry')}))}</p></div>${badge(t(g.revoked ? 'revoked' : g.expired ? 'expired' : 'active'), g.active ? 'success' : 'neutral')}</div>
          <dl class="k-facts">${g.features.map(f => `<div><dt>${safe(f.name)}${f.tiers ? ` <span class="k-muted">(${safe(f.tiers.map(x => t('tier_' + x)).join(' + '))})</span>` : ''}</dt><dd>${safe(featureState(f))}${f.consumed ? ` <span class="k-muted">· ${safe(t('usedReserved', {count: number(f.consumed)}))}</span>` : ''}</dd></div>`).join('')}</dl>
          <p class="k-muted mb-0">${safe(t('credited', {count: number(g.credited_tokens)}))}${g.reversed_tokens ? ' · ' + safe(t('reversed', {count: number(g.reversed_tokens)})) : ''}</p>
          ${g.revoked ? `<p class="k-muted mb-0">${safe(t('revokedLine', {date: formatDate(g.revoked_at), reason: g.revocation_reason}))}</p>` : ''}
          ${manage() && !g.revoked ? `<div class="k-actions is-start"><button type="button" class="btn btn-secondary btn-sm" data-adjust="${Number(g.id)}">${safe(t('adjust'))}</button><button type="button" class="btn btn-secondary btn-sm" data-replace="${Number(g.id)}">${safe(t('change'))}</button><button type="button" class="btn btn-danger btn-sm" data-revoke="${Number(g.id)}">${safe(t('revoke'))}</button></div>` : ''}</div></li>`).join('')}</ul>` : empty(t('noGrants'))}
        ${pager(page, pages)}</section>`;
      panel.querySelectorAll('[data-page]').forEach(button => button.onclick = () => { page = Number(button.dataset.page); load(); });
      panel.querySelector('[data-add]')?.addEventListener('click', () => choose());
      const find = id => data.items.find(g => g.id === Number(id));
      panel.querySelectorAll('[data-adjust]').forEach(b => b.onclick = () => adjust(find(b.dataset.adjust)));
      panel.querySelectorAll('[data-replace]').forEach(b => b.onclick = () => choose(find(b.dataset.replace)));
      panel.querySelectorAll('[data-revoke]').forEach(b => b.onclick = () => revoke(find(b.dataset.revoke)));
    }
    async function send(form, view, action, grant, body, reference) {
      const button = form.querySelector('[type=submit]');
      busy(button, true, t('saving'));
      const result = await api(grant ? `${endpoint}/${grant.id}/${action}` : endpoint, {method: 'POST', body: JSON.stringify({...body, reason: form.reason.value, reference, ...(grant ? {version: grant.version} : {})})});
      busy(button, false);
      if (result.cancelled) return;
      if (!result.success) { form.querySelector('.k-error').textContent = result.message || t('notSaved'); return; }
      toast(t(action === 'revoke' ? 'revokedToast' : 'packagesSaved'));
      view.close(); load();
    }
    const reasonField = id => field(id, t('reason'), `<input class="form-control" id="${id}" name="reason" maxlength="300" required aria-describedby="${id}-help">`, t('reasonHelp'));
    const formEnd = label => `<p class="k-error" role="alert"></p><div class="k-actions k-sticky-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(label)}</button></div>`;
    function choose(grant = null) {
      const reference = crypto.randomUUID();
      let catalogPage = 1, packages = [], request = 0;
      const form = el(`<form class="k-stack" novalidate>
        <p class="k-muted">${safe(t(grant ? 'changeHelp' : 'addHelp'))}</p>
        ${field('k-g-pkg', t('package'), `<select class="form-select" id="k-g-pkg" name="packageId" required><option value="">${safe(t('loading'))}</option></select>`)}
        <div class="k-pager"><button type="button" class="btn btn-secondary btn-sm" data-cat="-1">${safe(t('previousPackages'))}</button><span class="k-muted" data-cat-status></span><button type="button" class="btn btn-secondary btn-sm" data-cat="1">${safe(t('morePackages'))}</button></div>
        <p class="k-muted mb-0" data-summary role="status"></p>
        <label class="form-check k-check"><input class="form-check-input" type="checkbox" name="includeTokens"${grant ? '' : ' checked'}> <span data-credit></span></label>
        ${grant ? reversal(grant) : ''}
        ${reasonField('k-g-reason')}${formEnd(t(grant ? 'changePackage' : 'addPackage'))}</form>`);
      const view = sheet(grant ? t('changeTitle', {name: grant.package_name}) : t('addPackage'), form);
      form.querySelector('[data-cancel]').onclick = view.requestClose;
      const preview = () => {
        const s = packages.find(p => p.id === Number(form.packageId.value)) || null, tokens = s ? s.tokens + s.bonus_tokens : 0;
        form.querySelector('[data-summary]').textContent = s ? t('summary', {features: number(Object.keys(s.features).length), coin: number(tokens), validity: s.validity_days ? t('days', {count: s.validity_days}) : t('noExpiry')}) : '';
        form.querySelector('[data-credit]').textContent = t(grant ? 'alsoCredit' : 'credit', {count: number(tokens)});
        form.includeTokens.disabled = !tokens;
        form.querySelector('[type=submit]').disabled = !s;
      };
      const catalogue = async () => {
        const mine = ++request;
        form.querySelectorAll('[data-cat]').forEach(b => { b.disabled = true; });
        const result = await api(endpoint + '/catalogue?page=' + catalogPage);
        if (!form.isConnected || mine !== request) return;
        if (!result.success) { form.querySelector('.k-error').textContent = result.message; return; }
        packages = result.items;
        form.packageId.innerHTML = `<option value="">${safe(t('choosePackage'))}</option>` + packages.map(p => `<option value="${p.id}">${safe(p.name)}${p.active ? '' : ' · ' + safe(t('draft'))}</option>`).join('');
        const pages = Math.max(1, Math.ceil(result.total / result.pageSize));
        form.querySelector('[data-cat-status]').textContent = ReGenText.get('kit.pageOf', 'Page {page} of {pages}').replace('{page}', catalogPage).replace('{pages}', pages);
        form.querySelector('[data-cat="-1"]').disabled = catalogPage <= 1;
        form.querySelector('[data-cat="1"]').disabled = catalogPage >= pages;
        preview();
      };
      form.packageId.onchange = preview;
      form.querySelectorAll('[data-cat]').forEach(b => b.onclick = () => { catalogPage = Math.max(1, catalogPage + Number(b.dataset.cat)); catalogue(); });
      form.onsubmit = event => {
        event.preventDefault();
        const s = packages.find(p => p.id === Number(form.packageId.value));
        if (s && form.reportValidity()) send(form, view, grant ? 'replace' : 'add', grant, {packageId: s.id, packageVersion: s.version, includeTokens: form.includeTokens.checked, reverseTokens: form.reverseTokens?.checked || false}, reference);
      };
      catalogue();
    }
    function adjust(grant) {
      const reference = crypto.randomUUID(), existing = Object.fromEntries(grant.features.map(f => [f.key, f]));
      const form = el(`<form class="k-stack" novalidate>
        <p class="k-muted">${safe(t('adjustHelp'))}</p>
        ${field('k-j-exp', t('expiresAt'), `<input class="form-control" id="k-j-exp" name="expiresAt" type="datetime-local" value="${local(grant.expires_at)}" aria-describedby="k-j-exp-help">`, t('expiresHelp'), true)}
        <fieldset class="k-stack"><legend class="form-label">${safe(t('benefits'))}</legend>${Object.values(data.prices).map(price => { const old = existing[price.key]; return `<div class="k-row k-benefit">
          <label class="form-check k-check"><input class="form-check-input" type="checkbox" name="feature_${price.key}"${old?.enabled ? ' checked' : ''}> <span>${safe(price.name)}${old?.consumed ? ` <span class="k-muted d-block">${safe(t('usedReserved', {count: number(old.consumed)}))}</span>` : ''}</span></label>
          ${price.packageMetered ? `<div class="k-inline-field"><select class="form-select" name="allowance_${price.key}" aria-label="${safe(t('allowanceFor', {name: price.name}))}"><option value="limited"${old?.included !== null ? ' selected' : ''}>${safe(t('limited'))}</option><option value="unlimited"${old?.included === null ? ' selected' : ''}>${safe(t('unlimited'))}</option></select><input class="form-control k-num-input" name="uses_${price.key}" type="number" min="${Math.max(1, old?.consumed || 0)}" max="10000" value="${old?.included || Math.max(10, old?.consumed || 0)}" aria-label="${safe(t('usesFor', {name: price.name}))}"></div>` : `<span class="k-muted">${safe(t('access'))}</span>`}</div>`; }).join('')}</fieldset>
        <fieldset class="k-stack" data-tiers><legend class="form-label">${safe(t('templateTiers'))}</legend>${['basic', 'premium'].map(x => `<label class="form-check k-check"><input class="form-check-input" type="checkbox" name="tier_${x}"${(existing.templates?.tiers || ['basic', 'premium']).includes(x) ? ' checked' : ''}> <span>${safe(t('tier_' + x))}</span></label>`).join('')}</fieldset>
        ${reasonField('k-j-reason')}${formEnd(t('saveAccess'))}</form>`);
      const view = sheet(t('adjustTitle', {name: grant.package_name}), form, {wide: true});
      form.querySelector('[data-cancel]').onclick = view.requestClose;
      const refresh = () => {
        for (const price of Object.values(data.prices)) {
          const uses = form['uses_' + price.key]; if (!uses) continue;
          const on = form['feature_' + price.key].checked, limited = form['allowance_' + price.key].value === 'limited';
          form['allowance_' + price.key].disabled = !on; uses.disabled = !on || !limited; uses.required = on && limited; uses.hidden = !limited; uses.closest('.k-inline-field').hidden = !on;
        }
        form.querySelector('[data-tiers]').hidden = !form.feature_templates?.checked;
      };
      form.addEventListener('change', refresh); refresh();
      form.onsubmit = event => {
        event.preventDefault();
        if (!form.reportValidity()) return;
        const features = {};
        for (const price of Object.values(data.prices)) if (form['feature_' + price.key].checked) features[price.key] = price.packageMetered && form['allowance_' + price.key].value === 'limited' ? Number(form['uses_' + price.key].value) : null;
        send(form, view, 'adjust', grant, {features, templateTiers: Object.hasOwn(features, 'templates') ? ['basic', 'premium'].filter(x => form['tier_' + x].checked) : ['basic', 'premium'], expiresAt: utc(form.expiresAt.value)}, reference);
      };
    }
    const reversal = grant => {
      const amount = Math.max(0, grant.credited_tokens - grant.reversed_tokens), canReverse = data.wallet.available >= amount;
      return amount ? `<label class="form-check k-check"><input class="form-check-input" type="checkbox" name="reverseTokens"${canReverse ? '' : ' disabled'}> <span>${safe(t('reverse', {count: number(amount)}))}<span class="k-muted d-block">${safe(t(canReverse ? 'reverseHelp' : 'reverseLow'))}</span></span></label>` : '';
    };
    function revoke(grant) {
      const reference = crypto.randomUUID();
      const form = el(`<form class="k-stack" novalidate>
        <p class="k-callout is-warning is-page">${safe(t('revokeHelp'))}</p>
        ${reversal(grant)}
        ${reasonField('k-v-reason')}${formEnd(t('revoke'))}</form>`);
      form.querySelector('[type=submit]').className = 'btn btn-danger';
      const view = sheet(t('revokeTitle', {name: grant.package_name}), form, {compact: true});
      form.querySelector('[data-cancel]').onclick = view.requestClose;
      form.onsubmit = event => { event.preventDefault(); if (form.reportValidity()) send(form, view, 'revoke', grant, {reverseTokens: form.reverseTokens?.checked || false}, reference); };
    }
    load();
  }

  return {views: {sales, store: sales}, userPackages};
};
