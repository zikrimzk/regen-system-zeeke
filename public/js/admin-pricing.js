/* Admin v3 phase A5: packages with per-feature rules, feature prices, template prices and access check. */
window.ReGenAdminPricing = context => {
  const {root, api, safe, formatDate, toast, sheet} = context;
  const t = (key, values = {}) => Object.entries(values).reduce(
    (text, [name, value]) => text.replaceAll('{' + name + '}', String(value)),
    ReGenText.get('pricing.' + key, key));
  const number = value => new Intl.NumberFormat(ReGenText.locale).format(Number(value || 0));
  const money = (minor, currency = 'MYR') => new Intl.NumberFormat(ReGenText.locale, {style: 'currency', currency}).format(Number(minor || 0) / 100);
  const badge = (label, tone) => `<span class="badge k-badge is-${tone}">${safe(label)}</span>`;
  const can = () => context.can('pricing.manage');
  const localInput = value => value ? new Date(value.replace(' ', 'T') + 'Z').toLocaleString('sv-SE', {timeZone: 'Asia/Kuala_Lumpur'}).slice(0, 16).replace(' ', 'T') : '';
  const fromLocal = value => value ? new Date(value + ':00+08:00').toISOString() : null;
  const labelTables = (scope = root) => scope.querySelectorAll('.k-table').forEach(table => {
    const headers = [...table.tHead.rows[0].cells].map(cell => cell.textContent.trim());
    for (const row of table.tBodies[0].rows) [...row.cells].forEach((cell, index) => {
      cell.dataset.label = headers[index] || '';
      // Stacked (narrow) tables lay cells out as label + value; keep multi-part values together.
      if (index && !cell.classList.contains('k-cell-actions') && cell.childNodes.length > 1) { const wrap = document.createElement('div'); wrap.append(...cell.childNodes); cell.append(wrap); }
    });
  });
  const resetLabel = reset => reset ? t('reset_' + reset) : '';

  /* ---------- Packages ---------- */
  let packagePage = 1;
  async function packages() {
    const data = await api('/api/admin/store?page=' + packagePage);
    if (context.active() !== 'packages') return;
    if (!data.success) return context.fail(data.message);
    const pages = Math.max(1, Math.ceil(data.total / data.pageSize));
    const includes = item => {
      const parts = Object.entries(item.features || {}).map(([key, uses]) => {
        const rule = (item.feature_rules || {})[key] || {};
        const name = data.prices[key]?.name || key;
        return name + (uses === null ? '' : ' ' + number(uses) + (rule.reset ? ' ' + resetLabel(rule.reset) : '')) + (rule.days ? ' · ' + t('daysShort', {count: rule.days}) : '');
      });
      const coin = item.tokens + item.bonus_tokens;
      if (coin) parts.unshift(t('coinCount', {count: number(coin)}));
      return parts;
    };
    root.innerHTML = `
      ${can() ? `<div class="k-actions k-toolbar"><button type="button" class="btn btn-primary" data-create>${safe(t('createPackage'))}</button></div>` : ''}
      <section class="card custom-card">
        ${data.items.length ? `<div class="table-responsive"><table class="table k-table"><thead><tr><th scope="col">${safe(t('package'))}</th><th scope="col">${safe(t('price'))}</th><th scope="col">${safe(t('includes'))}</th><th scope="col">${safe(t('validFor'))}</th><th scope="col">${safe(t('status'))}</th><th scope="col"><span class="visually-hidden">${safe(t('actions'))}</span></th></tr></thead><tbody>
          ${data.items.map(item => {
            const parts = includes(item);
            return `<tr><td><strong>${safe(item.name)}</strong>${item.badge ? ' ' + badge(item.badge, 'neutral') : ''}${item.claim?.enabled ? `<p class="k-muted">${safe(t('freeClaims', {count: number(item.claim_count), limit: number(item.claim_limit)}))}</p>` : ''}</td>
              <td class="k-nowrap">${item.price_minor ? safe(money(item.price_minor, item.currency)) : safe(t('free'))}${item.compare_price_minor ? `<p class="k-muted"><s>${safe(money(item.compare_price_minor, item.currency))}</s>${item.promotion_active ? '' : ' · ' + safe(t('saleInactive'))}</p>` : ''}</td>
              <td><span>${safe(parts.slice(0, 3).join(', '))}</span>${parts.length > 3 ? `<p class="k-muted">${safe(t('andMore', {count: parts.length - 3}))}</p>` : ''}</td>
              <td class="k-nowrap">${item.validity_days ? safe(t('daysLong', {count: number(item.validity_days)})) : safe(t('noExpiry'))}</td>
              <td>${item.active ? badge(t('published'), 'success') : badge(t('hidden'), 'neutral')}${item.active && !item.landing_visible ? `<p class="k-muted">${safe(t('notOnLanding'))}</p>` : ''}</td>
              <td class="k-cell-actions">${can() ? `<button type="button" class="btn btn-secondary btn-sm" data-edit="${item.id}">${safe(t('edit'))}</button><button type="button" class="btn btn-secondary btn-sm" data-copy="${item.id}">${safe(t('duplicate'))}</button>` : ''}</td></tr>`;
          }).join('')}</tbody></table></div>` : `<div class="card-body k-empty"><p><strong>${safe(t('noPackages'))}</strong></p><p class="k-muted">${safe(t('noPackagesHelp'))}</p></div>`}
        ${pages > 1 ? `<nav class="card-body k-pager"><button type="button" class="btn btn-secondary" data-page="${packagePage - 1}"${packagePage <= 1 ? ' disabled' : ''}>${safe(t('previous'))}</button><span class="k-muted">${safe(t('pageOf', {page: packagePage, pages}))}</span><button type="button" class="btn btn-secondary" data-page="${packagePage + 1}"${packagePage >= pages ? ' disabled' : ''}>${safe(t('next'))}</button></nav>` : ''}
      </section>`;
    labelTables();
    root.querySelectorAll('[data-page]').forEach(button => button.onclick = () => { packagePage = Number(button.dataset.page); packages(); });
    root.querySelector('[data-create]')?.addEventListener('click', () => packageEditor(null, data.prices));
    root.querySelectorAll('[data-edit]').forEach(button => button.onclick = () => packageEditor(data.items.find(item => item.id === Number(button.dataset.edit)), data.prices));
    root.querySelectorAll('[data-copy]').forEach(button => button.onclick = () => packageEditor(data.items.find(item => item.id === Number(button.dataset.copy)), data.prices, true));
    context.stamp();
  }

  function packageEditor(item, prices, duplicate = false) {
    const editing = item && !duplicate;
    const p = item || {name: '', description: '', tokens: 0, bonus_tokens: 0, price_minor: 0, currency: 'MYR', badge: '', highlighted: false, active: false, sort_order: 10,
      features: {}, feature_rules: {}, template_tiers: ['basic', 'premium'], validity_days: 30, compare_price_minor: null, promotion_starts_at: null, promotion_ends_at: null,
      promotion_motion: 'none', landing_visible: true, claim_enabled: false, claim_starts_at: null, claim_ends_at: null, claim_limit: null, card_layout: 'hero', coin_color: 'emerald',
      hide_unavailable_tools: [], offer_headline: '', offer_cta: ''};
    const rules = p.feature_rules || {};
    const keys = Object.keys(prices);
    const row = key => {
      const price = prices[key];
      const included = Object.hasOwn(p.features || {}, key);
      const uses = included ? p.features[key] : null;
      const rule = rules[key] || {};
      const metered = price.packageMetered;
      const resettable = metered && key !== 'templates';
      return `<tr data-feature="${key}"><td><label class="form-check k-check"><input class="form-check-input" type="checkbox" name="include" value="${key}"${included ? ' checked' : ''}> <span><strong>${safe(price.name)}</strong>${price.requires?.length ? `<span class="k-muted d-block">${safe(t('needs', {names: price.requires.map(k => prices[k]?.name || k).join(', ')}))}</span>` : ''}</span></label>
          ${key === 'templates' ? `<div class="k-tiers">${['basic', 'premium'].map(tier => `<label class="form-check k-check"><input class="form-check-input" type="checkbox" name="tier" value="${tier}"${(p.template_tiers || ['basic', 'premium']).includes(tier) ? ' checked' : ''}> <span>${safe(t('tier_' + tier))}</span></label>`).join('')}</div>` : ''}</td>
        <td>${metered ? `<label class="visually-hidden" for="k-uses-${key}">${safe(t('limitFor', {name: price.name}))}</label><input class="form-control k-num-input" id="k-uses-${key}" name="uses_${key}" type="number" inputmode="numeric" min="1" max="10000" step="1" value="${uses ?? ''}" placeholder="${safe(key === 'templates' ? t('unlimitedUnlocks') : t('unlimited'))}">` : `<span class="k-muted">${safe(t('included'))}</span>`}</td>
        <td>${resettable ? `<label class="visually-hidden" for="k-reset-${key}">${safe(t('resetFor', {name: price.name}))}</label><select class="form-select" id="k-reset-${key}" name="reset_${key}"${uses === null ? ' disabled' : ''}>${['', 'day', 'week', 'month'].map(r => `<option value="${r}"${(rule.reset || '') === r ? ' selected' : ''}>${safe(r ? t('resetOption_' + r) : t('noReset'))}</option>`).join('')}</select>` : '<span class="k-muted">—</span>'}</td>
        <td><label class="visually-hidden" for="k-days-${key}">${safe(t('daysFor', {name: price.name}))}</label><input class="form-control k-num-input" id="k-days-${key}" name="days_${key}" type="number" inputmode="numeric" min="1" max="3650" step="1" value="${rule.days ?? ''}" placeholder="${safe(t('wholePackage'))}"></td></tr>`;
    };
    const form = document.createElement('form');
    form.className = 'k-stack'; form.noValidate = true;
    form.innerHTML = `
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('basics'))}</h3>
        <div class="k-grid-2"><div><label class="form-label" for="k-p-name">${safe(t('name'))}</label><input class="form-control" id="k-p-name" name="name" maxlength="80" required value="${safe(duplicate ? t('copyOf', {name: p.name}) : p.name)}"></div>
        <div><label class="form-label" for="k-p-badge">${safe(t('badgeLabel'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-p-badge" name="badge" maxlength="30" value="${safe(p.badge || '')}" placeholder="${safe(t('badgeExample'))}"></div></div>
        <div><label class="form-label" for="k-p-desc">${safe(t('description'))} <span class="k-muted">${safe(t('optional'))}</span></label><textarea class="form-control" id="k-p-desc" name="description" rows="2" maxlength="300">${safe(p.description || '')}</textarea></div>
        <div class="k-switches">
          <label class="form-check form-switch k-check"><input class="form-check-input" type="checkbox" role="switch" name="active"${p.active && !duplicate ? ' checked' : ''}> <span><strong>${safe(t('published'))}</strong><span class="k-muted d-block">${safe(t('publishedHelp'))}</span></span></label>
          <label class="form-check form-switch k-check"><input class="form-check-input" type="checkbox" role="switch" name="landingVisible"${p.landing_visible ? ' checked' : ''}> <span><strong>${safe(t('onLanding'))}</strong></span></label>
          <label class="form-check form-switch k-check"><input class="form-check-input" type="checkbox" role="switch" name="highlighted"${p.highlighted ? ' checked' : ''}> <span><strong>${safe(t('highlight'))}</strong></span></label>
        </div></section>
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('priceAndCoin'))}</h3>
        <div class="k-grid-3">
          <div><label class="form-label" for="k-p-price">${safe(t('priceRm'))}</label><input class="form-control" id="k-p-price" name="price" type="number" inputmode="decimal" min="0" max="1000000" step="0.01" required value="${(p.price_minor / 100).toFixed(2)}"><p class="k-muted">${safe(t('priceHelp'))}</p></div>
          <div><label class="form-label" for="k-p-compare">${safe(t('originalPrice'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-p-compare" name="compare" type="number" inputmode="decimal" min="0" step="0.01" value="${p.compare_price_minor === null ? '' : (p.compare_price_minor / 100).toFixed(2)}"><p class="k-muted">${safe(t('originalPriceHelp'))}</p></div>
          <div><label class="form-label" for="k-p-validity">${safe(t('packageValidity'))}</label><input class="form-control" id="k-p-validity" name="validity" type="number" inputmode="numeric" min="1" max="3650" step="1" value="${p.validity_days ?? ''}" placeholder="${safe(t('noExpiry'))}"><p class="k-muted">${safe(t('validityHelp'))}</p></div>
          <div><label class="form-label" for="k-p-coin">${safe(t('coinIncluded'))}</label><input class="form-control" id="k-p-coin" name="tokens" type="number" inputmode="numeric" min="0" max="10000" step="1" value="${p.tokens}"></div>
          <div><label class="form-label" for="k-p-bonus">${safe(t('bonusCoin'))}</label><input class="form-control" id="k-p-bonus" name="bonusTokens" type="number" inputmode="numeric" min="0" max="10000" step="1" value="${p.bonus_tokens}"></div>
        </div>
        <div class="k-grid-2"><div><label class="form-label" for="k-p-sale-start">${safe(t('saleStarts'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-p-sale-start" name="saleStart" type="datetime-local" value="${localInput(p.promotion_starts_at)}"></div>
        <div><label class="form-label" for="k-p-sale-end">${safe(t('saleEnds'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-p-sale-end" name="saleEnd" type="datetime-local" value="${localInput(p.promotion_ends_at)}"><p class="k-muted">${safe(t('malaysiaTime'))}</p></div></div>
      </section>
      <section class="k-section k-stack"><h3 class="k-subtitle">${safe(t('benefits'))}</h3><p class="k-muted">${safe(t('benefitsHelp'))}</p>
        <div class="table-responsive"><table class="table k-table k-rules"><thead><tr><th scope="col">${safe(t('feature'))}</th><th scope="col">${safe(t('limit'))}</th><th scope="col">${safe(t('resets'))}</th><th scope="col">${safe(t('validForDays'))}</th></tr></thead><tbody>${keys.map(row).join('')}</tbody></table></div>
        <details class="k-details"><summary>${safe(t('hideTools'))}</summary><p class="k-muted">${safe(t('hideToolsHelp'))}</p>
          ${['ai_assist', 'ai_refine', 'ai_review', 'ai_cover_letter'].map(key => `<label class="form-check k-check"><input class="form-check-input" type="checkbox" name="hide" value="${key}"${(p.hide_unavailable_tools || []).includes(key) ? ' checked' : ''}> <span>${safe(prices[key]?.name || key)}</span></label>`).join('')}</details>
      </section>
      <details class="k-details"><summary>${safe(t('presentation'))}</summary><div class="k-stack mt-3">
        <div class="k-grid-3">
          <div><label class="form-label" for="k-p-layout">${safe(t('cardLayout'))}</label><select class="form-select" id="k-p-layout" name="cardLayout">${['hero', 'row'].map(v => `<option value="${v}"${p.card_layout === v ? ' selected' : ''}>${safe(t('layout_' + v))}</option>`).join('')}</select></div>
          <div><label class="form-label" for="k-p-colour">${safe(t('coinColour'))}</label><select class="form-select" id="k-p-colour" name="coinColor">${['emerald', 'gold', 'sapphire', 'amethyst', 'rose', 'slate'].map(v => `<option value="${v}"${p.coin_color === v ? ' selected' : ''}>${safe(t('colour_' + v))}</option>`).join('')}</select></div>
          <div><label class="form-label" for="k-p-order">${safe(t('sortOrder'))}</label><input class="form-control" id="k-p-order" name="sortOrder" type="number" inputmode="numeric" min="0" max="100000" step="1" value="${p.sort_order}"></div>
          <div><label class="form-label" for="k-p-motion">${safe(t('saleEffect'))}</label><select class="form-select" id="k-p-motion" name="motion">${['none', 'glow', 'shine'].map(v => `<option value="${v}"${(p.promotion_motion || 'none') === v ? ' selected' : ''}>${safe(t('motion_' + v))}</option>`).join('')}</select></div>
        </div>
        <div class="k-grid-2"><div><label class="form-label" for="k-p-headline">${safe(t('offerHeadline'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-p-headline" name="offerHeadline" maxlength="100" value="${safe(p.offer_headline || '')}"></div>
        <div><label class="form-label" for="k-p-cta">${safe(t('offerButton'))} <span class="k-muted">${safe(t('optional'))}</span></label><input class="form-control" id="k-p-cta" name="offerCta" maxlength="40" value="${safe(p.offer_cta || '')}"></div></div>
      </div></details>
      <details class="k-details"${p.claim_enabled ? ' open' : ''}><summary>${safe(t('freeClaimsTitle'))}</summary><div class="k-stack mt-3">
        <label class="form-check form-switch k-check"><input class="form-check-input" type="checkbox" role="switch" name="claimEnabled"${p.claim_enabled ? ' checked' : ''}> <span><strong>${safe(t('claimEnabled'))}</strong><span class="k-muted d-block">${safe(t('claimHelp'))}</span></span></label>
        <div class="k-grid-3"><div><label class="form-label" for="k-p-claim-start">${safe(t('claimStarts'))}</label><input class="form-control" id="k-p-claim-start" name="claimStart" type="datetime-local" value="${localInput(p.claim_starts_at)}"></div>
        <div><label class="form-label" for="k-p-claim-end">${safe(t('claimEnds'))}</label><input class="form-control" id="k-p-claim-end" name="claimEnd" type="datetime-local" value="${localInput(p.claim_ends_at)}"></div>
        <div><label class="form-label" for="k-p-claim-limit">${safe(t('claimLimit'))}</label><input class="form-control" id="k-p-claim-limit" name="claimLimit" type="number" inputmode="numeric" min="1" max="1000000" step="1" value="${p.claim_limit ?? ''}"></div></div>
      </div></details>
      <p class="k-error" role="alert"></p>
      <div class="k-actions k-sticky-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(editing ? t('saveChanges') : t('createPackage'))}</button></div>`;
    const view = sheet(editing ? t('editPackage', {name: p.name}) : duplicate ? t('duplicatePackage') : t('createPackage'), form, {wide: true});
    labelTables(form);
    form.querySelector('[data-cancel]').onclick = view.requestClose;
    // Including a feature also includes what it needs; a reset needs a usage limit.
    form.addEventListener('change', event => {
      const box = event.target;
      if (box.name === 'include' && box.checked) for (const need of prices[box.value]?.requires || []) { const other = form.querySelector(`input[name="include"][value="${need}"]`); if (other) other.checked = true; }
      if (box.name?.startsWith('uses_')) { const key = box.name.slice(5); const reset = form.querySelector(`[name="reset_${key}"]`); if (reset) { reset.disabled = box.value === ''; if (box.value === '') reset.value = ''; } if (box.value !== '') form.querySelector(`input[name="include"][value="${key}"]`).checked = true; }
    });
    form.addEventListener('input', event => {
      if (event.target.name?.startsWith('uses_')) { const key = event.target.name.slice(5); const reset = form.querySelector(`[name="reset_${key}"]`); if (reset) reset.disabled = event.target.value === ''; }
    });
    form.onsubmit = async event => {
      event.preventDefault();
      const error = form.querySelector('.k-error');
      error.textContent = '';
      if (!form.checkValidity()) return form.reportValidity();
      const features = {}; const featureRules = {};
      for (const box of form.querySelectorAll('input[name="include"]:checked')) {
        const key = box.value;
        const usesInput = form.querySelector(`[name="uses_${key}"]`);
        const uses = usesInput && usesInput.value !== '' ? Number(usesInput.value) : null;
        features[key] = uses;
        const reset = form.querySelector(`[name="reset_${key}"]`)?.value || null;
        const days = form.querySelector(`[name="days_${key}"]`).value;
        if ((reset && uses !== null) || days) featureRules[key] = {reset: uses !== null ? reset : null, days: days ? Number(days) : null};
      }
      const tiers = [...form.querySelectorAll('input[name="tier"]:checked')].map(box => box.value);
      if (Object.hasOwn(features, 'templates') && !tiers.length) { error.textContent = t('chooseTier'); return; }
      const compare = form.compare.value === '' ? null : Math.round(Number(form.compare.value) * 100);
      const claimEnabled = form.claimEnabled.checked;
      const body = {
        name: form.name.value, description: form.description.value, badge: form.badge.value, highlighted: form.highlighted.checked, active: form.active.checked,
        tokens: Number(form.tokens.value || 0), bonusTokens: Number(form.bonusTokens.value || 0), priceMinor: Math.round(Number(form.price.value || 0) * 100), currency: p.currency || 'MYR',
        sortOrder: Number(form.sortOrder.value || 0), features, featureRules, templateTiers: tiers.length ? tiers : ['basic', 'premium'],
        validityDays: form.validity.value === '' ? null : Number(form.validity.value), comparePriceMinor: compare,
        promotionStartsAt: fromLocal(form.saleStart.value), promotionEndsAt: fromLocal(form.saleEnd.value), promotionMotion: form.motion.value,
        landingVisible: form.landingVisible.checked, claimEnabled, claimStartsAt: fromLocal(form.claimStart.value), claimEndsAt: fromLocal(form.claimEnd.value),
        claimLimit: form.claimLimit.value === '' ? null : Number(form.claimLimit.value), cardLayout: form.cardLayout.value, coinColor: form.coinColor.value,
        hideUnavailableTools: [...form.querySelectorAll('input[name="hide"]:checked')].map(box => box.value), offerHeadline: form.offerHeadline.value, offerCta: form.offerCta.value,
        ...(editing ? {version: p.version} : {}),
      };
      const button = form.querySelector('[type=submit]');
      button.disabled = true;
      const result = await api(editing ? '/api/admin/store/packages/' + p.id : '/api/admin/store/packages', {method: editing ? 'PUT' : 'POST', body: JSON.stringify(body)});
      button.disabled = false;
      if (!result.success) { error.textContent = result.message || t('failed'); error.scrollIntoView({block: 'nearest'}); return; }
      view.close(); toast(editing ? t('packageSaved') : t('packageCreated'), editing ? t('packageSavedHelp') : ''); packages();
    };
  }

  /* ---------- Feature prices ---------- */
  async function featureprices() {
    const data = await api('/api/admin/pricing');
    if (context.active() !== 'featureprices') return;
    if (!data.success) return context.fail(data.message);
    const rows = Object.values(data.prices);
    root.innerHTML = `<section class="card custom-card"><div class="table-responsive"><table class="table k-table"><thead><tr><th scope="col">${safe(t('feature'))}</th><th scope="col">${safe(t('accessRule'))}</th><th scope="col">${safe(t('coinPrice'))}</th><th scope="col"><span class="visually-hidden">${safe(t('actions'))}</span></th></tr></thead><tbody>
        ${rows.map(price => `<tr><td><strong>${safe(price.name)}</strong>${price.requires?.length ? `<p class="k-muted">${safe(t('needs', {names: price.requires.map(k => data.prices[k]?.name || k).join(', ')}))}</p>` : ''}</td>
          <td>${badge(t('mode_' + price.mode), price.mode === 'free' ? 'success' : price.mode === 'package_only' ? 'neutral' : 'warning')}</td>
          <td class="k-num">${['unlock', 'per_use'].includes(price.mode) ? safe(t('coinCount', {count: number(price.cost)})) : '—'}</td>
          <td class="k-cell-actions">${can() && !price.key.startsWith('mochi_') ? `<button type="button" class="btn btn-secondary btn-sm" data-edit="${price.key}">${safe(t('change'))}</button>` : price.key.startsWith('mochi_') ? `<span class="k-muted">${safe(t('mochiPackages'))}</span>` : ''}</td></tr>`).join('')}
      </tbody></table></div></section>`;
    labelTables();
    root.querySelectorAll('[data-edit]').forEach(button => button.onclick = () => {
      const price = data.prices[button.dataset.edit];
      const modes = ['package_only', 'free', 'unlock', ...(price.perUseAllowed ? ['per_use'] : [])];
      const form = document.createElement('form');
      form.className = 'k-stack'; form.noValidate = true;
      form.innerHTML = `<fieldset><legend class="form-label">${safe(t('accessRule'))}</legend>${modes.map(mode => `<label class="form-check k-check"><input class="form-check-input" type="radio" name="mode" value="${mode}"${price.mode === mode ? ' checked' : ''}> <span><strong>${safe(t('mode_' + mode))}</strong><span class="k-muted d-block">${safe(t('modeHelp_' + mode))}</span></span></label>`).join('')}</fieldset>
        <div data-cost><label class="form-label" for="k-fp-cost">${safe(t('coinPrice'))}</label><input class="form-control k-num-input" id="k-fp-cost" name="cost" type="number" inputmode="numeric" min="1" max="10000" step="1" value="${price.cost || ''}"></div>
        <p class="k-muted">${safe(t('existingKept'))}</p>
        <p class="k-error" role="alert"></p><div class="k-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(t('saveChanges'))}</button></div>`;
      const view = sheet(price.name, form);
      const sync = () => { form.querySelector('[data-cost]').hidden = !['unlock', 'per_use'].includes(form.mode.value); };
      sync(); form.addEventListener('change', sync);
      form.querySelector('[data-cancel]').onclick = view.requestClose;
      form.onsubmit = async event => {
        event.preventDefault();
        const paid = ['unlock', 'per_use'].includes(form.mode.value);
        if (paid && !(Number(form.cost.value) >= 1)) { form.querySelector('.k-error').textContent = t('costRequired'); form.cost.focus(); return; }
        const result = await api('/api/admin/pricing/' + price.key, {method: 'PUT', body: JSON.stringify({mode: form.mode.value, cost: paid ? Number(form.cost.value) : 0, version: price.version})});
        if (!result.success) { form.querySelector('.k-error').textContent = result.message || t('failed'); return; }
        view.close(); toast(t('priceSaved')); featureprices();
      };
    });
    context.stamp();
  }

  /* ---------- Template prices ---------- */
  async function templateprices() {
    const data = await api('/api/admin/pricing/templates');
    if (context.active() !== 'templateprices') return;
    if (!data.success) return context.fail(data.message);
    root.innerHTML = `<p class="k-muted k-intro">${safe(t('galleryRule', {rule: t('mode_' + data.gallery.mode)}))}</p>
      <section class="card custom-card"><div class="table-responsive"><table class="table k-table"><thead><tr><th scope="col">${safe(t('design'))}</th><th scope="col">${safe(t('collection'))}</th><th scope="col">${safe(t('priceRule'))}</th><th scope="col">${safe(t('boughtBy'))}</th><th scope="col"><span class="visually-hidden">${safe(t('actions'))}</span></th></tr></thead><tbody>
        ${data.items.map(item => `<tr><td><div class="k-design"><img src="/img/templates/${safe(item.id)}-320.webp" width="40" height="57" alt="" loading="lazy"><strong>${safe(item.name)}</strong></div></td>
          <td>${safe(t('tier_' + item.tier))}</td>
          <td>${item.mode === 'standard' ? safe(t('rule_standard')) : item.mode === 'free' ? badge(t('rule_free'), 'success') : badge(t('coinCount', {count: number(item.cost)}), 'warning')}</td>
          <td class="k-num">${safe(number(item.owners))}</td>
          <td class="k-cell-actions">${can() ? `<button type="button" class="btn btn-secondary btn-sm" data-edit="${safe(item.id)}">${safe(t('change'))}</button>` : ''}</td></tr>`).join('')}
      </tbody></table></div></section>`;
    labelTables();
    root.querySelectorAll('[data-edit]').forEach(button => button.onclick = () => {
      const item = data.items.find(i => i.id === button.dataset.edit);
      const form = document.createElement('form');
      form.className = 'k-stack'; form.noValidate = true;
      form.innerHTML = `<fieldset><legend class="form-label">${safe(t('priceRule'))}</legend>${['standard', 'free', 'coin'].map(mode => `<label class="form-check k-check"><input class="form-check-input" type="radio" name="mode" value="${mode}"${item.mode === mode ? ' checked' : ''}> <span><strong>${safe(t('rule_' + mode))}</strong><span class="k-muted d-block">${safe(t('ruleHelp_' + mode, {tier: t('tier_' + item.tier)}))}</span></span></label>`).join('')}</fieldset>
        <div data-cost><label class="form-label" for="k-tp-cost">${safe(t('coinPrice'))}</label><input class="form-control k-num-input" id="k-tp-cost" name="cost" type="number" inputmode="numeric" min="1" max="10000" step="1" value="${item.cost || ''}"></div>
        <p class="k-muted">${safe(t('boughtKept'))}</p>
        <p class="k-error" role="alert"></p><div class="k-actions"><button type="button" class="btn btn-secondary" data-cancel>${safe(t('cancel'))}</button><button class="btn btn-primary" type="submit">${safe(t('saveChanges'))}</button></div>`;
      const view = sheet(item.name, form, {compact: true});
      const sync = () => { form.querySelector('[data-cost]').hidden = form.mode.value !== 'coin'; };
      sync(); form.addEventListener('change', sync);
      form.querySelector('[data-cancel]').onclick = view.requestClose;
      form.onsubmit = async event => {
        event.preventDefault();
        if (form.mode.value === 'coin' && !(Number(form.cost.value) >= 1)) { form.querySelector('.k-error').textContent = t('costRequired'); form.cost.focus(); return; }
        const result = await api('/api/admin/pricing/templates/' + item.id, {method: 'PUT', body: JSON.stringify({mode: form.mode.value, cost: form.mode.value === 'coin' ? Number(form.cost.value) : 0, version: item.version})});
        if (!result.success) { form.querySelector('.k-error').textContent = result.message || t('failed'); return; }
        view.close(); toast(t('priceSaved')); templateprices();
      };
    });
    context.stamp();
  }

  /* ---------- Check access ---------- */
  let checkedUser = null;
  async function accesscheck() {
    const requested = Number(new URLSearchParams(location.search).get('user') || 0);
    root.innerHTML = `<section class="card custom-card"><form class="card-body k-inline-form" data-search novalidate>
        <div class="k-grow"><label class="form-label" for="k-ac-q">${safe(t('findAccount'))}</label><input class="form-control" id="k-ac-q" name="q" type="search" minlength="2" maxlength="120" placeholder="${safe(t('findExample'))}" autocomplete="off"></div>
        <button class="btn btn-primary" type="submit">${safe(t('search'))}</button></form>
        <div data-results></div></section>
      <div data-explain></div>`;
    const results = root.querySelector('[data-results]');
    root.querySelector('[data-search]').onsubmit = async event => {
      event.preventDefault();
      const q = event.currentTarget.q.value.trim();
      if (q.length < 2) { results.innerHTML = `<p class="card-body k-muted">${safe(t('typeTwo'))}</p>`; return; }
      const found = await api('/api/admin/store/accounts?search=' + encodeURIComponent(q));
      if (!found.success) { results.innerHTML = `<p class="card-body">${safe(found.message)}</p>`; return; }
      results.innerHTML = found.items.length ? `<ul class="k-list k-pick-list" aria-label="${safe(t('matches'))}">${found.items.map(u => `<li><div><strong>${safe(u.first_name + ' ' + u.last_name)}</strong><p class="k-muted">${safe(u.email)} · #${u.id}</p></div><button type="button" class="btn btn-secondary btn-sm" data-pick="${u.id}">${safe(t('check'))}</button></li>`).join('')}</ul>` : `<p class="card-body k-muted">${safe(t('noMatches'))}</p>`;
      results.querySelectorAll('[data-pick]').forEach(button => button.onclick = () => explain(Number(button.dataset.pick)));
    };
    if (requested || checkedUser) explain(requested || checkedUser);
    context.stamp();
  }

  async function explain(userId) {
    checkedUser = userId;
    history.replaceState(null, '', '/admin/accesscheck?user=' + userId);
    const box = root.querySelector('[data-explain]');
    box.innerHTML = `<p class="k-muted" role="status">${safe(t('loading'))}</p>`;
    const data = await api('/api/admin/pricing/check?userId=' + userId);
    if (!box.isConnected) return;
    if (!data.success) { box.innerHTML = `<div class="card custom-card"><div class="card-body"><p>${safe(data.message)}</p></div></div>`; return; }
    const why = f => {
      if (f.state === 'blocked') return t('why_blocked');
      if (f.state === 'included') return f.unlimited ? t('why_unlimited', {pkg: f.packageName}) : t('why_uses', {pkg: f.packageName, count: number(f.usesLeft)}) + (f.resetsAt ? ' · ' + t('why_resets', {date: formatDate(f.resetsAt)}) : '');
      if (f.state === 'exhausted') return t('why_exhausted') + (f.resetsAt ? ' · ' + t('why_resets', {date: formatDate(f.resetsAt)}) : '');
      if (f.state === 'public') return t('why_free');
      if (f.state === 'unlocked') return t('why_unlockedCoin');
      if (f.state === 'prepaid') return t('why_prepaid', {count: number(f.credits)});
      if (f.state === 'token_fallback') return t('why_coin', {count: number(f.cost)});
      return t('why_locked');
    };
    const allowedTemplates = data.templates.filter(item => item.allowed).length;
    box.innerHTML = `
      <section class="card custom-card"><div class="card-body k-row"><div><h2 class="k-subtitle">${safe(data.user.name)}</h2><p class="k-muted">${safe(data.user.email)} · #${data.user.id} · ${safe(t('coinAvailable', {count: number(data.wallet.available)}))}</p></div>
        ${context.can('users.view') ? `<a class="btn btn-secondary" href="/admin/users/${data.user.id}" data-profile>${safe(t('openProfile'))}</a>` : ''}</div></section>
      <section class="card custom-card"><div class="card-header"><h2 class="card-title">${safe(t('features'))}</h2></div><div class="table-responsive"><table class="table k-table"><thead><tr><th scope="col">${safe(t('feature'))}</th><th scope="col">${safe(t('canUse'))}</th><th scope="col">${safe(t('why'))}</th></tr></thead><tbody>
        ${data.features.map(f => `<tr><td><strong>${safe(f.name)}</strong></td><td>${f.allowed ? badge(t('yes'), 'success') : badge(f.state === 'blocked' ? t('turnedOff') : t('no'), f.state === 'blocked' ? 'danger' : 'neutral')}</td><td>${safe(why(f))}</td></tr>`).join('')}
      </tbody></table></div></section>
      <section class="card custom-card"><div class="card-body k-stack"><h2 class="k-subtitle">${safe(t('templatesTitle', {count: allowedTemplates, total: data.templates.length}))}</h2>
        <details class="k-details"><summary>${safe(t('showDesigns'))}</summary><ul class="k-list">${data.templates.map(item => `<li><div><strong>${safe(item.name)}</strong> <span class="k-muted">${safe(t('tier_' + item.tier))}</span></div><span>${item.allowed ? badge(item.label, 'success') : badge(item.label, 'neutral')}</span></li>`).join('')}</ul></details></div></section>
      <div class="k-split">
        <section class="card custom-card"><div class="card-body"><h2 class="k-subtitle">${safe(t('activeGrants'))}</h2>${data.grants.length ? `<ul class="k-list">${data.grants.map(g => `<li><div><strong>${safe(g.package_name)}</strong><p class="k-muted">${safe(g.expires_at ? t('until', {date: formatDate(g.expires_at)}) : t('noExpiry'))}</p></div></li>`).join('')}</ul>` : `<p class="k-muted">${safe(t('noGrants'))}</p>`}</div></section>
        <section class="card custom-card"><div class="card-body"><h2 class="k-subtitle">${safe(t('turnedOffTitle'))}</h2>${data.blocks.length ? `<ul class="k-list">${data.blocks.map(b => `<li><div><strong>${safe(b.name)}</strong><p class="k-muted">${safe(b.reason)}${b.expiresAt ? ' · ' + safe(t('until', {date: formatDate(b.expiresAt)})) : ''}</p></div></li>`).join('')}</ul>` : `<p class="k-muted">${safe(t('noBlocks'))}</p>`}</div></section>
      </div>`;
    labelTables();
    box.querySelector('[data-profile]')?.addEventListener('click', event => { if (event.button || event.metaKey || event.ctrlKey) return; event.preventDefault(); history.pushState(null, '', '/admin/users/' + data.user.id + '?tab=packages'); context.show('users'); });
  }

  return {views: {packages, featureprices, templateprices, accesscheck}};
};
