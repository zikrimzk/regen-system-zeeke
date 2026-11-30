document.addEventListener('DOMContentLoaded', () => {
  const host = document.getElementById('landing-pricing');
  const preview = host?.closest('[data-pricing-preview]');
  if (!preview) return;
  let previewVisible = false;
  const status = document.getElementById('pricing-state');
  const title = document.getElementById('packages-title');
  const introduction = document.getElementById('packages-intro');
  const availability = document.getElementById('packages-notice');
  const defaultTitle = title.textContent;
  const defaultIntro = introduction.textContent;
  const {safe} = ReGenCommerce;
  const retry = document.querySelector('[data-pricing-retry]');
  const copy = (key, value) => ReGenText.get('commercial.' + key).replace('{value}', String(value ?? ''));
  let scheduledRefresh;
  let carouselObserver;
  let previewObserver;
  let cardStyles;

  function loadCardStyles() {
    if (cardStyles) return cardStyles;
    const links = [...document.getElementById('landing-package-styles').content.cloneNode(true).children];
    cardStyles = Promise.all(links.map(link => new Promise((resolve, reject) => {
      link.addEventListener('load', resolve, {once:true});
      link.addEventListener('error', reject, {once:true});
      document.head.append(link);
    }))).catch(error => {
      links.forEach(link => link.remove());
      cardStyles = null;
      throw error;
    });
    return cardStyles;
  }

  function storeCard(item, prices) {
    return `<div data-plan-id="${Number(item.id)}">${ReGenCommerce.card(item, prices, true, {catalog: true})}</div>`;
  }

  const t = key => ReGenText.get('public.' + key);
  const pages = {hero: 1, row: 1};
  const pageSize = {hero: 3, row: 4};
  const visible = {...pageSize};
  let pending = false;
  let data = null;
  let signature = '';

  function showAvailability(show, available) {
    host.hidden = !show;
    if (!show) {
      host.setAttribute('aria-busy', 'false');
      introduction.hidden = true;
      availability.hidden = true;
    }
    if (status) {
      status.hidden = show;
      status.textContent = show ? '' : t(available ? 'noPricing' : 'pricingError');
    }
    if (retry) retry.hidden = show || available;
  }

  function footer(type, total) {
    if (visible[type] >= total) return '';
    return '<div class="landing-package-footer"><button class="btn btn-secondary" type="button" data-package-more="' + type
      + '">' + safe(t(type === 'hero' ? 'morePackages' : 'moreOffers')) + '</button></div>';
  }

  function cardOffset(rail, index) {
    const cards = rail.children;
    return cards[index].getBoundingClientRect().left - cards[0].getBoundingClientRect().left;
  }

  function currentCard(rail) {
    const last = rail.children.length - 1;
    if (last < 1) return 0;
    if (rail.scrollWidth > rail.clientWidth && rail.scrollLeft >= rail.scrollWidth - rail.clientWidth - 2) return last;
    let best = 0;
    for (let index = 1; index <= last; index++) {
      if (Math.abs(cardOffset(rail, index) - rail.scrollLeft) < Math.abs(cardOffset(rail, best) - rail.scrollLeft)) best = index;
    }
    return best;
  }

  function scrollToCard(rail, index, immediate = false) {
    const last = rail.children.length - 1;
    if (last < 0) return;
    const left = cardOffset(rail, Math.max(0, Math.min(last, index)));
    const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches || document.documentElement.hasAttribute('data-reduce-effects');
    rail.scrollTo({left, behavior: immediate || reduced ? 'instant' : 'smooth'});
  }

  function setupCarousel() {
    const rail = host.querySelector('.landing-package-rail');
    const prev = host.querySelector('[data-pricing-prev]');
    const next = host.querySelector('[data-pricing-next]');
    const announcement = host.querySelector('[data-price-position]');
    const dots = host.querySelectorAll('.pricing-dot');
    if (!rail || !dots.length) return;

    function update() {
      const cards = rail.children;
      if (!cards.length) return;
      const active = currentCard(rail);
      announcement.hidden = rail.scrollWidth <= rail.clientWidth;
      const position = copy('slideCount', (active+1)+' / '+cards.length);
      if (announcement.textContent !== position) announcement.textContent = position;
      dots.forEach((dot, idx) => {
        const isCurrent = idx === active;
        dot.classList.toggle('is-active', isCurrent);
        dot.setAttribute('aria-current', String(isCurrent));
      });
      prev?.setAttribute('aria-disabled',String(rail.scrollLeft <= 6));
      next?.setAttribute('aria-disabled',String(rail.scrollLeft + rail.clientWidth >= rail.scrollWidth - 6));
    }

    rail.addEventListener('keydown', event => {
      if (event.target !== rail || rail.scrollWidth <= rail.clientWidth) return;
      const active = currentCard(rail);
      const destination = {ArrowLeft:active-1,ArrowRight:active+1,Home:0,End:rail.children.length-1}[event.key];
      if (destination === undefined) return;
      event.preventDefault();
      scrollToCard(rail,destination,true);
    });
    rail.addEventListener('scroll', () => {
      window.requestAnimationFrame(update);
    }, {passive: true});

    carouselObserver = new ResizeObserver(update);
    carouselObserver.observe(rail);
    update();
  }

  function render(next, force = false) {
    data = next;
    const policy = next.policy;
    const show = Boolean(next.success && policy.enabled && policy.showOnLanding && next.total > 0);
    title.textContent = show && policy.title ? policy.title : defaultTitle;
    introduction.textContent = show ? policy.description?.trim() || defaultIntro : '';
    introduction.hidden = !introduction.textContent;
    availability.textContent = show ? policy.notice || '' : '';
    availability.hidden = !availability.textContent;
    showAvailability(show, next.success);
    if (!show) {
      host.replaceChildren();
      signature = '';
      return;
    }
    const changed = JSON.stringify([next, visible]);
    if (!force && signature === changed) return;
    signature = changed;
    const activeMore = document.activeElement?.dataset.packageMore;
    const hero = next.sections.hero;
    const row = next.sections.row;
    const selectedRail = host.querySelector('.landing-package-rail');
    const activeId = selectedRail?.children[currentCard(selectedRail)]?.dataset.planId;
    const heroItems = hero.items.slice(0, visible.hero);
    const count = heroItems.length;
    const prevText = safe(t('previousPackage') || 'Pakej sebelumnya');
    const nextText = safe(t('nextPackage') || 'Pakej seterusnya');
    const paginationText = safe(t('pricingPagination') || 'Penomboran pakej');
    const slideText = t('viewPackageSlide') || 'Lihat slaid pakej {index}';

    let carouselControls = '';
    if (count > 1) {
      const dots = heroItems.map((_, i) => '<button type="button" class="pricing-dot" aria-current="' + (i === 0 ? 'true' : 'false') + '" aria-label="' + safe(slideText.replace('{index}', i + 1)) + '" data-slide-index="' + i + '">' + (i + 1) + '</button>').join('');
      const dotsHtml = '<div class="pricing-carousel-dots" role="group" aria-label="' + paginationText + '">' + dots + '</div>';
      carouselControls = '<div class="pricing-carousel-controls"><button type="button" class="pricing-carousel-btn pricing-carousel-prev" data-pricing-prev aria-label="' + prevText + '" aria-disabled="true"><span aria-hidden="true">&larr;</span></button>' + dotsHtml + '<button type="button" class="pricing-carousel-btn pricing-carousel-next" data-pricing-next aria-label="' + nextText + '"><span aria-hidden="true">&rarr;</span></button></div>';
    }

    const packages = count ? '<div class="pricing-carousel-wrapper">' + carouselControls
      + '<div class="landing-package-rail" role="region" aria-label="'
      + safe(t('pricingCarousel')) + '" tabindex="0" data-plan-count="'+count+'" style="--plan-columns:'+Math.min(3,count)+'">'
      + heroItems.map(item => storeCard(item,next.prices)).join('') + '</div>'
      + (count>1 ? '<p class="sr-only" data-price-position role="status" aria-live="polite"></p>' : '')
      + '</div>' + footer('hero',hero.total) : '';
    const rowItems = row.items.slice(0, visible.row);
    const offers = rowItems.length ? '<section class="landing-quick-offers">'
      + (count ? '<h3>' + safe(copy('planOther')) + '</h3>' : '')
      + '<div class="token-offer-list">' + rowItems.map(item => storeCard(item, next.prices)).join('') + '</div>'
      + footer('row', row.total) + '</section>' : '';
    carouselObserver?.disconnect();
    host.innerHTML = packages + offers + '<p class="plan-terms">' + safe(copy('planTerms')) + '</p>';
    if (activeId) {
      const replacement = host.querySelector('.landing-package-rail');
      const position = [...(replacement?.children || [])].findIndex(plan=>plan.dataset.planId===activeId);
      if (position>0) scrollToCard(replacement,position,true);
    }
    clearTimeout(scheduledRefresh);
    const ends = [...host.querySelectorAll('[data-promotion-end]')]
      .map(el => Date.parse(el.dataset.promotionEnd.replace(' ','T')+'Z'))
      .filter(timestamp=>timestamp > Date.now());
    if (ends.length) scheduledRefresh = setTimeout(refresh, Math.min(Math.min(...ends)-Date.now()+500,2147483647));
    setupCarousel();
    if (activeMore) host.querySelector('[data-package-more="' + activeMore + '"]')?.focus({preventScroll: true});
  }

  async function refresh() {
    if (!navigator.onLine) {
      showAvailability(false, false);
      signature = '';
      return false;
    }
    if (pending) return false;
    pending = true;
    host.setAttribute('aria-busy', 'true');
    try {
      const results = await Promise.all(Array.from({length: Math.max(pages.hero, pages.row)}, async (_, index) => {
        const response = await fetch('/site/pricing.json?heroPage=' + Math.min(index + 1, pages.hero) + '&rowPage='
          + Math.min(index + 1, pages.row), {cache: 'no-store'});
        if (!response.ok) throw new Error();
        const result = await response.json();
        if (!result.success) throw new Error();
        return result;
      }));
      const sections = {};
      for (const type of ['hero', 'row']) {
        sections[type] = {...results[0].sections[type], items: [...new Map(
          results.flatMap(result => result.sections[type].items).map(item => [item.id, item])
        ).values()]};
      }
      if (results[0].total > 0 && results[0].policy.enabled && results[0].policy.showOnLanding) await loadCardStyles();
      render({...results[0], sections});
      return true;
    } catch {
      showAvailability(false, false);
      signature = '';
      return false;
    } finally {
      pending = false;
      host.setAttribute('aria-busy', 'false');
    }
  }

  previewObserver = new IntersectionObserver(([entry]) => {
    previewVisible = entry.isIntersecting;
    if (previewVisible && !data) refresh();
  }, {rootMargin:'380px 0px'});
  previewObserver.observe(preview);

  host.addEventListener('click', async event => {
    const rail = host.querySelector('.landing-package-rail');
    if (rail) {
      const currentIndex = currentCard(rail);

      const prevBtn = event.target.closest('[data-pricing-prev]');
      if (prevBtn) {
        if (prevBtn.getAttribute('aria-disabled') !== 'true') scrollToCard(rail,currentIndex-1);
        return;
      }

      const nextBtn = event.target.closest('[data-pricing-next]');
      if (nextBtn) {
        if (nextBtn.getAttribute('aria-disabled') !== 'true') scrollToCard(rail,currentIndex+1);
        return;
      }

      const dot = event.target.closest('[data-slide-index]');
      if (dot) {
        const targetIdx = Number(dot.dataset.slideIndex);
        if (Number.isInteger(targetIdx)) scrollToCard(rail, targetIdx);
        return;
      }
    }

    const more = event.target.closest('[data-package-more]');
    const type = more?.dataset.packageMore;
    if (!more || pending || !['hero', 'row'].includes(type)) return;
    const previousCount = visible[type];
    if (previousCount >= data.sections[type].items.length) {
      pages[type]++;
      more.disabled = true;
      const updated = await refresh();
      more.disabled = false;
      if (!updated) {
        pages[type]--;
        return;
      }
    }
    visible[type] = Math.min(previousCount + pageSize[type], data.sections[type].total);
    render(data, true);
    const list = type === 'hero' ? '.landing-package-rail' : '.token-offer-list';
    host.querySelector(list)?.children[previousCount]?.querySelector('a, button:not([disabled])')?.focus();
  });

  retry?.addEventListener('click', async () => {
    retry.disabled = true;
    if (await refresh()) host.querySelector('a,summary')?.focus();
    retry.disabled = false;
  });
  const refreshVisible = () => {if (!document.hidden && previewVisible) refresh();};
  document.addEventListener('visibilitychange', refreshVisible);
  window.addEventListener('online', refreshVisible);
  window.addEventListener('offline', () => { showAvailability(false, false); signature = ''; });
  window.addEventListener('regen:promotion-ended', refresh);
  const timer = setInterval(refreshVisible,30000);
  window.addEventListener('pagehide', () => {clearInterval(timer);clearTimeout(scheduledRefresh);carouselObserver?.disconnect();previewObserver?.disconnect();});
});
