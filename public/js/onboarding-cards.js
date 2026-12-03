/* K-Store: the bar that guides someone through the free package claim. Overview: the reminder or suggested next step. */
document.addEventListener('DOMContentLoaded', async () => {
  const main = document.getElementById('main-content');
  const store = document.body.classList.contains('store-page') && !document.body.dataset.tokenView;
  const overview = document.body.classList.contains('dashboard-page');
  if (!main || !(store || overview)) return;
  const t = (key, values = {}) => Object.entries(values).reduce(
    (text, [name, value]) => text.replaceAll('{' + name + '}', String(value)), ReGenText.get(key, key));
  const element = (tag, className, text) => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text) node.textContent = text;
    return node;
  };
  const link = (href, className, text) => Object.assign(element('a', className, text), {href});
  const button = (className, text) => Object.assign(element('button', className, text), {type: 'button'});
  await Api.getMe();
  let view = await Api.getOnboarding();
  if (!view.success) return;

  if (overview) {
    const card = element('section', 'k-onboard-card');
    const title = element('h2');
    const row = element('div', 'k-onboard-actions');
    if (view.stage === 'done' && view.offer) {
      title.textContent = t('welcome.reminderTitle');
      card.append(title, element('p', '', view.offer.name));
      row.append(link(view.offer.url, 'btn btn-primary', t('welcome.claimView')));
    } else if (view.suggestion) {
      const target = view.suggestion.url;
      title.textContent = t('welcome.nextTitle', {goal: view.suggestion.label});
      card.append(title);
      const open = link(target, 'btn btn-primary', t('welcome.nextOpen'));
      open.dataset.priceBase = open.textContent; // Otherwise the studio price labels rename links to the builder.
      const dismiss = button('btn btn-secondary', t('welcome.dismiss'));
      open.addEventListener('click', async event => {
        if (event.button || event.metaKey || event.ctrlKey || event.shiftKey) return;
        event.preventDefault();
        await Api.dismissOnboardingSuggestion();
        location.assign(target);
      });
      dismiss.addEventListener('click', async () => {
        dismiss.disabled = true;
        const result = await Api.dismissOnboardingSuggestion();
        if (result.success) { card.remove(); main.focus({preventScroll: true}); } else dismiss.disabled = false;
      });
      row.append(open, dismiss);
    } else return;
    card.append(row);
    main.querySelector('.dash-page-header').after(card);
    return;
  }

  if (view.stage !== 'claim') return;
  const bar = element('section', 'k-onboard-bar');
  bar.setAttribute('aria-label', t('welcome.claimTitle'));
  const text = element('p');
  text.setAttribute('role', 'status');
  const row = element('div', 'k-onboard-actions');
  bar.append(text, row);

  function paint(failure = '') {
    row.replaceChildren();
    bar.classList.toggle('is-done', view.stage === 'done');
    bar.classList.toggle('is-error', Boolean(failure) && view.stage === 'claim');
    // Guidance sits in the page so it never covers the claim button; only a result floats into view.
    if (view.stage === 'claim' && !failure) { if (main.firstElementChild !== bar) main.prepend(bar); }
    else if (main.lastElementChild !== bar) main.append(bar);
    if (view.stage === 'done' || view.stage === 'off') {
      text.textContent = t(view.outcome === 'claimed' ? 'welcome.claimDone' : 'welcome.offerEnded');
      row.append(link('/dashboard', 'btn btn-primary', t('welcome.continueOverview')));
      return;
    }
    text.textContent = failure ? failure + ' ' + t('welcome.claimRetry') : t('welcome.claimBody');
    if (!view.claimRequired) {
      const later = button('btn btn-secondary', t('welcome.claimLater'));
      later.addEventListener('click', async () => {
        later.disabled = true;
        const result = await Api.declineOnboarding();
        if (result.success) location.assign(result.redirect || '/dashboard'); else paint(result.message);
      });
      row.append(later);
    }
  }
  async function refresh(failure = '') {
    const next = await Api.getOnboarding();
    if (next.success) view = next;
    paint(failure);
  }
  paint();
  // Adding the guidance moves the page, so bring the offered package back into place.
  if (view.stage === 'claim') document.querySelector('.is-onboarding-target')?.scrollIntoView();
  window.addEventListener('regen:wallet-changed', () => refresh());
  window.addEventListener('regen:claim-failed', event => refresh(event.detail?.message || ''));
  document.addEventListener('visibilitychange', () => { if (!document.hidden && view.stage === 'claim') refresh(); });
});
