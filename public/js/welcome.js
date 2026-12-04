/* Welcome steps: terms, the administrator's questions, then the free package while one can be claimed. */
document.addEventListener('DOMContentLoaded', () => {
  const content = document.getElementById('welcome-content');
  if (!content) return;
  const t = (key, values = {}) => Object.entries(values).reduce(
    (text, [name, value]) => text.replaceAll('{' + name + '}', String(value)), ReGenText.get(key, key));
  const safe = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
  const progress = document.getElementById('welcome-progress');
  const drafts = {};
  let state = null;
  let steps = [];
  let index = 0;
  let busy = false;
  let screen = '';
  let acceptedHere = 0; // The terms step stays counted after it is done, so the total never jumps.

  /* The stage shows where someone is in the setup, built only from what this account will actually be asked. */
  function guide(current, message) {
    document.getElementById('welcome-mochi').textContent = t(message);
    const phases = [
      ...(!state.termsAccepted || acceptedHere ? ['terms'] : []),
      ...(state.questions.length ? ['questions'] : []),
      ...(state.offer ? ['claim'] : []),
      'start',
    ];
    const at = phases.indexOf(current);
    const list = document.getElementById('welcome-journey');
    list.innerHTML = phases.map((phase, position) => `<li class="${position < at ? 'is-done' : position === at ? 'is-current' : ''}"${position === at ? ' aria-current="step"' : ''}>
      <span class="k-welcome-marker" aria-hidden="true">${position < at ? '' : position + 1}</span><span>${safe(t('welcome.phase_' + phase))}${position < at ? `<span class="k-welcome-sr"> (${safe(t('welcome.phaseDone'))})</span>` : ''}</span></li>`).join('');
    list.hidden = false;
  }

  /* Restarts the entrance transition each time the card changes. */
  function enter() {
    content.classList.remove('is-entering');
    void content.offsetWidth;
    content.classList.add('is-entering');
  }

  function failed(message, retry = load) {
    screen = 'error';
    progress.hidden = true;
    content.setAttribute('aria-busy', 'false');
    content.innerHTML = `<p class="k-welcome-error" role="alert">${safe(message || t('welcome.loadError'))}</p>
      <div class="k-welcome-actions"><button type="button" class="k-welcome-primary">${safe(t('common.retry'))}</button></div>`;
    content.querySelector('button').onclick = retry;
  }

  async function load() {
    content.setAttribute('aria-busy', 'true');
    const me = await Api.getMe();
    if (me.status === 401) return location.assign('/login');
    const view = await Api.getOnboarding();
    if (view.status === 401) return location.assign('/login');
    if (!view.success) return failed(view.message);
    start(view);
  }

  function start(view) {
    state = view;
    if (view.stage === 'done') return location.assign(view.redirect || '/dashboard');
    if (view.stage === 'off') return location.assign('/dashboard');
    if (view.stage === 'claim') { buildSteps(); return renderClaim(); }
    buildSteps();
    const open = steps.findIndex(step => step.type === 'terms' || !state.answers[step.question.id]);
    index = Math.max(0, open);
    renderStep();
  }

  function buildSteps() {
    steps = [...(state.termsAccepted ? [] : [{type: 'terms'}]), ...state.questions.map(question => ({type: 'question', question}))];
  }

  function showProgress() {
    const total = steps.length + acceptedHere;
    const current = index + 1 + acceptedHere;
    progress.hidden = total < 2;
    document.getElementById('welcome-step').textContent = t('welcome.step', {step: current, total});
    const bar = document.getElementById('welcome-bar');
    bar.max = total;
    bar.value = current;
  }

  const actions = (label, back) => `<p class="k-welcome-error" id="welcome-error" role="alert" hidden></p>
    <div class="k-welcome-actions">${back ? `<button type="button" class="k-welcome-secondary" data-back>${safe(t('welcome.back'))}</button>` : ''}
      <button type="submit" class="k-welcome-primary">${safe(label)}</button></div>`;

  function error(message) {
    const box = content.querySelector('#welcome-error');
    box.textContent = message || '';
    box.hidden = !message;
    if (message) box.scrollIntoView({block: 'nearest'});
  }

  function focusHeading() {
    content.setAttribute('aria-busy', 'false');
    enter();
    window.scrollTo({top: 0});
    content.querySelector('h1')?.focus({preventScroll: true});
  }

  function renderStep() {
    screen = 'step';
    showProgress();
    const step = steps[index];
    if (step.type === 'terms') { guide('terms', 'welcome.mochiTerms'); return renderTerms(); }
    guide('questions', index === steps.length - 1 ? 'welcome.mochiLast' : 'welcome.mochiQuestion');
    const {question} = step;
    const saved = drafts[question.id] || state.answers[question.id] || {option: '', detail: ''};
    const last = index === steps.length - 1;
    content.innerHTML = `<form novalidate>
      <fieldset aria-describedby="welcome-why">
        <legend><h1 tabindex="-1">${safe(question.title)}</h1></legend>
        <p class="k-welcome-note" id="welcome-why">${safe(t('welcome.why'))}</p>
        <div class="k-welcome-choices${question.options.length > 6 ? ' is-long' : ''}">${question.options.map((option, at) => `
          <label class="k-welcome-choice" for="welcome-option-${at}"><input type="radio" id="welcome-option-${at}" name="option" value="${safe(option.key)}"${saved.option === option.key ? ' checked' : ''}><span>${safe(option.label)}</span></label>`).join('')}
        </div>
      </fieldset>
      <div class="k-welcome-detail" hidden>
        <label for="welcome-detail">${safe(t('welcome.detailLabel'))}</label>
        <input id="welcome-detail" name="detail" type="text" maxlength="160" autocomplete="off" enterkeyhint="next" value="${safe(saved.detail)}">
      </div>
      ${actions(t(last ? 'welcome.finish' : 'welcome.continue'), index > 0 && steps[index - 1].type === 'question')}
    </form>`;
    const form = content.querySelector('form');
    const detail = content.querySelector('.k-welcome-detail');
    const chosen = () => question.options.find(option => option.key === form.elements.option.value);
    const sync = () => {
      detail.hidden = !chosen()?.detail;
      drafts[question.id] = {option: form.elements.option.value, detail: form.elements.detail.value};
    };
    form.addEventListener('change', () => { sync(); error(''); });
    form.elements.detail.addEventListener('input', sync);
    detail.hidden = !chosen()?.detail;
    content.querySelector('[data-back]')?.addEventListener('click', () => { if (!busy) { index--; renderStep(); } });
    form.onsubmit = event => {
      event.preventDefault();
      const option = chosen();
      if (!option) { error(t('welcome.chooseError')); form.querySelector('input[type="radio"]').focus(); return; }
      send(form, () => Api.saveOnboardingAnswer({questionId: question.id, option: option.key, detail: option.detail ? form.elements.detail.value.trim() : ''}), view => {
        delete drafts[question.id];
        state = view;
        if (view.stage === 'done') return location.assign(view.redirect || '/dashboard');
        if (index < steps.length - 1) { index++; return renderStep(); }
        if (view.stage === 'claim') return renderClaim();
        start(view);
      });
    };
    focusHeading();
  }

  function renderTerms() {
    content.innerHTML = `<form novalidate>
      <h1 tabindex="-1">${safe(t('welcome.termsTitle'))}</h1>
      <p class="k-welcome-note">${safe(t('welcome.termsLead'))}</p>
      <label class="k-welcome-choice" for="welcome-terms"><input type="checkbox" id="welcome-terms" name="terms" required>
        <span>${safe(t('terms.agreeLead'))} <a href="/terms" target="_blank" rel="noopener">${safe(t('terms.linkTerms'))}</a> ${safe(t('terms.and'))} <a href="/privacy" target="_blank" rel="noopener">${safe(t('terms.linkPrivacy'))}</a>.</span></label>
      ${actions(t('welcome.continue'), false)}
    </form>`;
    const form = content.querySelector('form');
    form.onsubmit = event => {
      event.preventDefault();
      if (!form.elements.terms.checked) { error(t('terms.required')); form.elements.terms.focus(); return; }
      send(form, () => Api.acceptTerms(), () => { acceptedHere = 1; load(); });
    };
    focusHeading();
  }

  async function send(form, request, done) {
    if (busy) return;
    busy = true;
    const button = form.querySelector('[type="submit"]');
    const label = button.textContent;
    button.disabled = true;
    button.textContent = t('welcome.saving');
    error('');
    const result = await request();
    busy = false;
    if (result.status === 401) return location.assign('/login');
    if (result.status === 409) return failed(result.message);
    if (!result.success) {
      button.disabled = false;
      button.textContent = label;
      error(result.message || t('welcome.saveError'));
      return;
    }
    done(result);
  }

  function renderClaim() {
    screen = 'claim';
    progress.hidden = true;
    guide('claim', 'welcome.mochiClaim');
    const offer = state.offer;
    content.innerHTML = `<form novalidate>
      <h1 tabindex="-1">${safe(t('welcome.claimTitle'))}</h1>
      <p>${safe(t('welcome.claimBody'))}</p>
      <div class="k-welcome-offer"><span class="k-welcome-tag">${safe(t('welcome.free'))}</span><strong>${safe(offer.name)}</strong>${offer.description ? `<p>${safe(offer.description)}</p>` : ''}</div>
      <p class="k-welcome-error" id="welcome-error" role="alert" hidden></p>
      <div class="k-welcome-actions is-stacked">
        <a class="k-welcome-primary" href="${safe(offer.url)}">${safe(t('welcome.claimView'))}</a>
        ${state.claimRequired ? '' : `<button type="submit" class="k-welcome-secondary">${safe(t('welcome.claimLater'))}</button>`}
      </div>
      <p class="k-welcome-links">${steps.some(step => step.type === 'question') ? `<button type="button" class="k-welcome-quiet" data-answers>${safe(t('welcome.changeAnswers'))}</button>` : ''}
        <a class="k-welcome-quiet" href="/support">${safe(t('welcome.help'))}</a></p>
    </form>`;
    const form = content.querySelector('form');
    form.onsubmit = event => {
      event.preventDefault();
      send(form, () => Api.declineOnboarding(), view => location.assign(view.redirect || '/dashboard'));
    };
    content.querySelector('[data-answers]')?.addEventListener('click', () => {
      buildSteps();
      index = steps.findIndex(step => step.type === 'question');
      renderStep();
    });
    focusHeading();
  }

  /* A claim made in another tab, or an offer that ended, shows as soon as this page is looked at again. */
  async function refreshClaim() {
    if (screen !== 'claim' || document.hidden || busy) return;
    const view = await Api.getOnboarding();
    if (!view.success || screen !== 'claim') return;
    if (view.stage !== 'claim') return start(view);
    if (view.offer.id !== state.offer.id) { state = view; renderClaim(); }
  }
  document.addEventListener('visibilitychange', refreshClaim);
  window.addEventListener('regen:live-change', refreshClaim);
  window.addEventListener('pageshow', event => { if (event.persisted) load(); });

  document.getElementById('welcome-signout').addEventListener('click', async event => {
    event.currentTarget.disabled = true;
    await Api.getMe();
    const result = await Api.logout();
    if (result.success || result.status === 401) return location.assign('/login');
    document.getElementById('welcome-signout').disabled = false;
  });
  load();
});
