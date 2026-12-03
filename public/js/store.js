document.addEventListener('DOMContentLoaded', () => {
  const host = document.getElementById('token-store-content');
  if (!host) return;
  const status = document.getElementById('store-status');
  const {safe, number, date, money, balance, card, coin} = ReGenCommerce;
  const t = ReGenText.get;
  const copy = (key, fields = {}) => safe(t('store.' + key).replace(/\{([a-z]+)\}/g, (match, field) => fields[field] ?? match));
  const activity = document.body.dataset.tokenView === 'activity';
  const feature = new URLSearchParams(location.search).get('feature') || '';
  const pages = {activity: 1, hero: 1, row: 1, owned: 1};
  // The welcome steps link straight to one free package, which may sit on a later page of its list.
  const target = new URLSearchParams(location.search);
  const claimTarget = Number(target.get('claim')) || 0;
  if (claimTarget && ['hero', 'row'].includes(target.get('layout'))) pages[target.get('layout')] = Math.max(1, Math.min(10000, Number(target.get('page')) || 1));
  const sessionReady = Api.getMe();
  const recovery = document.createElement('div');
  recovery.className = 'store-load-recovery';
  recovery.hidden = true;
  const recoveryMessage = document.createElement('p');
  recoveryMessage.setAttribute('role','status');
  const retry = document.createElement('button');
  retry.type = 'button';
  retry.className = 'btn btn-secondary';
  retry.textContent = t('common.retry');
  recovery.append(recoveryMessage,retry);
  host.before(recovery);
  let current = null;
  let pending = false;
  let reload = false;
  let initialAnchor = true;
  let timer, boundaryTimer;

  function scheduleOffers(items) {
    clearTimeout(boundaryTimer);
    const now = Date.now();
    const future = items.flatMap(item => [item.promotion_starts_at, item.promotion_ends_at, item.claim?.startsAt, item.claim?.endsAt])
      .filter(Boolean).map(value => Api.parseDate(value)?.getTime()).filter(time => time > now);
    if (future.length) {
      boundaryTimer = setTimeout(() => { if (!document.hidden) load(); }, Math.min(2147483647, Math.min(...future) - now + 100));
    }
  }

  function pagination(key, page, total, title) {
    if (total <= 1) return '';
    return `<nav class="token-pagination" aria-label="${title}">
      <button class="btn btn-secondary" type="button" data-pager="${key}" data-direction="-1"${page <= 1 ? ' disabled' : ''}>${copy('previous')}</button>
      <span>${copy('pageCount', {page, total})}</span>
      <button class="btn btn-secondary" type="button" data-pager="${key}" data-direction="1"${page >= total ? ' disabled' : ''}>${copy('next')}</button>
    </nav>`;
  }

  function activityView(response) {
    const aiFeatures = {assist: 'ai_assist', refine: 'ai_refine', cover_letter: 'ai_cover_letter', review: 'ai_review'};
    const heading = safe(t('nav.tokens'));
    const rows = response.ledger.map(item => {
      const reason = item.reason
        .replace(/AI: (assist|refine|cover_letter|review)/, (found, key) => response.prices[aiFeatures[key]]?.name ?? found)
        .replace(/: ([a-z_]+)$/, (found, key) => response.prices[key] ? ': ' + response.prices[key].name : found);
      const positive = Number(item.amount) > 0;
      const detail = item.bucket === 'saved' ? copy('savedBalance', {count: number(item.balance_after)})
        : item.bucket === 'base' ? safe(t('commerce.base')) : copy('packageUse');
      return `<li><div><h3>${safe(reason)}</h3><time>${safe(date(item.created_at))}</time></div>
        <div class="token-history-change${positive ? ' is-positive' : ''}">${positive ? '+' : ''}${number(item.amount)}<small>${detail}</small></div></li>`;
    }).join('');
    const credits = response.credits.map(credit => `<article class="token-credit">
      <p>${safe(response.prices[credit.feature_key]?.name || credit.feature_key)}<small>${number(credit.paid_tokens)} Coin · ${copy(credit.state === 'held' ? 'inProgress' : 'ready')}</small></p>
      <button class="btn btn-secondary" type="button" data-refund="${Number(credit.id)}"${credit.state === 'held' ? ' disabled' : ''}>${copy('returnCredit')}</button>
    </article>`).join('');
    return balance(response.balance, {activity: true}) + `<section class="token-section">
      <h2>${copy('recentActivity')}</h2>
      ${rows ? '<ol class="token-history">' + rows + '</ol>' : '<p class="token-empty">' + copy('activityEmpty') + '</p>'}
      ${pagination('activity', pages.activity, Math.max(Math.ceil(response.total / response.pageSize), Math.ceil(response.creditTotal / 10)), heading)}
    </section>${credits ? '<section class="token-section"><h2>' + copy('prepaid') + '</h2><div class="token-used-credits">' + credits + '</div></section>' : ''}`;
  }

  function packageView(response) {
    function offers(layout, title) {
      const group = response.sections[layout];
      if (!group.total) return '';
      return `<section class="token-section" id="${layout === 'hero' ? 'token-packages' : 'token-quick-offers'}">
        <div class="token-section-head"><h2>${title}</h2></div>
        <div class="${layout === 'hero' ? 'token-package-grid' : 'token-offer-list'}">${group.items.map(item =>
          `<div class="store-catalog-item${Number(item.id) === claimTarget ? ' is-onboarding-target' : ''}" id="package-offer-${Number(item.id)}">${card(item, response.prices, false, {catalog: true,
            claimLabel: Number(item.id) === claimTarget ? t('welcome.claimButton') : ''})}</div>`
        ).join('')}</div>
        ${pagination(layout, group.page, Math.ceil(group.total / group.pageSize), title)}
      </section>`;
    }
    const owned = response.grants.map(grant => {
      const saved = grant.credited_tokens || !grant.features.length
        ? `<li><span>${copy('savedCredited')}</span><strong>${number(grant.credited_tokens)}</strong></li>` : '';
      const benefits = grant.features.map(feature => {
        const label = feature.key === 'templates'
          ? (feature.tiers || ['basic', 'premium']).map(tier => t('commerce.' + tier)).join(' + ') + ' · ' + t('nav.templates')
          : feature.name;
        const remaining = feature.expired ? safe(window.ReGenText?.get('commerce.featureEnded', 'Ended') || 'Ended')
          : feature.remaining === null ? (feature.unlimited ? safe(t('commerce.unlimited')) : copy('included'))
          : copy('usesLeft', {left: number(feature.remaining), total: number(feature.included)})
            + (feature.reset ? ' <small>' + safe(window.ReGenText?.get('commerce.resets_' + feature.reset, {day:'resets daily',week:'resets weekly',month:'resets monthly'}[feature.reset]) || '') + '</small>' : '');
        return `<li><span>${safe(label)}</span><strong>${remaining}</strong></li>`;
      }).join('');
      return `<article class="token-owned"><div><h3>${safe(grant.package_name)}</h3>
        <span>${grant.expires_at ? copy('expires', {date: date(grant.expires_at)}) : safe(t('commerce.noExpiry'))}</span></div>
        <ul>${saved}${benefits}</ul></article>`;
    }).join('');
    const filter = response.feature && response.prices[response.feature]
      ? `<div class="package-filter"><h2>${copy('filtered', {feature: response.prices[response.feature].name})}</h2>
        <a class="btn btn-secondary" href="/store#package-offers">${copy('seeAll')}</a></div>` : '';
    const featured = offers('hero', copy('featured'));
    const {title, description, notice} = response.policy;
    const quick = offers('row', copy('quickOffers'));
    const listed = [...response.sections.hero.items, ...response.sections.row.items];
    const spotlight = response.policy.enabled && !response.feature
      ? listed.find(item =>
        item.claim?.enabled ? item.claim.state === 'available' : item.promotion_active && Number(item.discount_percent) > 0)
      : null;
    const artwork = tint => `<div class="store-catalog-art" aria-hidden="true">${coin('large', tint)}${coin('large', tint)}</div>`;
    const packageLead = spotlight ? `<section class="store-catalog-lead store-current-offer" aria-labelledby="store-catalog-title">
        <div><h2 id="store-catalog-title">${safe(spotlight.offer_headline || spotlight.name)}</h2></div>
        <div class="store-offer-cta"><div class="store-offer-price"><strong>${spotlight.claim?.enabled ? safe(t('commerce.free')) : safe(money(spotlight.display_price_minor,spotlight.currency))}</strong>
          ${spotlight.claim?.enabled?'':`<s>${safe(money(spotlight.compare_price_minor,spotlight.currency))}</s>`}</div>
          <a class="btn btn-secondary" href="#package-offer-${Number(spotlight.id)}">${copy('reviewOffer')}</a></div>
        ${artwork(spotlight.coin_color)}
      </section>`
      : !response.feature && (featured || quick) ? `<section class="store-catalog-lead" aria-labelledby="store-catalog-title">
        <h2 id="store-catalog-title">${copy('catalogTitle')}</h2>
        <a class="btn btn-secondary" href="#package-offers">${copy('explore')}</a>
        ${artwork(listed.find(item => item.highlighted)?.coin_color ?? 'gold')}
      </section>` : '';
    const catalogueTitle = title === 'Packages for your next application' ? t('store.catalogTitle') : title;
    const catalogueDescription = description === 'Choose the features and uses you need.' ? t('public.packageDescription') : description;
    const repeatsTitle = packageLead && !spotlight && catalogueTitle === t('store.catalogTitle');
    return `<div class="store-catalog-header${packageLead?'':' store-catalog-wallet-only'}">${packageLead}${balance(response.balance, {compact:true})}</div>`
      + `<div id="package-offers" class="package-offers-anchor"><header class="store-presentation-intro">
        ${repeatsTitle ? '' : `<h2>${safe(catalogueTitle)}</h2>`}${catalogueDescription ? `<p>${safe(catalogueDescription)}</p>` : ''}
        ${notice ? `<p class="token-offers-notice">${safe(notice)}</p>` : ''}</header>${filter}${featured}${quick}
        ${featured || quick ? '' : '<section class="token-section"><p class="token-empty">' + copy(response.feature ? 'noMatches' : response.policy.enabled ? 'comingSoon' : 'paused') + '</p></section>'}
      </div>`
      + (owned ? `<section class="token-section token-your-packages" id="your-packages"><div class="token-section-head"><h2>${copy('owned')}</h2></div>
        <div class="token-owned-grid">${owned}</div>${pagination('owned', pages.owned, Math.ceil(response.grantTotal / 10), copy('owned'))}</section>` : '');
  }

  function announce(message, success = false) {
    status.textContent = message;
    status.classList.toggle('is-success', success);
  }

  async function load() {
    if (pending) { reload = true; return; }
    const recovering = document.activeElement === retry;
    pending = true;
    retry.disabled = true;
    host.setAttribute('aria-busy', 'true');
    try {
      const response = await (activity ? Api.getTokenActivity(pages.activity)
        : Api.getTokenStore(1, 1, pages.hero, pages.row, pages.owned, feature));
      if (!response.success) throw new Error(response.message || t('store.loadError'));
      current = response;
      window.ReGenTokens?.updateBalance(response.balance);
      const focused = document.activeElement;
      const pager = host.contains(focused) && focused.dataset.pager;
      const direction = focused.dataset.direction;
      const walletOpen = host.querySelector('.store-wallet-breakdown')?.open;
      const openBenefits = new Set([...host.querySelectorAll('.store-benefits-more[open]')]
        .map(detail => detail.closest('.store-catalog-item').id));
      // On the checkout page a background refresh keeps the code the candidate applied; it only re-renders when needed.
      if (!activity && checkoutRoute()) { if (!checkout || !findPackage(checkout.id)) renderCheckout(); }
      else host.innerHTML = activity ? activityView(response) : packageView(response);
      const breakdown = host.querySelector('.store-wallet-breakdown');
      if (walletOpen && breakdown) breakdown.open = true;
      recovery.hidden = true;
      if (recovering) host.closest('main')?.focus({preventScroll:true});
      for (const id of openBenefits) {
        const detail = document.getElementById(id)?.querySelector('.store-benefits-more');
        if (detail) detail.open = true;
      }
      if (pager) {
        const buttons = [...host.querySelectorAll('[data-pager]')].filter(button => button.dataset.pager === pager && !button.disabled);
        (buttons.find(button => button.dataset.direction === direction) ?? buttons[0])?.focus({preventScroll: true});
      }
      if (!activity) {
        if (initialAnchor && /^#(?:package-offers|your-packages|package-offer-\d+)$/.test(location.hash)) host.querySelector(location.hash)?.scrollIntoView();
        initialAnchor = false;
        scheduleOffers([...response.sections.hero.items, ...response.sections.row.items]);
      }
    } catch (error) {
      recovery.hidden = false;
      recoveryMessage.textContent = error.message;
      if (!current) host.replaceChildren();
    } finally {
      host.setAttribute('aria-busy', 'false');
      retry.disabled = false;
      if (recovering && !recovery.hidden) retry.focus({preventScroll:true});
      pending = false;
      if (reload) { reload = false; load(); }
    }
  }

  function openCheckout(trigger) {
    if (activity || !current || document.querySelector('.k-checkout[open]')) return;
    const item = [...current.sections.hero.items, ...current.sections.row.items].find(pkg => Number(pkg.id) === Number(trigger.dataset.viewPackage));
    if (!item) return;
    const dialog = document.createElement('dialog');
    const icon = ReGenIcons.icon;
    dialog.className = 'token-dialog package-offer-dialog k-checkout';
    dialog.setAttribute('aria-labelledby', 'checkout-title');
    dialog.innerHTML = `<header><div><h2 id="checkout-title">${copy('checkoutTitle')}</h2><p>K-Store</p></div>
      <button type="button" class="token-close" aria-label="${safe(t('common.close'))}">${icon('close')}</button></header>
      <div class="token-dialog-content">
        ${card({...item, card_layout: 'hero'}, current.prices, false, {detail: true, checkoutAvailable: current.checkoutAvailable})}
        ${current.checkoutAvailable && Number(item.display_price_minor) >= 30
          ? `<details class="k-promo"${item.offer?.code ? ' open' : ''}><summary>${copy('haveCode')}</summary>
              <form class="k-promo-form" novalidate><label for="checkout-code">${copy('codeLabel')}</label>
                <div class="k-promo-row"><input id="checkout-code" name="code" maxlength="32" autocomplete="off" autocapitalize="characters" spellcheck="false">
                <button class="btn btn-secondary" type="submit">${copy('applyCode')}</button></div>
                <p class="k-promo-status" role="status"></p></form></details>
            <div class="k-checkout-note">${icon('lock')}<p>${copy('checkoutHelp')}</p></div>` : ''}
        <p class="payment-message" role="status"></p>
      </div>`;
    const pay = dialog.querySelector('[data-start-checkout]');
    const message = dialog.querySelector('.payment-message');
    let opening = false;
    // A6: a code the candidate applied replaces the automatic offer. The server checks it again at checkout.
    let applied = null;
    const amountDue = () => Number(applied ? applied.priceMinor : item.offer ? item.offer.priceMinor : item.display_price_minor);
    const promoForm = dialog.querySelector('.k-promo-form');
    const showPrice = offer => {
      const box = dialog.querySelector('.token-package-price');
      if (!box) return;
      box.querySelectorAll(':scope > s, :scope > strong').forEach(node => node.remove());
      const list = offer && offer.discountMinor > 0 ? `<s>${safe(money(offer.listPriceMinor, item.currency))}</s>` : '';
      box.insertAdjacentHTML('afterbegin', list + `<strong>${safe(money(offer ? offer.priceMinor : item.display_price_minor, item.currency))}</strong>`);
    };
    if (promoForm) promoForm.onsubmit = async event => {
      event.preventDefault();
      const status = promoForm.querySelector('.k-promo-status');
      const input = promoForm.elements.code;
      const button = promoForm.querySelector('button');
      if (applied) {
        applied = null; input.value = ''; input.readOnly = false; button.textContent = t('store.applyCode');
        showPrice(item.offer); status.textContent = t('store.codeRemoved'); input.focus();
        return;
      }
      const code = input.value.trim();
      if (code.length < 3) { status.textContent = t('store.codeEmpty'); input.focus(); return; }
      button.disabled = true; status.textContent = t('store.codeChecking');
      try {
        const result = await Api.quotePromotion({packageId: Number(item.id), code});
        if (!result.success) { status.textContent = result.message || t('store.codeInvalid'); return; }
        if (Number(result.version) !== Number(item.version)) { status.textContent = t('store.checkoutError'); load(); return; }
        applied = result.offer;
        input.value = applied.code; input.readOnly = true; button.textContent = t('store.removeCode');
        showPrice(applied);
        const extras = [applied.bonusTokens ? t('store.codeCoin').replace('{count}', number(applied.bonusTokens)) : '',
          applied.extraDays && item.validity_days ? t('store.codeDays').replace('{count}', number(applied.extraDays)) : ''].filter(Boolean).join(' · ');
        status.textContent = t('store.codeApplied').replace('{code}', applied.code).replace('{amount}', money(applied.discountMinor, item.currency)) + (extras ? ' ' + extras : '');
      } catch {
        status.textContent = t('store.codeInvalid');
      } finally {
        button.disabled = false;
      }
    };
    const close = dialog.querySelector('.token-close');
    dialog.addEventListener('cancel', event => { if (opening) event.preventDefault(); });
    if (pay) pay.onclick = async () => {
      opening = true;
      close.disabled = true;
      pay.disabled = true;
      pay.textContent = t('store.checkoutOpening');
      message.textContent = '';
      try {
        const session = await sessionReady;
        if (!session.success) throw new Error(t('store.checkoutExpired'));
        const result = await Api.startCheckout({
          packageId: Number(item.id), version: Number(item.version), amountMinor: amountDue(),
          ...(applied ? {promotionCode: applied.code} : {}), requestKey: crypto.randomUUID(),
        });
        if (result.success) {
          location.assign(result.order.checkoutUrl || '/store/payments?order=' + encodeURIComponent(result.order.reference));
          return;
        }
        if (result.status === 422 && applied) {
          message.textContent = result.message || t('store.codeInvalid');
          pay.textContent = t('store.checkout');
          pay.disabled = false;
          return;
        }
        if (result.status === 409) {
          message.textContent = result.message || t('store.checkoutError');
          pay.textContent = t('store.checkout');
          load();
          return;
        }
        throw new Error(t('store.checkoutError'));
      } catch (error) {
        message.textContent = error.message;
        pay.textContent = t('store.checkout');
        pay.disabled = false;
      } finally {
        opening = false;
        close.disabled = false;
      }
    };
    close.onclick = () => dialog.close();
    dialog.addEventListener('close', () => {
      dialog.remove();
      const replacement = [...host.querySelectorAll('[data-view-package]')].find(button => button.dataset.viewPackage === trigger.dataset.viewPackage);
      replacement?.focus({preventScroll: true});
    }, {once: true});
    document.body.append(dialog);
    dialog.showModal();
  }

  /* Checkout page (/store/checkout?package=ID): three steps (package, promotion code, payment) beside a live order
     summary. The promotion field is always visible. The server still checks the code and the amount at payment.
     Free claims and unavailable checkouts keep the review dialog (openCheckout). */
  let checkout = null;
  const icon = name => ReGenIcons.icon(name);
  const checkoutRoute = () => location.pathname === '/store/checkout';
  const checkoutId = () => Number(new URLSearchParams(location.search).get('package'));
  const findPackage = id => current ? [...current.sections.hero.items, ...current.sections.row.items].find(pkg => Number(pkg.id) === Number(id)) : null;
  const checkoutEligible = item => Boolean(item && current?.checkoutAvailable && !item.claim?.enabled && Number(item.display_price_minor) >= 30);

  function leaveCheckout() {
    document.body.classList.remove('is-checkout');
    const id = checkout?.id;
    checkout = null;
    if (!current) return load();
    host.innerHTML = packageView(current);
    const card = id && document.getElementById('package-offer-' + id);
    card?.scrollIntoView({block: 'center'});
    card?.querySelector('[data-view-package]')?.focus({preventScroll: true});
  }

  function renderCheckout() {
    document.body.classList.add('is-checkout');
    const item = findPackage(checkoutId());
    const back = `<a class="k-checkout-back" href="/store" data-store-back>${icon('arrowLeft')}<span>${copy('backToStore')}</span></a>`;
    if (!checkoutEligible(item)) {
      checkout = null;
      host.innerHTML = `<section class="k-checkout-page">${back}<div class="k-checkout-empty"><p>${copy('notAvailable')}</p></div></section>`;
      return;
    }
    checkout = {id: Number(item.id), applied: null, opening: false};
    const offer = item.offer || null;
    const preset = offer?.code || '';
    host.innerHTML = `<section class="k-checkout-page" aria-labelledby="k-checkout-title">
      ${back}
      <header class="k-checkout-hero">
        <div class="k-checkout-hero-copy">
          <h1 class="k-checkout-title" id="k-checkout-title" tabindex="-1">${copy('checkoutPage')}</h1>
          <p>${copy('checkoutLead')}</p>
        </div>
        <ol class="k-checkout-steps" aria-label="${copy('checkoutSteps')}">
          <li class="is-done"><span class="k-step-dot">${icon('check')}</span><span>${copy('stepPackage')}</span></li>
          <li class="is-current" data-step="review"><span class="k-step-dot">2</span><span>${copy('stepReview')}</span></li>
          <li data-step="pay"><span class="k-step-dot">3</span><span>${copy('stepPay')}</span></li>
        </ol>
      </header>
      <div class="k-checkout-layout">
        <div class="k-checkout-main">
          <section class="k-checkout-step" aria-labelledby="k-step-package">
            <header><h2 id="k-step-package">${copy('yourPackage')}</h2></header>
            <div class="k-checkout-package">${card({...item, card_layout: 'hero'}, current.prices, false, {detail: true, checkoutAvailable: true})}</div>
          </section>
          <section class="k-checkout-step k-checkout-code" aria-labelledby="k-code-switch-label">
            ${offer && !offer.code ? `<p class="k-checkout-auto">${icon('sparkles')}<span>${copy('autoOffer', {name: safe(offer.name)})}</span></p>` : ''}
            <label class="k-code-switch" for="k-code-toggle">
              <span id="k-code-switch-label">${copy('havePromoCode')}</span>
              <input type="checkbox" role="switch" id="k-code-toggle" aria-controls="k-code-panel"${preset ? ' checked' : ''}>
              <span class="k-switch-track" aria-hidden="true"></span>
            </label>
            <form class="k-promo-form" id="k-code-panel" novalidate${preset ? '' : ' hidden'}>
              <label for="checkout-code">${copy('codeLabel')}</label>
              <div class="k-promo-row"><input id="checkout-code" name="code" maxlength="32" autocomplete="off" autocapitalize="characters" spellcheck="false" value="${safe(preset)}" placeholder="${copy('codePlaceholder')}" aria-describedby="checkout-code-status">
                <button class="btn btn-secondary" type="submit">${copy('applyCode')}</button></div>
              <p class="k-promo-status" id="checkout-code-status" role="status"></p>
            </form>
          </section>
          <section class="k-checkout-step" aria-labelledby="k-step-pay">
            <header><h2 id="k-step-pay">${copy('payTitle')}</h2></header>
            <ul class="k-checkout-trust">
              <li>${icon('lock')}<span>${copy('trustSecure')}</span></li>
              <li>${icon('check')}<span>${copy('trustInstant')}</span></li>
              <li>${icon('download')}<span>${copy('trustReceipt')}</span></li>
            </ul>
          </section>
        </div>
        <aside class="k-checkout-summary" aria-labelledby="k-summary-title">
          <h2 id="k-summary-title">${copy('summary')}</h2>
          <div class="k-summary-item">${coin('small', item.coin_color)}<div><strong>${safe(item.name)}</strong><span>${safe(t('commerce.oneTime') || 'One-time package')}</span></div></div>
          <dl class="k-summary-lines">
            <div><dt>${copy('listPrice')}</dt><dd data-sum-list></dd></div>
            <div data-sum-discount-row hidden><dt>${copy('discount')} <span data-sum-discount-name></span></dt><dd data-sum-discount></dd></div>
            <div class="is-total"><dt>${copy('totalDue')}</dt><dd data-sum-total></dd></div>
          </dl>
          <button class="btn btn-primary k-checkout-pay" type="button" data-checkout-pay>${icon('lock')}<span>${copy('checkout')}</span></button>
          <p class="payment-message" role="status"></p>
          <p class="k-checkout-secure">${copy('checkoutHelp')}</p>
        </aside>
      </div>
      <div class="k-checkout-paybar" aria-hidden="true">
        <div><span>${copy('totalDue')}</span><strong data-bar-total></strong></div>
        <button class="btn btn-primary" type="button" tabindex="-1" data-paybar>${icon('lock')}<span>${copy('checkout')}</span></button>
      </div>
    </section>`;
    host.querySelector('.k-checkout-package [data-start-checkout]')?.remove();
    host.querySelector('.k-checkout-package .token-checkout-state')?.remove();
    bindCheckout(item);
  }

  function bindCheckout(item) {
    const page = host.querySelector('.k-checkout-page');
    const form = page.querySelector('.k-promo-form');
    const input = form.elements.code;
    const apply = form.querySelector('button');
    const status = form.querySelector('.k-promo-status');
    const pay = page.querySelector('[data-checkout-pay]');
    const message = page.querySelector('.payment-message');
    const offerNow = () => checkout.applied || item.offer || null;
    const amountDue = () => Number(checkout.applied ? checkout.applied.priceMinor : item.offer ? item.offer.priceMinor : item.display_price_minor);
    // The summary always shows the list price, any discount (automatic offer or code) and what will be charged.
    const summarise = () => {
      const offer = offerNow();
      const list = offer ? Number(offer.listPriceMinor ?? item.display_price_minor) : Number(item.display_price_minor);
      const discount = offer ? Number(offer.discountMinor || 0) : 0;
      page.querySelector('[data-sum-list]').textContent = money(list, item.currency);
      page.querySelector('[data-sum-discount-row]').hidden = discount <= 0;
      page.querySelector('[data-sum-discount]').textContent = '−' + money(discount, item.currency);
      page.querySelector('[data-sum-discount-name]').textContent = offer?.code ? '(' + offer.code + ')' : offer?.name ? '(' + offer.name + ')' : '';
      page.querySelector('[data-sum-total]').textContent = money(amountDue(), item.currency);
      page.querySelector('[data-bar-total]').textContent = money(amountDue(), item.currency);
    };
    summarise();
    // The code field is optional: the switch reveals it, and switching it off drops any applied code so the
    // summary never shows a discount the person can no longer see.
    const toggle = page.querySelector('#k-code-toggle');
    toggle.onchange = () => {
      form.hidden = !toggle.checked;
      if (toggle.checked) { input.focus(); return; }
      if (checkout.applied) { checkout.applied = null; input.readOnly = false; apply.textContent = t('store.applyCode'); summarise(); }
      input.value = ''; status.textContent = ''; status.className = 'k-promo-status';
    };
    // The phone and tablet pay bar mirrors the summary button (one action, two places to reach it).
    const bar = page.querySelector('[data-paybar]');
    bar.onclick = () => pay.click();
    form.onsubmit = async event => {
      event.preventDefault();
      if (checkout.applied) {
        checkout.applied = null; input.value = ''; input.readOnly = false; apply.textContent = t('store.applyCode');
        status.textContent = t('store.codeRemoved'); status.className = 'k-promo-status'; summarise(); input.focus();
        return;
      }
      const code = input.value.trim();
      if (code.length < 3) { status.textContent = t('store.codeEmpty'); status.className = 'k-promo-status is-error'; input.focus(); return; }
      apply.disabled = true; status.textContent = t('store.codeChecking'); status.className = 'k-promo-status';
      try {
        const result = await Api.quotePromotion({packageId: Number(item.id), code});
        if (!result.success) { status.textContent = result.message || t('store.codeInvalid'); status.className = 'k-promo-status is-error'; return; }
        if (Number(result.version) !== Number(item.version)) { status.textContent = t('store.checkoutError'); status.className = 'k-promo-status is-error'; load(); return; }
        checkout.applied = result.offer;
        input.value = result.offer.code; input.readOnly = true; apply.textContent = t('store.removeCode');
        const extras = [result.offer.bonusTokens ? t('store.codeCoin').replace('{count}', number(result.offer.bonusTokens)) : '',
          result.offer.extraDays && item.validity_days ? t('store.codeDays').replace('{count}', number(result.offer.extraDays)) : ''].filter(Boolean).join(' · ');
        status.textContent = t('store.codeApplied').replace('{code}', result.offer.code).replace('{amount}', money(result.offer.discountMinor, item.currency)) + (extras ? ' ' + extras : '');
        status.className = 'k-promo-status is-success';
        summarise();
      } catch {
        status.textContent = t('store.codeInvalid'); status.className = 'k-promo-status is-error';
      } finally {
        apply.disabled = false;
      }
    };
    pay.onclick = async () => {
      if (checkout.opening) return;
      checkout.opening = true;
      pay.disabled = true;
      bar.disabled = true;
      pay.querySelector('span').textContent = t('store.checkoutOpening');
      bar.querySelector('span').textContent = t('store.checkoutOpening');
      const review = page.querySelector('[data-step="review"]');
      const payStep = page.querySelector('[data-step="pay"]');
      review.classList.replace('is-current', 'is-done'); review.querySelector('.k-step-dot').innerHTML = icon('check'); payStep.classList.add('is-current');
      message.textContent = '';
      const reset = text => { review.classList.replace('is-done', 'is-current'); review.querySelector('.k-step-dot').textContent = '2'; payStep.classList.remove('is-current'); message.textContent = text; pay.querySelector('span').textContent = t('store.checkout'); bar.querySelector('span').textContent = t('store.checkout'); pay.disabled = false; bar.disabled = false; checkout.opening = false; if (text && matchMedia('(max-width: 980px)').matches) message.scrollIntoView({block: 'center'}); };
      try {
        const session = await sessionReady;
        if (!session.success) throw new Error(t('store.checkoutExpired'));
        const result = await Api.startCheckout({
          packageId: Number(item.id), version: Number(item.version), amountMinor: amountDue(),
          ...(checkout.applied ? {promotionCode: checkout.applied.code} : {}), requestKey: crypto.randomUUID(),
        });
        if (result.success) { location.assign(result.order.checkoutUrl || '/store/payments?order=' + encodeURIComponent(result.order.reference)); return; }
        if (result.status === 422 && checkout.applied) return reset(result.message || t('store.codeInvalid'));
        if (result.status === 409) { reset(result.message || t('store.checkoutError')); load(); return; }
        throw new Error(t('store.checkoutError'));
      } catch (error) {
        reset(error.message);
      }
    };
    page.querySelector('#k-checkout-title').focus({preventScroll: true});
    window.scrollTo({top: 0});
  }

  window.addEventListener('popstate', () => {
    if (activity) return;
    if (checkoutRoute()) renderCheckout(); else if (document.body.classList.contains('is-checkout')) leaveCheckout();
  });

  host.addEventListener('click', async event => {
    const back = event.target.closest('[data-store-back]');
    if (back && !event.metaKey && !event.ctrlKey && !event.shiftKey) { event.preventDefault(); history.pushState(null, '', '/store'); leaveCheckout(); return; }
    const pager = event.target.closest('[data-pager]');
    if (pager) {
      if (pending) return;
      pages[pager.dataset.pager] += Number(pager.dataset.direction);
      return load();
    }
    const offer = event.target.closest('[data-view-package]');
    if (offer) {
      const chosen = findPackage(offer.dataset.viewPackage);
      if (!checkoutEligible(chosen)) return openCheckout(offer);
      history.pushState(null, '', '/store/checkout?package=' + Number(chosen.id));
      return renderCheckout();
    }
    const claim = event.target.closest('[data-claim-package]');
    const refund = event.target.closest('[data-refund]');
    const button = claim || refund;
    if (!button) return;
    button.disabled = true;
    if (claim) button.textContent = t('store.claiming');
    try {
      await sessionReady;
      const result = claim
        ? await Api.claimPackage(Number(claim.dataset.claimPackage), Number(claim.dataset.packageVersion))
        : await Api.refundFeatureCredit(Number(refund.dataset.refund));
      if (!result.success) throw new Error(result.message || t('store.loadError'));
      announce(t(claim ? (result.duplicate ? 'store.alreadyClaimed' : 'store.claimed') : 'store.returned'), true);
      window.dispatchEvent(new CustomEvent('regen:wallet-changed'));
    } catch (error) {
      announce(error.message);
      if (claim) window.dispatchEvent(new CustomEvent('regen:claim-failed', {detail: {message: error.message}}));
    } finally {
      await load();
      if (button.isConnected) button.disabled = false;
    }
  });

  const update = event => {
    if (event.detail?.topic && !['wallet', 'store', 'ai', 'pricing'].includes(event.detail.topic)) return;
    clearTimeout(timer);
    timer = setTimeout(load, 180);
  };
  retry.addEventListener('click', load);
  for (const name of ['regen:live-change', 'regen:reconcile', 'regen:wallet-changed', 'regen:promotion-ended']) {
    window.addEventListener(name, update);
  }
  window.addEventListener('pagehide', () => { clearTimeout(timer); clearTimeout(boundaryTimer); });
  document.addEventListener('visibilitychange', () => { if (!document.hidden) load(); });
  load();
});
