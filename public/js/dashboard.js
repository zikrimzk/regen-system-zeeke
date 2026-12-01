document.addEventListener('DOMContentLoaded', () => {
  const home = document.getElementById('resume-home');
  const refreshStatus = document.getElementById('progress-refresh-status');
  const preview = document.getElementById('dashboard-preview-modal');
  const pdfPages = document.getElementById('dashboard-pdf-pages');
  const t = ReGenText.get;
  const {safe, number} = ReGenCommerce;
  const icon = ReGenIcons.icon;
  const dateFormat = new Intl.DateTimeFormat(ReGenText.locale, {timeZone: 'Asia/Kuala_Lumpur', dateStyle: 'medium', timeStyle: 'short'});
  const percentFormat = new Intl.NumberFormat(ReGenText.locale, {style: 'percent'});
  let revision = 0, identityRevision = 0, timer, signature, focusBefore, previewRevision, coverAccess, firstPaint = true;

  const fill = (key, values) => Object.entries(values).reduce((text, [name, value]) => text.replace('{' + name + '}', () => value), t(key));
  const sectionName = section => t('section.' + section.id, section.label);
  const checkKey = check => check.label.replaceAll(/[^A-Za-z]/g, '');
  const resumeUrl = (id, section) => '/builder?id=' + encodeURIComponent(id) + (section ? '&section=' + encodeURIComponent(section) : '');
  const enter = order => firstPaint ? ` data-kx-enter style="--kx-order:${order}"` : '';

  function savedAt(value, key = 'progress.lastSaved') {
    const date = Api.parseDate(value);
    if (!date) return '';
    return `<time datetime="${date.toISOString()}">${safe(t(key).replace('{date}', () => dateFormat.format(date)))}</time>`;
  }

  /* Career journey: stages built only from real signals (sections, review, letters).
     Stage 1 fills with required sections but stays short of Stage 2 until the resume is complete. */
  function journeyState(profile, letterCount) {
    const required = profile ? profile.sections.filter(section => !section.optional) : [];
    const done = required.filter(section => section.complete).length;
    const ratio = profile ? (required.length ? done / required.length : 1) : 0;
    const resumeReady = Boolean(profile) && ratio >= 1;
    const score = Math.max(0, Math.min(100, Number(profile?.atsReview?.score) || 0));
    const value = !profile ? 2 : !resumeReady ? Math.max(6, Math.round(ratio * 44)) : letterCount > 0 ? 100 : 50;
    const next = profile && (profile.sections.find(section => !section.optional && !section.complete && section.id === profile.nextSection)
      || profile.sections.find(section => !section.optional && !section.complete));
    return {profile, done, total: required.length, ratio, resumeReady, score, reviewed: score > 0, letterCount, value,
      stage: resumeReady ? 2 : 1, complete: resumeReady && letterCount > 0, next};
  }

  function nextAction(state) {
    const {profile, resumeReady, letterCount, next} = state;
    if (!profile) return {href: '/templates', label: t('dashboard.choose'), name: 'template'};
    if (!resumeReady) return {href: resumeUrl(profile.id, next?.id), label: t('kp.continueEditing'), name: 'edit'};
    return {href: '/cover-letters?new=1', label: t(letterCount ? 'kp.journey.anotherLetter' : 'kp.journey.firstLetter'), name: 'letter'};
  }

  /* Left: who you are and where your document stands. */
  function renderProfile(state) {
    const {profile, done, total, score, letterCount} = state;
    const stat = (value, label) => `<div><strong>${safe(value)}</strong><span>${safe(label)}</span></div>`;
    return `<section class="kb-card kb-profile" aria-label="${safe(t('kb.profile'))}"${enter(0)}>
      <div class="kb-portrait"><span class="topbar-avatar kb-avatar" data-account-avatar aria-hidden="true">U</span></div>
      <div class="kb-stats">
        ${stat(profile ? `${number(done)}/${number(total)}` : '0', t('kb.statSections'))}
        ${stat(profile && score ? percentFormat.format(score / 100) : '–', t('kb.statWriting'))}
        ${stat(number(letterCount), t('kb.statLetters'))}
      </div>
    </section>`;
  }

  function renderDocument(state) {
    const {profile} = state;
    if (!profile) {
      return `<section class="kb-card kb-document"${enter(1)}>
        <h2 class="kb-name" data-account-name>${safe(t('nav.account'))}</h2>
        <p class="kb-muted">${safe(t('overview.firstResumeGuide'))}</p>
        <a class="kp-text-link" href="/resume-guide${ReGenText.locale === 'ms-MY' ? '?lang=ms' : ''}">${safe(t('progress.guideLink'))}</a>
      </section>`;
    }
    const template = profile.template || {};
    return `<section class="kb-card kb-document" aria-labelledby="kb-document-title"${enter(1)}>
      <h2 class="kb-name" data-account-name>${safe(t('nav.account'))}</h2>
      <p class="kb-muted">${template.name ? safe(fill('kp.designName', {name: template.name})) : safe(t('overview.resumeDocument'))}</p>
      <div class="kb-file">
        <a class="kb-file-name" id="kb-document-title" href="${resumeUrl(profile.id)}">${icon('template')}<span>${safe(profile.title || t('dashboard.untitled'))}</span></a>
        <button class="kb-icon-button" type="button" id="open-resume-preview" aria-label="${safe(t('common.preview'))}" title="${safe(t('common.preview'))}" data-price-base="${safe(t('common.preview'))}">${icon('eye')}</button>
        <button class="kb-icon-button kb-icon-primary" type="button" id="download-resume" aria-label="${safe(t('common.download'))}" title="${safe(t('common.download'))}" data-price-base="${safe(t('common.download'))}">${icon('download')}</button>
      </div>
      ${savedAt(profile.updatedAt)}
      <p class="progress-message" id="progress-download-status" role="status" hidden></p>
      <div class="kb-quick">
        <a class="kb-quick-link" href="${resumeUrl(profile.id)}">${icon('edit')}<span>${safe(t('kb.openStudio'))}</span></a>
        <a class="kb-quick-link" href="/templates">${icon('template')}<span>${safe(t('kb.changeDesign'))}</span></a>
      </div>
    </section>`;
  }

  /* Up next: at most three real steps, shown like a coaching thread. */
  function renderNext(state) {
    const {profile, letterCount} = state;
    const items = [];
    if (profile) {
      profile.sections.filter(section => !section.optional && !section.complete).slice(0, 2).forEach(section => {
        items.push({href: resumeUrl(profile.id, section.id), label: fill('kp.planSection', {section: sectionName(section)}), detail: t('kp.planSectionHelp')});
      });
      if (!letterCount && state.resumeReady) items.push({href: '/cover-letters?new=1', label: t('kp.planLetter'), detail: t('kp.planLetterHelp')});
      if (!state.reviewed && state.resumeReady) items.push({href: resumeUrl(profile.id) + '&review=1', label: t('kp.task.review'), detail: t('kb.reviewHelp')});
    } else {
      items.push({href: '/templates', label: t('dashboard.choose'), detail: t('kp.journey.startLede')});
    }
    const list = items.slice(0, 3).map((item, index) => `<li><a class="kb-bubble${index % 2 ? ' is-alt' : ''}" href="${item.href}">
      <strong>${safe(item.label)}</strong><span>${safe(item.detail)}</span></a></li>`).join('');
    return `<section class="kb-card kb-next" aria-labelledby="kb-next-title"${enter(2)}>
      <h2 class="kb-title" id="kb-next-title">${icon('sparkles')}<span>${safe(t('kp.plan'))}</span></h2>
      ${list ? `<ul class="kb-bubbles">${list}</ul>` : `<p class="kb-muted">${safe(t('kb.nothingNext'))}</p>`}
    </section>`;
  }

  /* Middle: a dated activity timeline from saved documents (no invented events). */
  function renderTimeline(state, letters) {
    const {profile, letterCount} = state;
    const events = [];
    if (profile?.updatedAt) events.push({date: profile.updatedAt, icon: 'template', label: t('kb.eventResume'), detail: profile.title || t('dashboard.untitled'), href: resumeUrl(profile.id)});
    letters.forEach(letter => events.push({date: letter.updated_at, icon: 'letter', label: letter.role || t('letter.new'), detail: letter.company || t('kb.eventLetter'),
      href: '/cover-letters?id=' + encodeURIComponent(letter.id)}));
    const dated = events.map(event => ({...event, at: Api.parseDate(event.date)})).filter(event => event.at).sort((a, b) => b.at - a.at).slice(0, 5);
    const day = new Intl.DateTimeFormat(ReGenText.locale, {timeZone: 'Asia/Kuala_Lumpur', day: 'numeric', month: 'short'});
    const columns = dated.map((event, index) => `<li style="--kb-row:${index}"${index === 0 ? ' data-latest="true"' : ''}>
        <time class="kb-day" datetime="${event.at.toISOString()}">${safe(day.format(event.at))}</time>
        <a class="kb-event" href="${event.href}">${icon(event.icon)}<span><strong>${safe(event.label)}</strong><small>${safe(event.detail)}</small></span></a>
      </li>`).join('');
    const empty = letterCount && !letters.length ? t('kp.lettersLocked') : t('kb.timelineEmpty');
    return `<section class="kb-card kb-timeline" aria-labelledby="kb-timeline-title"${enter(1)}>
      <div class="kb-card-head"><h2 class="kb-title" id="kb-timeline-title">${icon('clock')}<span>${safe(t('kb.timeline'))}</span></h2>
        ${profile ? `<a class="kp-text-link" href="/cover-letters${letterCount ? '' : '?new=1'}">${safe(t(letterCount ? 'kp.seeAll' : 'kp.newLetter'))}</a>` : ''}</div>
      ${columns ? `<ol class="kb-events" style="--kb-cols:${Math.max(3, dated.length)}">${columns}</ol>` : `<p class="kb-muted kb-empty">${safe(empty)}</p>`}
    </section>`;
  }

  /* Right: one gauge for the three things that make a candidate application-ready. */
  function renderGauge(state) {
    const {profile, ratio, score, letterCount, value} = state;
    const parts = [
      {key: 'resume', share: profile ? ratio : 0, label: t('kb.gaugeResume'), shown: percentFormat.format(profile ? ratio : 0)},
      {key: 'writing', share: score / 100, label: t('kb.gaugeWriting'), shown: score ? percentFormat.format(score / 100) : t('kb.notChecked')},
      {key: 'letters', share: letterCount ? 1 : 0, label: t('kb.gaugeLetters'), shown: number(letterCount)},
    ];
    const arcs = parts.map((part, index) => `<path class="kb-arc-track" d="M14 96A82 82 0 0 1 178 96" pathLength="300" style="--kb-start:${index * 100 + 3}"/>
      <path class="kb-arc kb-arc-${part.key}${firstPaint ? ' is-drawing' : ''}" d="M14 96A82 82 0 0 1 178 96" pathLength="300" style="--kb-start:${index * 100 + 3};--kb-length:${(94 * Math.max(0, Math.min(1, part.share))).toFixed(2)}"/>`).join('');
    const action = nextAction(state);
    return `<section class="kb-card kb-gauge" aria-labelledby="kb-gauge-title"${enter(2)}>
      <h2 class="kb-title" id="kb-gauge-title"><span>${safe(t('kb.gauge'))}</span></h2>
      <div class="kb-dial" role="img" aria-label="${safe(fill('kp.journey.progress', {value: percentFormat.format(value / 100)}))}">
        <svg viewBox="0 0 192 104" aria-hidden="true">${arcs}</svg>
        <strong>${safe(percentFormat.format(value / 100))}</strong><span>${safe(t('kb.journey'))}</span>
      </div>
      <ul class="kb-legend">${parts.map(part => `<li data-part="${part.key}"><span class="kb-swatch" aria-hidden="true"></span><span>${safe(part.label)}</span><strong>${safe(part.shown)}</strong></li>`).join('')}</ul>
    </section>
    <div class="kb-action" id="overview-next-action"${enter(3)}>
      <a class="btn btn-primary kb-primary" href="${action.href}">${icon(action.name === 'letter' ? 'add' : action.name)}<span>${safe(action.label)}</span></a>
    </div>`;
  }

  function task(label, state, meta = '') {
    const symbol = state === 'done' ? icon('check') : state === 'current' ? '<span class="kp-task-dot"></span>' : '';
    return `<li class="kp-task" data-state="${state}"><span class="kp-task-mark" aria-hidden="true">${symbol}</span>
      <span class="kp-task-label">${safe(label)}<span class="sr-only"> · ${safe(t('kp.task.' + state))}</span></span>${meta ? `<span class="kp-task-meta">${safe(meta)}</span>` : ''}</li>`;
  }

  /* Bottom: the career journey, stage by stage, like a review chart across time. */
  function renderJourney(state) {
    const {profile, done, total, resumeReady, reviewed, letterCount, value, stage, complete} = state;
    const headline = complete ? t('kp.journey.readyTitle') : t(stage === 1 ? 'kp.journey.stage1' : 'kp.journey.stage2');
    const lede = complete ? t('kp.journey.readyLede') : !profile ? t('kp.journey.startLede')
      : stage === 1 ? fill('kp.journey.stage1Lede', {left: number(total - done)}) : t('kp.journey.stage2Lede');
    const milestone = (at, title, detail, reached) => `<li style="--kp-at:${at}%" data-reached="${reached}"><span class="kp-milestone-dot" aria-hidden="true"></span><strong>${safe(title)}</strong><small>${safe(detail)}</small></li>`;
    const stage1 = [
      task(t('kp.task.createResume'), profile ? 'done' : 'current'),
      task(t('kp.task.sections'), resumeReady ? 'done' : profile ? 'current' : 'todo', profile ? `${number(done)}/${number(total)}` : ''),
      task(t('kp.task.review'), reviewed ? 'done' : resumeReady ? 'current' : 'todo'),
    ].join('');
    const stage2 = [
      task(t('kp.task.firstLetter'), letterCount ? 'done' : resumeReady ? 'current' : 'todo'),
      task(t('kp.task.tailor'), letterCount > 1 ? 'done' : letterCount ? 'current' : 'todo', letterCount ? fill('kp.task.letterCount', {count: number(letterCount)}) : ''),
    ].join('');
    const stageCard = (index, title, tasks, status) => `<article class="kp-stage" data-state="${status}">
        <header><span class="kp-stage-badge" aria-hidden="true">${status === 'done' ? icon('check') : number(index)}</span>
          <div><h3>${safe(title)}</h3><small>${safe(t('kp.stageStatus.' + status))}</small></div></header>
        <ul class="kp-tasks">${tasks}</ul></article>`;
    return `<section class="kb-card kp-journey" aria-labelledby="kp-journey-title"${enter(3)}>
      <div class="kp-journey-head">
        <div class="kp-journey-copy">
          <p class="kp-journey-stage">${safe(complete ? t('kp.journey.allStages') : fill('kp.journey.stageOf', {stage: number(stage), total: number(2)}))}</p>
          <h2 id="kp-journey-title">${safe(headline)}</h2>
          <p class="kp-journey-lede">${safe(lede)}</p>
        </div>
      </div>
      <div class="kp-track" role="progressbar" aria-labelledby="kp-journey-title" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${value}" aria-valuetext="${safe(fill('kp.journey.progress', {value: percentFormat.format(value / 100)}))}">
        <div class="kp-track-bar"><span class="${firstPaint ? 'is-drawing' : ''}" style="--kp-journey:${value}%"></span><i class="kp-here" style="--kp-journey:${value}%" aria-hidden="true"></i></div>
        <ol class="kp-milestones">
          ${milestone(0, t('kp.milestone.start'), t('kp.milestone.startDetail'), true)}
          ${milestone(50, t('kp.milestone.resume'), t('kp.milestone.resumeDetail'), resumeReady)}
          ${milestone(100, t('kp.milestone.apply'), t('kp.milestone.applyDetail'), complete)}
        </ol>
      </div>
      <div class="kp-stages">
        ${stageCard(1, t('kp.journey.stage1'), stage1, resumeReady ? 'done' : 'current')}
        ${stageCard(2, t('kp.journey.stage2'), stage2, complete ? 'done' : resumeReady ? 'current' : 'locked')}
      </div>
      <p class="kp-journey-more">${icon('sparkles')}<span>${safe(t('kp.journey.more'))}</span></p>
    </section>`;
  }

  async function openPreview(id, opener) {
    if (preview.open) return;
    previewRevision = null;
    focusBefore = opener;
    preview.showModal();
    await PdfPages.render(pdfPages, '/api/pdf/' + encodeURIComponent(id) + '/document', {onRevision: value => { previewRevision = {id, value}; }});
  }

  function renderBoard(profile, count, letters) {
    const focused = home.contains(document.activeElement) ? document.activeElement : null;
    const focusedId = focused?.id, focusedHref = focused?.getAttribute('href');
    const state = journeyState(profile, count);
    // Bento board: identity and document | activity timeline | progress gauge and next action; journey across the bottom.
    home.innerHTML = `<div class="kb-board">
      <div class="kb-col kb-col-left">${renderProfile(state)}${renderDocument(state)}${renderNext(state)}</div>
      <div class="kb-col kb-col-main">${renderTimeline(state, letters)}</div>
      <div class="kb-col kb-col-right">${renderGauge(state)}</div>
      <div class="kb-wide">${renderJourney(state)}</div>
    </div>`;
    window.ZeekeAccountMenu?.refresh?.();
    firstPaint = false;
    (focusedId ? document.getElementById(focusedId) : focusedHref ? [...home.querySelectorAll('a')].find(link => link.getAttribute('href') === focusedHref) : null)?.focus({preventScroll: true});
    if (!profile) return;
    const open = home.querySelector('#open-resume-preview');
    open.addEventListener('click', () => openPreview(profile.id, open));
    home.querySelector('#download-resume').addEventListener('click', async event => {
      const status = home.querySelector('#progress-download-status');
      status.hidden = true;
      const expected = previewRevision?.id === profile.id ? previewRevision.value : '';
      const result = await Api.downloadPdf(event.currentTarget, 'resume.pdf', profile.id, expected);
      if (!result.success && !result.handled) {
        status.textContent = result.message || t('dashboard.unavailable');
        status.hidden = false;
        if (result.code === 'DOCUMENT_CHANGED') void openPreview(profile.id, open);
      }
    });
  }

  function renderSkeleton() {
    home.innerHTML = `<div class="kp-board kp-skeleton" aria-hidden="true"><div class="kp-hero"></div><div class="kp-side"><div class="kp-group"></div><div class="kp-group"></div></div></div>
      <p class="sr-only" role="status">${safe(t('dashboard.loading'))}</p>`;
  }

  function renderError(result) {
    const expired = result.status === 401;
    home.innerHTML = `<section class="kp-hero kp-hero-start"><h2>${safe(t(expired ? 'dashboard.authExpired' : 'dashboard.unavailable'))}</h2>
      ${expired ? `<div class="kp-hero-actions"><a class="btn btn-primary kp-primary" href="/login">${safe(t('common.signIn'))}</a></div>` :
        `<p class="kp-hero-lede">${safe(t('dashboard.loadError'))}</p><div class="kp-hero-actions"><button class="btn btn-primary kp-primary" id="retry-load" type="button">${icon('retry')}<span>${safe(t('common.retry'))}</span></button></div>`}</section>`;
    home.querySelector('#retry-load')?.addEventListener('click', () => loadData(true));
  }

  async function loadData(refreshIdentity = false) {
    const id = ++revision;
    if (!signature) { home.setAttribute('aria-busy', 'true'); if (!home.querySelector('.kp-board')) renderSkeleton(); }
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
