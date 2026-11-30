document.addEventListener('DOMContentLoaded', () => {
  const home = document.getElementById('resume-home');
  const refreshStatus = document.getElementById('progress-refresh-status');
  const preview = document.getElementById('dashboard-preview-modal');
  const pdfPages = document.getElementById('dashboard-pdf-pages');
  const t = ReGenText.get;
  const {safe, number} = ReGenCommerce;
  const icon = ReGenIcons.icon;
  const dateFormat = new Intl.DateTimeFormat(ReGenText.locale, {
    timeZone: 'Asia/Kuala_Lumpur', dateStyle: 'medium', timeStyle: 'short',
  });
  const percentFormat = new Intl.NumberFormat(ReGenText.locale, {style:'percent'});
  let revision = 0, identityRevision = 0, timer, signature, focusBefore, previewRevision;
  let coverAccess;

  function resumeUrl(id, section) {
    return '/builder?id=' + encodeURIComponent(id) + (section ? '&section=' + encodeURIComponent(section) : '');
  }

  function action(path, label, name, primary = false) {
    return `<a class="btn ${primary ? 'btn-primary' : 'btn-secondary'}" href="${path}" data-price-base="${safe(label)}">${icon(name)}${safe(label)}</a>`;
  }

  function savedAt(value) {
    const date = Api.parseDate(value);
    if (!date) return '';
    return `<time datetime="${date.toISOString()}">${safe(t('progress.lastSaved').replace('{date}', () => dateFormat.format(date)))}</time>`;
  }

  function renderChecklist(profile, expanded, group) {
    return `<details class="overview-section-details" id="progress-checklist"${expanded ? ' open' : ''}>
      <summary id="progress-section-summary">${safe(t('overview.sectionList'))}</summary>
      <button class="progress-link progress-reset" type="button" id="progress-show-all"${group ? '' : ' hidden'}>${safe(t('progress.showAll'))}</button>
      <ul class="overview-milestones">${profile.sections.map(section => `
        <li data-group="${section.optional ? 'optional' : 'core'}"${group && group !== (section.optional ? 'optional' : 'core') ? ' hidden' : ''}><a data-state="${section.complete ? 'done' : 'pending'}" href="${resumeUrl(profile.id, section.id)}">
          ${icon(section.complete ? 'check' : 'circle')}
          <span>${safe(t('section.' + section.id, section.label))}</span>
          <small>${safe(t(section.complete ? 'overview.complete' : section.optional ? 'common.optional' : 'overview.incomplete'))}</small>
        </a></li>`).join('')}</ul>
    </details>`;
  }

  function renderGroup(name, sections, activeGroup) {
    const count = sections.filter(section => section.complete).length;
    const label = t('progress.' + name + 'Sections');
    const countLabel = t('progress.groupCount').replace('{done}', number(count)).replace('{total}', number(sections.length));
    return `<button class="progress-group" id="progress-group-${name}" type="button" aria-controls="progress-checklist"
      aria-pressed="${name === activeGroup}" data-progress-group="${name}">
      <span class="progress-group-label">${safe(label)}${icon('next')}</span>
      <span class="progress-group-count">${safe(countLabel)}</span>
      <span class="progress-segments" aria-hidden="true">${sections.map(section => `<span${section.complete ? ' class="is-filled"' : ''}></span>`).join('')}</span>
    </button>`;
  }

  function renderResume(profile, expanded, group) {
    if (!profile) {
      return `<section id="overview-next-action" class="progress-panel progress-start">
        <h2>${safe(t('overview.startResume'))}</h2><p>${safe(t('overview.firstResumeGuide'))}</p>
        <div class="progress-actions">${action('/templates', t('dashboard.choose'), 'template', true)}
          <a class="progress-link" href="/resume-guide${ReGenText.locale === 'ms-MY' ? '?lang=ms' : ''}">${safe(t('progress.guideLink'))}</a>
        </div></section>`;
    }
    const core = profile.sections.filter(section => !section.optional);
    const optional = profile.sections.filter(section => section.optional);
    const filled = profile.sections.filter(section => section.complete).length;
    const next = core.find(section => section.id === profile.nextSection && !section.complete);
    const reviewUrl = resumeUrl(profile.id) + '&review=1';
    const coverage = t('overview.sectionCoverage').replace('{done}', number(filled)).replace('{total}', number(profile.sections.length));
    const ratio = profile.sections.length ? filled / profile.sections.length : 0;
    return `<section class="progress-panel progress-resume" aria-labelledby="progress-resume-title">
        <div class="progress-document">
          <span class="progress-icon">${icon('template')}</span>
          <div><h2 id="progress-resume-title">${safe(profile.title || t('dashboard.untitled'))}</h2>${savedAt(profile.updatedAt)}</div>
        </div>
        <div class="progress-coverage">
          <div class="progress-chart">
            <div class="progress-dial" style="--progress-angle:${ratio * 360}deg" aria-hidden="true">
              <strong>${safe(percentFormat.format(ratio))}</strong>
            </div>
            <div class="progress-coverage-copy">
              <h3>${safe(t('overview.resumeProgress'))}</h3>
              <span aria-hidden="true">${safe(coverage)}</span>
              <progress class="sr-only" id="overview-resume-progress" aria-label="${safe(coverage)}" value="${filled}" max="${profile.sections.length}"></progress>
            </div>
          </div>
          <div class="progress-group-controls">${renderGroup('core',core,group)}${renderGroup('optional',optional,group)}</div>
        </div>
        <div class="progress-actions" id="overview-next-action">
          ${next ? action(resumeUrl(profile.id, next.id), t('overview.continueSection').replace('{section}', () => t('section.' + next.id, next.label)), 'edit', true)
            : action(reviewUrl, t('overview.readyToReview'), 'check', true)}
          <button class="btn btn-secondary" type="button" id="open-resume-preview" data-price-base="${safe(t('common.preview'))}">${icon('eye')}<span>${safe(t('common.preview'))}</span></button>
          <button class="btn btn-secondary" type="button" id="download-resume" data-price-base="${safe(t('common.download'))}">${icon('download')}<span>${safe(t('common.download'))}</span></button>
        </div>
        <p class="progress-message" id="progress-download-status" role="status" hidden></p>
        ${renderChecklist(profile, expanded, group)}
      </section>`;
  }

  function renderReview(profile) {
    if (!profile) return '';
    const checks = (profile.atsReview?.checks || []).filter(check => check.status === 'improve');
    const reviewUrl = resumeUrl(profile.id) + '&review=1';
    const alreadyLinksToReview = !profile.sections.some(section => !section.optional && !section.complete);
    return `<section class="progress-panel progress-review" aria-labelledby="overview-review-title">
      <div class="progress-review-heading"><span class="progress-icon" aria-hidden="true">${icon('check')}</span>
        <h2 id="overview-review-title">${safe(t('overview.reviewSuggestions'))}</h2></div>
      ${checks.length ? `<ul>${checks.slice(0, 3).map(check => `<li>${safe(t('overview.review.' + check.label.replaceAll(/[^A-Za-z]/g, ''), check.label))}</li>`).join('')}</ul>`
        : `<p>${safe(t('progress.reviewComplete'))}</p>`}
      ${!alreadyLinksToReview ? `<a class="progress-link" href="${reviewUrl}">${safe(t('dashboard.reviewOpen'))}${icon('arrowRight')}</a>` : ''}
    </section>`;
  }

  function renderLetters(count, letters) {
    return `<section class="progress-panel progress-letters" aria-labelledby="progress-letters-title">
      <div class="progress-letters-header">
        <h2 id="progress-letters-title">${safe(t('overview.letterCount'))}</h2>
        <strong aria-label="${safe(number(count) + ' ' + t('overview.letterCount'))}">${safe(number(count))}</strong>
      </div>
      ${letters.length ? `<ul class="progress-letter-list">${letters.map(letter => `
        <li><a class="overview-recent-item" href="/cover-letters?id=${encodeURIComponent(letter.id)}">
          <span class="progress-icon">${icon('letter')}</span>
          <span><strong>${safe(letter.role)}</strong><span>${safe(letter.company)}</span>${savedAt(letter.updated_at)}</span>
          ${icon('next')}
        </a></li>`).join('')}</ul>`
        : count === 0 ? `<p>${safe(t('progress.letterEmpty'))}</p>` : ''}
      <a class="progress-link" href="/cover-letters${count ? '' : '?new=1'}">${safe(t(count ? 'progress.letterOpen' : 'overview.letterNext'))}${icon('arrowRight')}</a>
    </section>`;
  }

  async function openPreview(id, opener) {
    if (preview.open) return;
    previewRevision = null;
    focusBefore = opener;
    preview.showModal();
    await PdfPages.render(pdfPages, '/api/pdf/' + encodeURIComponent(id) + '/document', {
      onRevision: value => { previewRevision = {id, value}; },
    });
  }

  function renderBoard(profile, count, letters) {
    const expanded = home.querySelector('.overview-section-details')?.open;
    const group = home.querySelector('[data-progress-group][aria-pressed="true"]')?.dataset.progressGroup;
    const focused = home.contains(document.activeElement) ? document.activeElement : null;
    const focusedLink = focused?.getAttribute('href');
    const focusedPanel = focused?.closest('.progress-panel');
    const panelHeading = focusedPanel?.getAttribute('aria-labelledby');
    home.innerHTML = `<div class="overview-board">${renderResume(profile, expanded, group)}${renderReview(profile)}${renderLetters(count, letters)}</div>`;
    const matchingPanel = panelHeading ? document.getElementById(panelHeading)?.closest('.progress-panel') : home;
    const replacement = focused?.id ? document.getElementById(focused.id) : focusedLink
      ? Array.from(matchingPanel?.querySelectorAll('a') || []).find(link => link.getAttribute('href') === focusedLink) : null;
    replacement?.focus({preventScroll:true});
    if (!profile) return;
    const checklist = home.querySelector('.overview-section-details');
    const reset = checklist.querySelector('#progress-show-all');
    const filters = [...home.querySelectorAll('[data-progress-group]')];
    const selectGroup = groupId => {
      checklist.open = true;
      filters.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.progressGroup === groupId)));
      checklist.querySelectorAll('[data-group]').forEach(row => { row.hidden = Boolean(groupId && row.dataset.group !== groupId); });
      reset.hidden = !groupId;
      checklist.querySelector('summary').focus();
    };
    filters.forEach(button => button.addEventListener('click', () => selectGroup(button.dataset.progressGroup)));
    reset.addEventListener('click', () => selectGroup(''));
    const open = home.querySelector('#open-resume-preview');
    open.addEventListener('click', () => openPreview(profile.id, open));
    home.querySelector('#download-resume').addEventListener('click', async event => {
      const button = event.currentTarget;
      const status = home.querySelector('#progress-download-status');
      status.hidden = true;
      const expected = previewRevision?.id === profile.id ? previewRevision.value : '';
      const result = await Api.downloadPdf(button, 'resume.pdf', profile.id, expected);
      if (!result.success && !result.handled) {
        status.textContent = result.message || t('dashboard.unavailable');
        status.hidden = false;
        if (result.code === 'DOCUMENT_CHANGED') void openPreview(profile.id, open);
      }
    });
  }

  function renderError(result) {
    const expired = result.status === 401;
    home.innerHTML = `<section class="progress-panel progress-start"><h2>${safe(t(expired ? 'dashboard.authExpired' : 'dashboard.unavailable'))}</h2>
      ${expired ? action('/login', t('common.signIn'), 'arrowRight', true) :
        `<p>${safe(t('dashboard.loadError'))}</p><button class="btn btn-primary" id="retry-load" type="button">${safe(t('common.retry'))}</button>`}</section>`;
    home.querySelector('#retry-load')?.addEventListener('click', () => loadData(true));
  }

  async function loadData(refreshIdentity = false) {
    const id = ++revision;
    if (!signature) home.setAttribute('aria-busy', 'true');
    if (refreshIdentity) {
      const identity = ++identityRevision;
      void Api.getMe().then(user => {
        if (identity !== identityRevision || !user.success) return;
        ZeekeAccountMenu.init({userName: user.userName || t('nav.account'), initials: ZeekeAccountMenu.initialsFromUser(user.user)});
        const firstName = user.user?.first_name?.trim();
        const greeting = document.getElementById('overview-greeting');
        if (firstName) greeting.textContent = t('dashboard.welcomeName').replace('{name}', () => firstName);
        greeting.hidden = !firstName;
      });
    }
    const result = await Api.getOverview();
    if (id !== revision) return;
    home.setAttribute('aria-busy', 'false');
    refreshStatus.hidden = result.success || !signature || result.status === 401;
    refreshStatus.textContent = refreshStatus.hidden ? '' : t('progress.refreshFailed');
    if (!result.success) {
      if (!signature || result.status === 401) { signature = undefined; renderError(result); }
      return;
    }
    const {profile, coverLetterCount, recentLetters = []} = result;
    const nextSignature = JSON.stringify([profile, coverLetterCount, recentLetters]);
    if (signature === nextSignature) return;
    signature = nextSignature;
    renderBoard(profile, coverLetterCount, recentLetters);
  }

  document.getElementById('dashboard-preview-close').addEventListener('click', () => preview.close());
  preview.addEventListener('click', event => { if (event.target === preview) preview.close(); });
  preview.addEventListener('close', () => {
    PdfPages.clear(pdfPages);
    (focusBefore?.isConnected ? focusBefore : document.getElementById('open-resume-preview'))?.focus();
  });

  let identityPending = false;
  const update = event => {
    const topic = event.detail?.topic;
    if (topic && !['documents', 'profile', 'features', 'store'].includes(topic)) return;
    clearTimeout(timer);
    identityPending ||= !topic || topic === 'profile';
    timer = setTimeout(() => { const refreshIdentity = identityPending; identityPending = false; void loadData(refreshIdentity); }, 180);
  };
  window.addEventListener('regen:prices-updated', event => {
    const price = event.detail?.prices?.cover_letters;
    const canRead = !!price && (price.mode === 'free' || price.unlocked || price.packageUnlocked);
    if (coverAccess !== undefined && canRead !== coverAccess) update(event);
    coverAccess = canRead;
  });
  window.addEventListener('regen:live-change', update);
  window.addEventListener('regen:reconcile', update);
  window.addEventListener('regen:mochi-saved', update);
  window.addEventListener('regen:session-expired', () => { if (preview.open) preview.close(); });
  window.addEventListener('pagehide', () => clearTimeout(timer));
  void loadData(true);
});
