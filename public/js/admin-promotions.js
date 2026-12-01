/* Admin v3 phase A6: promotions (coupons and automatic offers), scheduled price changes and campaigns. */
window.ReGenAdminPromotions = context => {
  const {root, api, safe, formatDate, toast, sheet} = context;
  const t = (key, values = {}) => Object.entries(values).reduce(
    (text, [name, value]) => text.replaceAll('{' + name + '}', String(value)),
    ReGenText.get('promo.' + key, key));
  const number = value => new Intl.NumberFormat(ReGenText.locale).format(Number(value || 0));
  const money = (minor, currency = 'MYR') => new Intl.NumberFormat(ReGenText.locale, {style: 'currency', currency}).format(Number(minor || 0) / 100);
  const badge = (label, tone) => `<span class="badge k-badge is-${tone}">${safe(label)}</span>`;
  const tones = {live: 'success', scheduled: 'info', draft: 'neutral', paused: 'warning', ended: 'neutral', archived: 'neutral', applied: 'success', failed: 'danger', cancelled: 'neutral'};
  const stateBadge = state => badge(t('state_' + state), tones[state] || 'neutral');
  const localInput = value => value ? new Date(value.replace(' ', 'T') + 'Z').toLocaleString('sv-SE', {timeZone: 'Asia/Kuala_Lumpur'}).slice(0, 16).replace(' ', 'T') : '';
  const fromLocal = value => value ? new Date(value + ':00+08:00').toISOString() : null;
  const sen = value => value === '' || value === null || value === undefined ? null : Math.round(Number(value) * 100);
  const intOrNull = value => value === '' ? null : Number(value);
  const labelTables = (scope = root) => scope.querySelectorAll('.k-table').forEach(table => {
    const headers = [...table.tHead.rows[0].cells].map(cell => cell.textContent.trim());
    for (const row of table.tBodies[0].rows) [...row.cells].forEach((cell, index) => {
      cell.dataset.label = headers[index] || '';
      if (index && !cell.classList.contains('k-cell-actions') && cell.childNodes.length > 1) { const wrap = document.createElement('div'); wrap.append(...cell.childNodes); cell.append(wrap); }
    });
  });
  const pager = (page, pages, attribute) => pages > 1 ? `<nav class="card-body k-pager"><button type="button" class="btn btn-secondary" ${attribute}="${page - 1}"${page <= 1 ? ' disabled' : ''}>${safe(t('previous'))}</button><span class="k-muted">${safe(t('pageOf', {page, pages}))}</span><button type="button" class="btn btn-secondary" ${attribute}="${page + 1}"${page >= pages ? ' disabled' : ''}>${safe(t('next'))}</button></nav>` : '';
  const span = (starts, ends) => starts || ends ? [starts ? formatDate(starts) : t('now'), ends ? formatDate(ends) : t('noEnd')].join(' – ') : t('always');
  const benefits = p => [
    p.discountType === 'percent' ? t('percentOff', {value: p.discountValue}) : p.discountType === 'fixed' ? t('amountOff', {value: money(p.discountValue)}) : '',
    p.bonusTokens ? t('plusCoin', {count: number(p.bonusTokens)}) : '', p.extraDays ? t('plusDays', {count: number(p.extraDays)}) : '',
  ].filter(Boolean).join(' · ');

  /* ---------- Promotions ---------- */
  let promoPage = 1, promoKind = 'all';
  async function promotions() {
    const data = await api(`/api/admin/promotions?page=${promoPage}&kind=${promoKind}`);
    if (context.active() !== 'promotions') return;
    if (!data.success) return context.fail(data.message);
    const manage = context.can('promotions.manage');
    const pages = Math.max(1, Math.ceil(data.total / data.pageSize));
    const packageName = id => data.packages.find(p => Number(p.id) === id)?.name || '#' + id;
    root.innerHTML = `
      <div class="k-toolbar"><div class="k-segmented" role="group" aria-label="${safe(t('show'))}">${['all', 'codes', 'offers'].map(kind => `<button type="button" data-kind="${kind}" aria-pressed="${promoKind === kind}">${safe(t('kind_' + kind))}</button>`).join('')}</div>
        ${manage ? `<button type="button" class="btn btn-primary" data-create>${safe(t('createPromotion'))}</button>` : ''}</div>
      <section class="card custom-card">${data.items.length ? `<div class="table-responsive"><table class="table k-table"><thead><tr><th scope="col">${safe(t('promotion'))}</th><th scope="col">${safe(t('benefit'))}</th><th scope="col">${safe(t('who'))}</th><th scope="col">${safe(t('when'))}</th><th scope="col">${safe(t('results'))}</th><th scope="col">${safe(t('status'))}</th><th scope="col"><span class="visually-hidden">${safe(t('actions'))}</span></th></tr></thead><tbody>
        ${data.items.map(p => `<tr><td><strong>${safe(p.name)}</strong><p class="k-muted">${p.code ? `<code class="k-code">${safe(p.code)}</code>` : safe(t('automatic'))}</p></td>
          <td>${safe(benefits(p))}</td>
          <td><span>${safe(p.packageIds ? (p.packageIds.length === 1 ? packageName(p.packageIds[0]) : t('packagesCount', {count: p.packageIds.length})) : t('allPackages'))}</span><p class="k-muted">${safe([p.segmentName || t('everyone'), p.firstPurchaseOnly ? t('firstPurchase') : ''].filter(Boolean).join(' · '))}</p></td>
          <td class="k-nowrap-md">${safe(span(p.startsAt, p.endsAt))}</td>
          <td><span>${safe(t('usedCount', {count: number(p.paidCount), limit: p.totalLimit ? number(p.totalLimit) : '∞'}))}</span><p class="k-muted">${safe(t('revenue', {value: money(p.revenueMinor)}))}${p.openCount ? ' · ' + safe(t('openCheckouts', {count: number(p.openCount)})) : ''}</p></td>
          <td>${stateBadge(p.state)}</td>
          <td class="k-cell-actions">${manage ? `<button type="button" class="btn btn-secondary btn-sm" data-edit="${p.id}">${safe(t('edit'))}</button>` : ''}</td></tr>`).join('')}
      </tbody></table></div>` : `<div class="card-body k-empty"><p><strong>${safe(t('noPromotions'))}</strong></p><p class="k-muted">${safe(t('noPromotionsHelp'))}</p></div>`}
      ${pager(promoPage, pages, 'data-page')}</section>`;
    labelTables();
    root.querySelectorAll('[data-kind]').forEach(button => button.onclick = () => { promoKind = button.dataset.kind; promoPage = 1; promotions(); });
    root.querySelectorAll('[data-page]').forEach(button => button.onclick = () => { promoPage = Number(button.dataset.page); promotions(); });
    root.querySelector('[data-create]')?.addEventListener('click', () => promotionEditor(null, data));
    root.querySelectorAll('[data-edit]').forEach(button => button.onclick = () => promotionEditor(data.items.find(p => p.id === Number(button.dataset.edit)), data));
    context.stamp();
  }

  function promotionEditor(item, data) {
    const p = item || {name: '', code: '', status: 'draft', discountType: 'percent', discountValue: 10, bonusTokens: 0, extraDays: 0, packageIds: null, segmentId: null,
      firstPurchaseOnly: false, startsAt: null, endsAt: null, totalLimit: null, perUserLimit: 1};
    const used = item ? item.paidCount + item.openCount : 0;
    const paid = data.packages.filter(pkg => Number(pkg.price_minor) >= 30 && !Number(pkg.claim_enabled));
    const form = document.createElement('form');
    form.className = 'k-stack'; form.noValidate = true;
    form.innerHTML = `
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('basics'))}</h3>
        <div><label class="form-label" for="k-pr-name">${safe(t('name'))}</label><input class="form-control" id="k-pr-name" name="name" maxlength="80" required value="${safe(p.name)}" placeholder="${safe(t('nameExample'))}"><p class="k-muted">${safe(t('nameHelp'))}</p></div>
        <fieldset><legend class="form-label">${safe(t('howApplied'))}</legend>
          ${['code', 'automatic'].map(kind => `<label class="form-check k-check"><input class="form-check-input" type="radio" name="kind" value="${kind}"${(kind === 'code') === Boolean(p.code || !item) ? ' checked' : ''}${used && item ? ' disabled' : ''}> <span><strong>${safe(t('kindLabel_' + kind))}</strong><span class="k-muted d-block">${safe(t('kindHelp_' + kind))}</span></span></label>`).join('')}</fieldset>
        <div data-code-field><label class="form-label" for="k-pr-code">${safe(t('code'))}</label><div class="k-inline-form"><input class="form-control k-promo-code" id="k-pr-code" name="code" maxlength="32" autocomplete="off" spellcheck="false" value="${safe(p.code || '')}"${used ? ' readonly' : ''} placeholder="MERDEKA25">${used ? '' : `<button type="button" class="btn btn-secondary" data-generate>${safe(t('generate'))}</button>`}</div><p class="k-muted">${safe(used ? t('codeLocked') : t('codeHelp'))}</p></div>
      </section>
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('benefit'))}</h3>
        <div class="k-grid-3">
          <div><label class="form-label" for="k-pr-type">${safe(t('discount'))}</label><select class="form-select" id="k-pr-type" name="discountType">${['none', 'percent', 'fixed'].map(type => `<option value="${type}"${p.discountType === type ? ' selected' : ''}>${safe(t('discount_' + type))}</option>`).join('')}</select></div>
          <div data-value><label class="form-label" for="k-pr-value" data-value-label></label><input class="form-control" id="k-pr-value" name="discountValue" type="number" inputmode="decimal" min="0" step="any" value="${p.discountType === 'fixed' ? (p.discountValue / 100).toFixed(2) : p.discountValue || ''}"></div>
        </div>
        <div class="k-grid-3">
          <div><label class="form-label" for="k-pr-bonus">${safe(t('bonusCoin'))}</label><input class="form-control" id="k-pr-bonus" name="bonusTokens" type="number" inputmode="numeric" min="0" max="10000" step="1" value="${p.bonusTokens}"></div>
          <div><label class="form-label" for="k-pr-days">${safe(t('extraDays'))}</label><input class="form-control" id="k-pr-days" name="extraDays" type="number" inputmode="numeric" min="0" max="3650" step="1" value="${p.extraDays}"><p class="k-muted">${safe(t('extraDaysHelp'))}</p></div>
        </div>
        <p class="k-muted" data-preview aria-live="polite"></p>
      </section>
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('whoAndWhat'))}</h3>
        <fieldset><legend class="form-label">${safe(t('packages'))}</legend>
          <label class="form-check k-check"><input class="form-check-input" type="radio" name="scope" value="all"${p.packageIds ? '' : ' checked'}> <span>${safe(t('allPaidPackages'))}</span></label>
          <label class="form-check k-check"><input class="form-check-input" type="radio" name="scope" value="some"${p.packageIds ? ' checked' : ''}> <span>${safe(t('chosenPackages'))}</span></label>
          <div class="k-tiers" data-packages>${paid.map(pkg => `<label class="form-check k-check"><input class="form-check-input" type="checkbox" name="package" value="${pkg.id}"${p.packageIds?.includes(Number(pkg.id)) ? ' checked' : ''}> <span>${safe(pkg.name)} <span class="k-muted">${safe(money(pkg.price_minor, pkg.currency))}</span></span></label>`).join('')}</div></fieldset>
        <div class="k-grid-2"><div><label class="form-label" for="k-pr-segment">${safe(t('segment'))}</label><select class="form-select" id="k-pr-segment" name="segment"><option value="">${safe(t('everyone'))}</option>${data.segments.map(s => `<option value="${s.id}"${p.segmentId === s.id ? ' selected' : ''}>${safe(s.name)}</option>`).join('')}</select><p class="k-muted">${safe(t('segmentHelp'))}</p></div></div>
        <label class="form-check form-switch k-check"><input class="form-check-input" type="checkbox" role="switch" name="firstPurchaseOnly"${p.firstPurchaseOnly ? ' checked' : ''}> <span><strong>${safe(t('firstPurchaseOnly'))}</strong><span class="k-muted d-block">${safe(t('firstPurchaseHelp'))}</span></span></label>
      </section>
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('timingAndLimits'))}</h3>
        <div class="k-grid-2"><div><label class="form-label" for="k-pr-start">${safe(t('starts'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-pr-start" name="startsAt" type="datetime-local" value="${localInput(p.startsAt)}"></div>
        <div><label class="form-label" for="k-pr-end">${safe(t('ends'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-pr-end" name="endsAt" type="datetime-local" value="${localInput(p.endsAt)}"><p class="k-muted">${safe(t('malaysiaTime'))}</p></div></div>
        <div class="k-grid-3"><div><label class="form-label" for="k-pr-total">${safe(t('totalLimit'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-pr-total" name="totalLimit" type="number" inputmode="numeric" min="1" max="1000000" step="1" value="${p.totalLimit ?? ''}" placeholder="${safe(t('noLimit'))}"></div>
        <div><label class="form-label" for="k-pr-per">${safe(t('perAccount'))}</label><input class="form-control" id="k-pr-per" name="perUserLimit" type="number" inputmode="numeric" min="1" max="100" step="1" required value="${p.perUserLimit}"></div></div>
        <p class="k-muted">${safe(t('limitsHelp'))}</p>
      </section>
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('status'))}</h3>
        <div class="k-grid-2"><div><label class="form-label" for="k-pr-status">${safe(t('status'))}</label><select class="form-select" id="k-pr-status" name="status">${['draft', 'active', 'paused', 'archived'].filter(s => item || ['draft', 'active'].includes(s)).map(s => `<option value="${s}"${p.status === s ? ' selected' : ''}>${safe(t('status_' + s))}</option>`).join('')}</select><p class="k-muted">${safe(t('statusHelp'))}</p></div></div>
      </section>
      <p class="k-error" role="alert"></p>
      <div class="k-actions k-sticky-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(item ? t('saveChanges') : t('createPromotion'))}</button></div>`;
    const view = sheet(item ? t('editPromotion', {name: p.name}) : t('createPromotion'), form, {wide: true});
    form.querySelector('[data-cancel]').onclick = view.requestClose;
    const sync = () => {
      const code = form.querySelector('[name=kind]:checked').value === 'code';
      form.querySelector('[data-code-field]').hidden = !code;
      const type = form.discountType.value;
      form.querySelector('[data-value]').hidden = type === 'none';
      form.querySelector('[data-value-label]').textContent = type === 'percent' ? t('percentLabel') : t('amountLabel');
      Object.assign(form.discountValue, type === 'percent' ? {max: 90, step: 1, inputMode: 'numeric'} : {max: 100000, step: 0.01, inputMode: 'decimal'});
      const some = form.scope.value === 'some';
      form.querySelector('[data-packages]').hidden = !some;
      // A live example, using the first package the promotion covers.
      const chosen = some ? paid.filter(pkg => form.querySelector(`[name=package][value="${pkg.id}"]`)?.checked) : paid;
      const sample = chosen[0];
      const value = Number(form.discountValue.value || 0);
      let off = !sample ? 0 : type === 'percent' ? Math.floor(Number(sample.price_minor) * Math.min(value, 90) / 100) : type === 'fixed' ? Math.round(value * 100) : 0;
      if (sample) off = Math.max(0, Math.min(off, Number(sample.price_minor) - 30));
      const extras = [Number(form.bonusTokens.value) ? t('plusCoin', {count: number(form.bonusTokens.value)}) : '', Number(form.extraDays.value) ? t('plusDays', {count: number(form.extraDays.value)}) : ''].filter(Boolean).join(', ');
      form.querySelector('[data-preview]').textContent = sample ? t('example', {name: sample.name, before: money(sample.price_minor, sample.currency), after: money(Number(sample.price_minor) - off, sample.currency)}) + (extras ? ' ' + t('exampleExtras', {extras}) : '') : t('noPackagesChosen');
    };
    form.addEventListener('input', sync); form.addEventListener('change', sync); sync();
    form.querySelector('[data-generate]')?.addEventListener('click', () => {
      const letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
      const random = crypto.getRandomValues(new Uint32Array(8));
      form.code.value = 'KJ-' + [...random].map(n => letters[n % letters.length]).join('');
      form.code.dispatchEvent(new Event('input', {bubbles: true}));
    });
    form.onsubmit = async event => {
      event.preventDefault();
      const error = form.querySelector('.k-error');
      error.textContent = '';
      if (!form.checkValidity()) return form.reportValidity();
      const code = form.querySelector('[name=kind]:checked').value === 'code';
      const type = form.discountType.value;
      const packageIds = form.scope.value === 'some' ? [...form.querySelectorAll('[name=package]:checked')].map(box => Number(box.value)) : null;
      if (packageIds && !packageIds.length) { error.textContent = t('choosePackage'); return; }
      if (code && !form.code.value.trim()) { error.textContent = t('enterCode'); form.code.focus(); return; }
      const body = {name: form.name.value, code: code ? form.code.value.trim() : null, status: form.status.value, discountType: type,
        discountValue: type === 'none' ? 0 : type === 'percent' ? Number(form.discountValue.value) : sen(form.discountValue.value),
        bonusTokens: Number(form.bonusTokens.value || 0), extraDays: Number(form.extraDays.value || 0), packageIds,
        segmentId: form.segment.value ? Number(form.segment.value) : null, firstPurchaseOnly: form.firstPurchaseOnly.checked,
        startsAt: fromLocal(form.startsAt.value), endsAt: fromLocal(form.endsAt.value), totalLimit: intOrNull(form.totalLimit.value), perUserLimit: Number(form.perUserLimit.value),
        ...(item ? {version: item.version} : {})};
      const button = form.querySelector('[type=submit]'); button.disabled = true;
      const result = await api(item ? '/api/admin/promotions/' + item.id : '/api/admin/promotions', {method: item ? 'PUT' : 'POST', body: JSON.stringify(body)});
      button.disabled = false;
      if (!result.success) { error.textContent = result.message || t('failed'); error.scrollIntoView({block: 'nearest'}); return; }
      view.close(); toast(item ? t('promotionSaved') : t('promotionCreated')); promotions();
    };
  }

  /* ---------- Scheduled price changes ---------- */
  async function schedules() {
    const data = await api('/api/admin/price-schedules');
    if (context.active() !== 'schedules') return;
    if (!data.success) return context.fail(data.message);
    const manage = context.can('pricing.manage');
    const change = s => {
      if (s.targetType === 'package') return money(s.changes.priceMinor) + (s.changes.comparePriceMinor ? ' ' + t('wasPrice', {value: money(s.changes.comparePriceMinor)}) : '');
      const mode = s.targetType === 'template' ? t('rule_' + s.changes.mode) : t('mode_' + s.changes.mode);
      return mode + (s.changes.cost ? ' · ' + t('coinCount', {count: number(s.changes.cost)}) : '');
    };
    const head = cols => `<thead><tr>${cols.map(c => `<th scope="col">${c ? safe(c) : `<span class="visually-hidden">${safe(t('actions'))}</span>`}</th>`).join('')}</tr></thead>`;
    root.innerHTML = `
      ${manage ? `<div class="k-actions k-toolbar"><button type="button" class="btn btn-primary" data-create>${safe(t('scheduleChange'))}</button></div>` : ''}
      <section class="card custom-card"><div class="card-header"><h2 class="card-title">${safe(t('upcoming'))}</h2></div>
        ${data.upcoming.length ? `<div class="table-responsive"><table class="table k-table">${head([t('runsAt'), t('target'), t('newPrice'), t('note'), ''])}<tbody>
          ${data.upcoming.map(s => `<tr><td><strong>${safe(formatDate(s.runAt))}</strong><p class="k-muted">${safe(s.createdBy || '')}</p></td><td><span>${safe(s.targetName)}</span><p class="k-muted">${safe(t('type_' + s.targetType))}</p></td><td>${safe(change(s))}</td><td>${safe(s.note || '—')}</td>
            <td class="k-cell-actions">${manage ? `<button type="button" class="btn btn-secondary btn-sm" data-cancel-schedule="${s.id}">${safe(t('cancelChange'))}</button>` : ''}</td></tr>`).join('')}</tbody></table></div>`
          : `<div class="card-body"><p class="k-muted">${safe(t('noUpcoming'))}</p></div>`}</section>
      <section class="card custom-card"><div class="card-header"><h2 class="card-title">${safe(t('history'))}</h2></div>
        ${data.history.length ? `<div class="table-responsive"><table class="table k-table">${head([t('when'), t('target'), t('newPrice'), t('result')])}<tbody>
          ${data.history.map(s => `<tr><td>${safe(formatDate(s.appliedAt || s.runAt))}</td><td><span>${safe(s.targetName)}</span><p class="k-muted">${safe(t('type_' + s.targetType))}</p></td><td>${safe(change(s))}</td><td>${stateBadge(s.state)}${s.state === 'failed' ? `<p class="k-muted">${safe(s.result || '')}</p>` : ''}</td></tr>`).join('')}</tbody></table></div>`
          : `<div class="card-body"><p class="k-muted">${safe(t('noHistory'))}</p></div>`}</section>`;
    labelTables();
    root.querySelectorAll('[data-cancel-schedule]').forEach(button => button.onclick = () => context.openConfirmation({
      title: t('cancelTitle'), message: t('cancelMessage'), submitLabel: t('cancelChange'), type: 'danger',
      onConfirm: async () => {
        const result = await api(`/api/admin/price-schedules/${button.dataset.cancelSchedule}/cancel`, {method: 'POST', body: '{}'});
        if (!result.success) throw new Error(result.message || t('failed'));
        toast(t('changeCancelled')); schedules();
      }}));
    root.querySelector('[data-create]')?.addEventListener('click', () => scheduleEditor(data.targets));
    context.stamp();
  }

  function scheduleEditor(targets) {
    const form = document.createElement('form');
    form.className = 'k-stack'; form.noValidate = true;
    const tomorrow = new Date(Date.now() + 86400000).toLocaleString('sv-SE', {timeZone: 'Asia/Kuala_Lumpur'}).slice(0, 10) + 'T00:00';
    form.innerHTML = `
      <fieldset><legend class="form-label">${safe(t('whatChanges'))}</legend>${['package', 'feature', 'template'].map((type, index) => `<label class="form-check k-check"><input class="form-check-input" type="radio" name="type" value="${type}"${index ? '' : ' checked'}> <span>${safe(t('typeLabel_' + type))}</span></label>`).join('')}</fieldset>
      <div><label class="form-label" for="k-ps-target">${safe(t('target'))}</label><select class="form-select" id="k-ps-target" name="target" required></select><p class="k-muted" data-current></p></div>
      <div class="k-grid-2" data-package-fields><div><label class="form-label" for="k-ps-price">${safe(t('newPriceRm'))}</label><input class="form-control" id="k-ps-price" name="price" type="number" inputmode="decimal" min="0" step="0.01"></div>
        <div><label class="form-label" for="k-ps-compare">${safe(t('originalPrice'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-ps-compare" name="compare" type="number" inputmode="decimal" min="0" step="0.01"><p class="k-muted">${safe(t('originalPriceHelp'))}</p></div></div>
      <fieldset data-rule-fields hidden><legend class="form-label">${safe(t('newRule'))}</legend><div data-modes></div></fieldset>
      <div data-cost hidden><label class="form-label" for="k-ps-cost">${safe(t('coinPrice'))}</label><input class="form-control k-num-input" id="k-ps-cost" name="cost" type="number" inputmode="numeric" min="1" max="10000" step="1"></div>
      <div class="k-grid-2"><div><label class="form-label" for="k-ps-run">${safe(t('runsAt'))}</label><input class="form-control" id="k-ps-run" name="runAt" type="datetime-local" required value="${tomorrow}"><p class="k-muted">${safe(t('malaysiaTime'))}</p></div></div>
      <div><label class="form-label" for="k-ps-note">${safe(t('note'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-ps-note" name="note" maxlength="300" placeholder="${safe(t('noteExample'))}"></div>
      <p class="k-error" role="alert"></p>
      <div class="k-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(t('scheduleChange'))}</button></div>`;
    const view = sheet(t('scheduleChange'), form);
    form.querySelector('[data-cancel]').onclick = view.requestClose;
    const list = type => type === 'package' ? targets.packages.map(p => ({key: String(p.id), name: p.name, current: money(p.price_minor, p.currency)}))
      : type === 'feature' ? targets.features.map(f => ({key: f.key, name: f.name, current: t('mode_' + f.mode) + (f.cost ? ' · ' + t('coinCount', {count: f.cost}) : ''), perUse: f.perUseAllowed}))
      : targets.templates.map(x => ({key: x.id, name: x.name, current: t('rule_' + x.mode) + (x.cost ? ' · ' + t('coinCount', {count: x.cost}) : '')}));
    const fillTargets = () => {
      const type = form.type.value;
      form.target.innerHTML = list(type).map(x => `<option value="${safe(x.key)}">${safe(x.name)}</option>`).join('');
      fillModes();
    };
    const fillModes = () => {
      const type = form.type.value;
      const target = list(type).find(x => x.key === form.target.value);
      form.querySelector('[data-current]').textContent = target ? t('currently', {value: target.current}) : '';
      form.querySelector('[data-package-fields]').hidden = type !== 'package';
      form.querySelector('[data-rule-fields]').hidden = type === 'package';
      const modes = type === 'feature' ? ['package_only', 'free', 'unlock', ...(target?.perUse ? ['per_use'] : [])] : ['standard', 'free', 'coin'];
      form.querySelector('[data-modes]').innerHTML = type === 'package' ? '' : modes.map((mode, index) => `<label class="form-check k-check"><input class="form-check-input" type="radio" name="mode" value="${mode}"${index ? '' : ' checked'}> <span>${safe(type === 'feature' ? t('mode_' + mode) : t('rule_' + mode))}</span></label>`).join('');
      syncCost();
    };
    const syncCost = () => {
      const mode = form.querySelector('[name=mode]:checked')?.value;
      form.querySelector('[data-cost]').hidden = form.type.value === 'package' || !['unlock', 'per_use', 'coin'].includes(mode);
    };
    form.addEventListener('change', event => {
      if (event.target.name === 'type') fillTargets();
      else if (event.target.name === 'target') fillModes();
      else if (event.target.name === 'mode') syncCost();
    });
    fillTargets();
    form.onsubmit = async event => {
      event.preventDefault();
      const error = form.querySelector('.k-error');
      error.textContent = '';
      const type = form.type.value;
      const body = {targetType: type, targetKey: form.target.value, runAt: fromLocal(form.runAt.value), note: form.note.value};
      if (!form.runAt.value) { error.textContent = t('chooseTime'); return; }
      if (type === 'package') {
        if (form.price.value === '') { error.textContent = t('enterPrice'); form.price.focus(); return; }
        body.priceMinor = sen(form.price.value);
        body.comparePriceMinor = sen(form.compare.value);
      } else {
        body.mode = form.querySelector('[name=mode]:checked').value;
        body.cost = ['unlock', 'per_use', 'coin'].includes(body.mode) ? Number(form.cost.value || 0) : 0;
      }
      const button = form.querySelector('[type=submit]'); button.disabled = true;
      const result = await api('/api/admin/price-schedules', {method: 'POST', body: JSON.stringify(body)});
      button.disabled = false;
      if (!result.success) { error.textContent = result.message || t('failed'); return; }
      view.close(); toast(t('changeScheduled')); schedules();
    };
  }

  /* ---------- Campaigns (announcements) ---------- */
  // The candidate icon set is not loaded in administration; fall back to the same outline shapes.
  const previewIcon = (name, path) => window.ReGenIcons?.icon(name) || `<svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${path}"/></svg>`;
  let campaignPage = 1;
  async function campaigns() {
    const data = await api('/api/admin/campaigns?page=' + campaignPage);
    if (context.active() !== 'campaigns') return;
    if (!data.success) return context.fail(data.message);
    const manage = context.can('campaigns.manage');
    const pages = Math.max(1, Math.ceil(data.total / data.pageSize));
    root.innerHTML = `
      ${manage ? `<div class="k-actions k-toolbar"><button type="button" class="btn btn-primary" data-create>${safe(t('createCampaign'))}</button></div>` : ''}
      <section class="card custom-card">${data.items.length ? `<div class="table-responsive"><table class="table k-table"><thead><tr><th scope="col">${safe(t('campaign'))}</th><th scope="col">${safe(t('audience'))}</th><th scope="col">${safe(t('when'))}</th><th scope="col">${safe(t('results'))}</th><th scope="col">${safe(t('status'))}</th><th scope="col"><span class="visually-hidden">${safe(t('actions'))}</span></th></tr></thead><tbody>
        ${data.items.map(c => `<tr><td><strong>${safe(c.title)}</strong>${c.promotion ? `<p class="k-muted">${safe(t('promotes', {name: c.promotion.name}))}</p>` : ''}</td>
          <td><span>${safe(c.segment_name || t('audience_' + c.audience))}</span><p class="k-muted">${safe(t('reachCount', {count: number(c.eligible_count)}))}</p></td>
          <td class="k-nowrap-md">${safe(span(c.starts_at, c.ends_at))}</td>
          <td><span>${safe(t('delivered', {count: number(c.delivered_count)}))}</span><p class="k-muted">${safe([Number(c.reward_enabled) ? t('rewarded', {count: number(c.recipients_rewarded)}) : '', c.promotion ? t('promoResult', {count: number(c.promotion.paidCount), value: money(c.promotion.revenueMinor)}) : ''].filter(Boolean).join(' · ') || t('dismissed', {count: number(c.dismissed_count)}))}</p></td>
          <td>${stateBadge(c.visibility.state)}</td>
          <td class="k-cell-actions"><button type="button" class="btn btn-secondary btn-sm" data-edit="${c.id}">${safe(manage ? t('edit') : t('view'))}</button></td></tr>`).join('')}
      </tbody></table></div>` : `<div class="card-body k-empty"><p><strong>${safe(t('noCampaigns'))}</strong></p><p class="k-muted">${safe(t('noCampaignsHelp'))}</p></div>`}
      ${pager(campaignPage, pages, 'data-page')}</section>`;
    labelTables();
    root.querySelectorAll('[data-page]').forEach(button => button.onclick = () => { campaignPage = Number(button.dataset.page); campaigns(); });
    root.querySelector('[data-create]')?.addEventListener('click', () => campaignEditor(null, data));
    root.querySelectorAll('[data-edit]').forEach(button => button.onclick = () => campaignEditor(data.items.find(c => Number(c.id) === Number(button.dataset.edit)), data));
    context.stamp();
  }

  function campaignEditor(item, data) {
    const c = item || {title: '', body: '', audience: 'all', status: 'draft', reward_amount: 5, reward_limit: 1, total_claim_limit: 0, reward_enabled: 0, action_target: null, segment_id: null, promotion_id: null};
    const manage = context.can('campaigns.manage');
    const statuses = item ? (c.published_at ? ['active', 'paused', 'archived'] : ['draft', 'active', 'paused', 'archived']) : ['draft'];
    const form = document.createElement('form');
    form.className = 'k-stack'; form.noValidate = true;
    form.innerHTML = `
      ${item ? `<section class="k-section k-stack"><div class="k-row"><div>${stateBadge(c.visibility.state)}</div></div><p class="k-muted">${safe(c.visibility.reason)}</p>
        <dl class="k-stats">${[[t('reach'), c.eligible_count], [t('inboxMessages'), c.delivered_count], [t('dismissedBanners'), c.dismissed_count], [t('peopleRewarded'), c.recipients_rewarded], ...(c.promotion ? [[t('promoUses'), c.promotion.paidCount]] : [])].map(([label, value]) => `<div class="k-stat"><dt>${safe(label)}</dt><dd>${safe(number(value))}</dd></div>`).join('')}</dl></section>` : ''}
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('message'))}</h3>
        <div><label class="form-label" for="k-c-title">${safe(t('campaignTitle'))}</label><input class="form-control" id="k-c-title" name="title" minlength="3" maxlength="180" required value="${safe(c.title)}"></div>
        <div><label class="form-label" for="k-c-body">${safe(t('campaignBody'))}</label><textarea class="form-control" id="k-c-body" name="body" rows="4" minlength="5" maxlength="5000" required>${safe(c.body)}</textarea></div>
        <div class="k-grid-2"><div><label class="form-label" for="k-c-action">${safe(t('button'))}</label><select class="form-select" id="k-c-action" name="actionTarget"${data.destinationsAvailable === false ? ' disabled' : ''}><option value="">${safe(t('noButton'))}</option>${(data.destinations || []).map(d => `<option value="${safe(d.key)}"${c.action_target === d.key ? ' selected' : ''}>${safe(d.label)}</option>`).join('')}</select></div>
        <div><label class="form-label" for="k-c-promo">${safe(t('linkedPromotion'))}</label><select class="form-select" id="k-c-promo" name="promotion"><option value="">${safe(t('none'))}</option>${(data.promotions || []).map(p => `<option value="${p.id}"${Number(c.promotion_id) === p.id ? ' selected' : ''}>${safe(p.name + (p.code ? ' (' + p.code + ')' : '') + (p.state && p.state !== 'live' ? ' · ' + t('state_' + p.state) : ''))}</option>`).join('')}</select><p class="k-muted">${safe(t('linkedPromotionHelp'))}</p><div class="k-callout is-warning is-page" data-promo-state role="status" hidden><p></p></div></div></div>
      </section>
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('audience'))}</h3>
        <div class="k-grid-2"><div><label class="form-label" for="k-c-audience">${safe(t('accounts'))}</label><select class="form-select" id="k-c-audience" name="audience">${['all', 'verified'].map(a => `<option value="${a}"${c.audience === a ? ' selected' : ''}>${safe(t('audience_' + a))}</option>`).join('')}</select></div>
        <div><label class="form-label" for="k-c-segment">${safe(t('segment'))}</label><select class="form-select" id="k-c-segment" name="segment"><option value="">${safe(t('everyone'))}</option>${(data.segments || []).map(s => `<option value="${s.id}"${Number(c.segment_id) === s.id ? ' selected' : ''}>${safe(s.name)}</option>`).join('')}</select><p class="k-muted">${safe(t('campaignSegmentHelp'))}</p></div></div>
      </section>
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('timing'))}</h3>
        <div class="k-grid-2"><div><label class="form-label" for="k-c-start">${safe(t('starts'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-c-start" name="startsAt" type="datetime-local" value="${localInput(c.starts_at)}"><p class="k-muted">${safe(t('startsHelp'))}</p></div>
        <div><label class="form-label" for="k-c-end">${safe(t('ends'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-c-end" name="endsAt" type="datetime-local" value="${localInput(c.ends_at)}"><p class="k-muted">${safe(t('malaysiaTime'))}</p></div></div>
      </section>
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('reward'))}</h3>
        <label class="form-check form-switch k-check"><input class="form-check-input" type="checkbox" role="switch" name="rewardEnabled"${Number(c.reward_enabled) ? ' checked' : ''}> <span><strong>${safe(t('rewardEnabled'))}</strong><span class="k-muted d-block">${safe(t('rewardHelp'))}</span></span></label>
        <div class="k-grid-3" data-reward><div><label class="form-label" for="k-c-amount">${safe(t('coinPerClaim'))}</label><input class="form-control" id="k-c-amount" name="rewardAmount" type="number" inputmode="numeric" min="1" max="1000" step="1" value="${Number(c.reward_amount)}"></div>
          <div><label class="form-label" for="k-c-limit">${safe(t('claimsPerAccount'))}</label><input class="form-control" id="k-c-limit" name="rewardLimit" type="number" inputmode="numeric" min="1" max="100" step="1" value="${Number(c.reward_limit)}"></div>
          <div><label class="form-label" for="k-c-cap">${safe(t('totalClaims'))}</label><input class="form-control" id="k-c-cap" name="totalClaimLimit" type="number" inputmode="numeric" min="0" max="1000000" step="1" value="${Number(c.total_claim_limit)}"><p class="k-muted">${safe(t('zeroNoLimit'))}</p></div></div>
      </section>
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('publication'))}</h3>
        <div class="k-grid-2"><div><label class="form-label" for="k-c-status">${safe(t('status'))}</label><select class="form-select" id="k-c-status" name="status">${statuses.map(s => `<option value="${s}"${c.status === s ? ' selected' : ''}>${safe(t('campaignStatus_' + s))}</option>`).join('')}</select>${item ? '' : `<p class="k-muted">${safe(t('draftFirst'))}</p>`}</div></div>
        <label class="form-check k-check" data-confirm hidden><input class="form-check-input" type="checkbox" name="confirmPublish"> <span>${safe(t('confirmPublish'))}</span></label>
        <div class="k-preview" data-preview></div>
      </section>
      <p class="k-error" role="alert"></p>
      <div class="k-actions k-sticky-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(manage ? t('cancel') : t('close'))}</button>${manage ? `<button class="btn btn-primary" type="submit">${safe(item ? t('saveChanges') : t('saveDraft'))}</button>` : ''}</div>`;
    const view = sheet(item ? t('editCampaign') : t('createCampaign'), form, {wide: true});
    form.querySelector('[data-cancel]').onclick = view.requestClose;
    if (!manage) form.querySelectorAll('input,select,textarea').forEach(input => { input.disabled = true; });
    const sync = () => {
      const reward = form.rewardEnabled.checked;
      form.querySelector('[data-reward]').hidden = !reward;
      const publishing = form.status.value === 'active' && c.status !== 'active';
      form.querySelector('[data-confirm]').hidden = !publishing;
      const destination = (data.destinations || []).find(d => d.key === form.actionTarget.value);
      const promotion = (data.promotions || []).find(p => p.id === Number(form.promotion.value));
      const actions = (reward ? `<span class="btn btn-primary">${safe(t('claimCoin', {count: number(form.rewardAmount.value)}))}</span>` : '') + (destination ? `<span class="btn btn-${reward ? 'secondary' : 'primary'}">${safe(destination.label)}</span>` : '');
      // People only see a code while its promotion is live, so the preview shows exactly that and the form says why.
      const promoLive = promotion && (!promotion.state || promotion.state === 'live');
      const promo = promoLive && promotion.code ? `<p class="campaign-reward">${safe(t('useCode', {code: promotion.code}))}</p>` : '';
      const promoNote = form.querySelector('[data-promo-state]');
      if (promoNote) { promoNote.hidden = !promotion || promoLive; promoNote.querySelector('p').textContent = promotion && !promoLive ? t('promoNotLive', {state: t('state_' + promotion.state).toLowerCase()}) : ''; }
      const banner = window.ReGenCampaigns?.banner ? window.ReGenCampaigns.banner({title: form.title.value || t('titlePlaceholder'), body: form.body.value || t('bodyPlaceholder')},
        {preview: true, mark: previewIcon('announcement', 'M3 10v4h4l12 5V5L7 10ZM7 14l2 7h4l-3-6'), close: previewIcon('close', 'm6 6 12 12M18 6 6 18'), arrow: previewIcon('arrowRight', 'M5 12h14m-6-6 6 6-6 6'), actions: promo + actions}) : '';
      form.querySelector('[data-preview]').innerHTML = banner ? `<p class="form-label">${safe(t('preview'))}</p><div class="campaign-banner campaign-neutral">${banner}</div>` : '';
    };
    form.addEventListener('input', sync); form.addEventListener('change', sync); sync();
    form.onsubmit = async event => {
      event.preventDefault();
      const error = form.querySelector('.k-error');
      error.textContent = '';
      if (!form.checkValidity()) return form.reportValidity();
      if (!form.querySelector('[data-confirm]').hidden && !form.confirmPublish.checked) { error.textContent = t('confirmFirst'); return; }
      const reward = form.rewardEnabled.checked;
      const body = {title: form.title.value, body: form.body.value, audience: form.audience.value, status: form.status.value,
        startsAt: fromLocal(form.startsAt.value), endsAt: fromLocal(form.endsAt.value), rewardEnabled: reward,
        rewardAmount: Number(form.rewardAmount.value || 5), rewardLimit: Number(form.rewardLimit.value || 1), totalClaimLimit: Number(form.totalClaimLimit.value || 0),
        actionTarget: form.actionTarget.value || null, segmentId: form.segment.value ? Number(form.segment.value) : null,
        promotionId: form.promotion.value ? Number(form.promotion.value) : null, ...(item ? {version: Number(item.version)} : {})};
      const button = form.querySelector('[type=submit]'); button.disabled = true;
      const result = await api(item ? '/api/admin/campaigns/' + item.id : '/api/admin/campaigns', {method: item ? 'PUT' : 'POST', body: JSON.stringify(body)});
      button.disabled = false;
      if (!result.success) { error.textContent = result.message || t('failed'); error.scrollIntoView({block: 'nearest'}); return; }
      view.close(); toast(item ? t('campaignSaved') : t('draftSaved')); campaigns();
    };
  }

  return {views: {promotions, schedules, campaigns}};
};
