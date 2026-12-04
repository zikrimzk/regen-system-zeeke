window.ReGenAI = (() => {
  const tx=(key,fallback,values={})=>Object.entries(values).reduce((text,[name,value])=>text.replace('{'+name+'}',()=>value),window.ReGenText?.get('desk.'+key,fallback)||fallback);
  const SUPPORTED = new Set([
    'summary',
    'experience',
    'projects',
    'extracurricular',
    'skills',
    'achievements',
    'certifications',
  ]);
  const LABELS = {
    summary: 'opening profile',
    experience: 'work experience',
    projects: 'projects',
    extracurricular: 'activities',
    skills: 'skills',
    achievements: 'achievements',
    certifications: 'certifications',
  };
  let availability = { loaded: false, enabled: false, quota: null };
  let statusPromise = null;
  let statusRequestedAt = 0;
  let refreshTimer = null;
  const QUOTA_SYNC_KEY = 'regen:ai-quota-sync';

  function clean(value, multiline = false) {
    return window.ZeekeSafe?.cleanText(value, { multiline }) || String(value || '').trim();
  }

  function value(selector, scope = document) {
    return scope.querySelector(selector)?.value || '';
  }

  function bulletData(scope, selector) {
    return ReGenPoints.lines(scope.querySelector(selector)?.value || '').map((text, index) => ({index, text}));
  }

  function buildSectionData(root, section) {
    if (section === 'summary') {
      return { summary: clean(value('#s-summary', root), true) };
    }
    if (section === 'experience') {
      return {
        entries: Array.from(root.querySelectorAll('#exp-list .entry-card')).map((card, index) => ({
          index,
          role: clean(value('.exp-title', card)),
          company: clean(value('.exp-company', card)),
          employmentType: clean(value('.exp-type', card)),
          bullets: bulletData(card, '.exp-bullet-input'),
        })),
      };
    }
    if (section === 'projects') {
      return {
        entries: Array.from(root.querySelectorAll('#proj-list .entry-card')).map((card, index) => ({
          index,
          title: clean(value('.proj-title', card)),
          type: clean(value('.proj-type', card)),
          bullets: bulletData(card, '.proj-bullet-input'),
        })),
      };
    }
    if (section === 'extracurricular') {
      return {
        entries: Array.from(root.querySelectorAll('#extra-list .entry-card')).map((card, index) => ({
          index,
          organization: clean(value('.extra-org', card)),
          role: clean(value('.extra-role', card)),
          bullets: bulletData(card, '.extra-bullet-input'),
        })),
      };
    }
    if (section === 'skills') {
      return {
        technical: clean(value('#sk-tech', root)),
        software: clean(value('#sk-soft', root)),
        interpersonal: clean(value('#sk-inter', root)),
        language: clean(value('#sk-lang', root)),
        custom: Array.from(root.querySelectorAll('.custom-skill-category')).map((card, index) => ({
          index,
          label: clean(value('.custom-skill-label', card)),
          value: clean(value('.custom-skill-value', card)),
        })),
      };
    }
    const selector = section === 'achievements' ? '.ach-input' : '.cert-input';
    return {
      items: bulletData(root, selector),
    };
  }

  function resetTime(resetAt) {
    const date = new Date(resetAt);
    if (Number.isNaN(date.getTime())) return '';
    return date.toLocaleString(window.ReGenText?.locale === 'ms-MY' ? 'ms-MY' : undefined, {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
      timeZoneName: 'short',
    });
  }

  function formatReset(resetAt) {
    if (!resetAt) return tx("windowStart","The Coin allowance window starts with your first use");
    const date = resetTime(resetAt);
    return date ? tx("resets","Resets {date}",{date}) : tx("resetUnknown","Reset time unavailable");
  }

  function requestLabel(quota) {
    if (!quota) return tx("noDetails","Kerjayaku AI usage details unavailable");
    const remaining = Math.max(0, Math.floor(Number(quota.remaining) || 0));
    return `${remaining} Coin`;
  }

  function exhaustedMessage(quota) {
    if(quota?.renewable===false)return tx("fixedShort","This action needs more Coin than your allowance contains. Your AI allowance does not renew automatically. Saved Coin are used after base Coin.");
    const date = (quota?.resetAt && resetTime(quota.resetAt)) || tx("nextWindow","when the next allowance window begins");
    return tx("renewShort","This action needs more Coin than are available. Your AI allowance renews {date}. Saved Coin are used after base Coin.",{date});
  }

  async function loadStatus({ force = false } = {}) {
    if (force && statusPromise && Date.now() - statusRequestedAt < 5000) return statusPromise;
    if (force) statusPromise = null;
    if (statusPromise) return statusPromise;
    statusRequestedAt = Date.now();
    statusPromise = Api.getAIStatus()
      .then((result) => {
        availability = {
          loaded: true,
          enabled: result.success === true && result.enabled === true,
          quota: result.quota || null,
          costs: result.costs || {}, assistance: result.assistance || {},
        };
        if (result.success !== true) statusPromise = null;
        document.querySelectorAll('.ai-section-assist').forEach(updateCard);
        window.dispatchEvent(new CustomEvent('regen:ai-status', { detail: availability }));
        return availability;
      })
      .catch(() => {
        availability = { loaded: true, enabled: false, quota: null };
        statusPromise = null;
        document.querySelectorAll('.ai-section-assist').forEach(updateCard);
        window.dispatchEvent(new CustomEvent('regen:ai-status', { detail: availability }));
        return availability;
      });
    return statusPromise;
  }

  function setQuota(quota, { broadcast = true } = {}) {
    if (!quota) return;
    availability.quota = quota;
    document.querySelectorAll('.ai-section-assist').forEach(updateCard);
        window.dispatchEvent(new CustomEvent('regen:ai-status', { detail: availability }));
    if (broadcast) {
      try {
        localStorage.setItem(QUOTA_SYNC_KEY, JSON.stringify({ quota, at: Date.now() }));
      } catch (error) {
        // STATUS REMAINS CORRECT IN THIS TAB WHEN STORAGE IS UNAVAILABLE.
      }
    }
  }

  function scheduleStatusRefresh() {
    if (document.hidden) return;
    clearTimeout(refreshTimer);
    refreshTimer = setTimeout(() => loadStatus({ force: true }), 250);
  }

  function updateCard(card) {
    const button = card.querySelector('.ai-section-request');
    const token = card.querySelector('.ai-token-badge');
    const refill = card.querySelector('.ai-token-refill');
    const regenerate = card.querySelector('.ai-regenerate');
    const hasQuota = availability.quota !== null
      && Number.isFinite(Number(availability.quota?.remaining));
    if (token) {
      token.textContent = !availability.loaded
        ? ReGenText.get('studio.aiChecking')
        : !availability.enabled
          ? ReGenText.get('studio.aiUnavailable')
          : requestLabel(availability.quota);
    }
    if (refill) {
      refill.textContent = !availability.loaded
        ? ''
        : !availability.enabled
          ? tx("tryLater","Try again later")
          : hasQuota
            ? (availability.quota.renewable===false?tx("fixedAllowance","Fixed base allowance"):formatReset(availability.quota.resetAt))
            : tx("detailsLater","Usage details are temporarily unavailable");
    }
    const cost = Number(availability.quota?.costs?.refine ?? availability.costs?.refine ?? 1);
    window.ReGenTokens?.setAiCosts({refine:cost});
    const access = window.ReGenTokens?.getPrice('ai_refine')?.accessState;
    const needsPackage = access === 'locked' || access === 'exhausted';
    const exhausted = access !== 'included' && hasQuota && Number(availability.quota.remaining) < cost;
    const disabled = card.getAttribute('aria-busy') === 'true'
      || (!needsPackage && (!availability.loaded || !availability.enabled || exhausted));
    if (button && button.dataset.loading !== 'true') button.disabled = disabled;
    if (regenerate && regenerate.dataset.loading !== 'true') regenerate.disabled = disabled;
    if (button) {
      button.title = !availability.loaded
        ? tx("checking","Checking…")
        : !availability.enabled
          ? ReGenText.get('studio.aiUnavailable')
          : exhausted
            ? exhaustedMessage(availability.quota)
            : tx("usesCoin","Uses {count} Coin on success. Errors cost nothing.",{count:cost});
      if (button.dataset.loading !== 'true') window.ReGenTokens?.bind(button,'ai_refine',ReGenText.get('studio.aiRefineAction'));
    }
  }

  function setStatus(card, message = '', type = '') {
    const status = card.querySelector('.ai-section-status');
    if (!status) return;
    status.textContent = message;
    status.className = `ai-section-status${type ? ` is-${type}` : ''}`;
  }

  function setLoading(card, loading) {
    const button = card.querySelector('.ai-section-request');
    if (!button) return;
    card.querySelectorAll('.ai-section-request, .ai-regenerate').forEach((control) => {
      control.dataset.loading = String(loading);
      control.disabled = loading;
    });
    button.querySelector('.button-label').textContent = ReGenText.get(loading ? 'studio.aiWorking' : 'studio.aiRefineAction');
    card.setAttribute('aria-busy', String(loading));
    if (!loading) updateCard(card);
  }

  function setResultExpanded(card, expanded) {
    card.querySelector('.ai-section-result')?.classList.toggle('hidden', !expanded);
    card.querySelector('.ai-section-request')?.setAttribute('aria-expanded', String(expanded));
  }

  function setField(field, next) {
    if (!field || typeof next !== 'string' || !next.trim()) return;
    field.value = next;
    window.ZeekeSafe?.setCleanValue(field);
    field.dispatchEvent(new Event('input', { bubbles: true }));
  }

  function change(label, field, after) {
    const before = clean(field?.value, field?.tagName === 'TEXTAREA');
    const next = clean(after, field?.tagName === 'TEXTAREA');
    if (!field || !next || before === next) return null;
    return { label, field, before, after: next, apply: () => {
      if (!field.isConnected || clean(field.value, field.tagName === 'TEXTAREA') !== before) return false;
      setField(field, next);
      return true;
    } };
  }

  function pointChange(label, field, index, after) {
    if (!field) return null;
    const before = ReGenPoints.lines(field.value)[index];
    const next = clean(after);
    if (!before || !next || before === next) return null;
    return {label, field, before, after:next, apply:() => {
      if (!field.isConnected) return false;
      const lines = ReGenPoints.lines(field.value);
      // DO NOT OVERWRITE A POINT EDITED WHILE AN AI SUGGESTION WAS PENDING.
      if (lines[index] !== before) return false;
      lines[index] = next;
      field.value = ReGenPoints.format(lines);
      field.dispatchEvent(new Event('input', {bubbles:true}));
      return true;
    }};
  }

  function collectChanges(root, section, suggestion) {
    const changes = [];
    const labelFor = name => ReGenText.get('section.' + name);
    if (section === 'summary') {
      const item = change(labelFor(section), root.querySelector('#s-summary'), suggestion.summary);
      return item ? [item] : [];
    }

    if (['experience', 'projects', 'extracurricular'].includes(section)) {
      const cards = section === 'experience'
        ? root.querySelectorAll('#exp-list .entry-card')
        : section === 'projects'
          ? root.querySelectorAll('#proj-list .entry-card')
          : root.querySelectorAll('#extra-list .entry-card');
      const bulletSelector = section === 'experience'
        ? '.exp-bullet-input'
        : section === 'projects'
          ? '.proj-bullet-input'
          : '.extra-bullet-input';
      const sectionLabel = labelFor(section);
      const pointLabel = ReGenText.get('refine.point');
      (suggestion.entries || []).forEach((entry) => {
        const card = cards[Number(entry.index)];
        if (!card) return;
        const bullets = card.querySelectorAll(bulletSelector);
        (entry.bullets || []).forEach((bullet) => {
          const item = pointChange(
            `${sectionLabel} ${Number(entry.index) + 1} · ${pointLabel} ${Number(bullet.index) + 1}`,
            bullets[0], Number(bullet.index),
            bullet.text
          );
          if (item) changes.push(item);
        });
      });
      return changes;
    }

    if (section === 'skills') {
      const skills = suggestion.skills || {};
      [
        [tx("technical","Technical skills"), '#sk-tech', skills.technical],
        [tx("software","Software / tools"), '#sk-soft', skills.software],
        [tx("interpersonal","Interpersonal skills"), '#sk-inter', skills.interpersonal],
        [tx("languages","Languages"), '#sk-lang', skills.language],
      ].forEach(([label, selector, next]) => {
        const item = change(label, root.querySelector(selector), next);
        if (item) changes.push(item);
      });
      const customCards = root.querySelectorAll('.custom-skill-category');
      (skills.custom || []).forEach((item) => {
        const card = customCards[Number(item.index)];
        const next = change(
          item.label || tx("customGroup","Custom skill group {number}",{number:Number(item.index) + 1}),
          card?.querySelector('.custom-skill-value'),
          item.value
        );
        if (next) changes.push(next);
      });
      return changes;
    }

    const fields = root.querySelectorAll(section === 'achievements' ? '.ach-input' : '.cert-input');
    const label = labelFor(section);
    (suggestion.items || []).forEach((item) => {
      const next = pointChange(`${label} ${Number(item.index) + 1}`, fields[0], Number(item.index), item.text);
      if (next) changes.push(next);
    });
    return changes;
  }

  function renderSuggestion(card, root, section, suggestion, original) {
    const panel = card.querySelector('.ai-section-result');
    const list = card.querySelector('.ai-change-list');
    if (!panel || !list) return;
    const t = key => ReGenText.get('refine.' + key);
    const changes = collectChanges(root, section, suggestion).filter(item => original.get(item.field) === item.field.value);
    list.replaceChildren();
    if (!changes.length) {
      setResultExpanded(card, false);
      setStatus(card, t('noChanges'));
      return;
    }

    const selections = changes.map((item) => {
      const row = document.createElement('article');
      row.className = 'ai-change-item';
      const title = document.createElement('label');
      title.className = 'ai-change-label';
      const choice = document.createElement('input');
      choice.type = 'checkbox';
      choice.checked = changes.length === 1;
      title.append(choice, document.createTextNode(item.label));
      const comparison = document.createElement('div');
      comparison.className = 'ai-change-comparison';
      const before = document.createElement('div');
      before.className = 'ai-change-before';
      before.innerHTML = '<span></span><p></p>';
      before.firstElementChild.textContent = t('current');
      before.querySelector('p').textContent = item.before || t('blank');
      const after = document.createElement('div');
      after.className = 'ai-change-after';
      after.innerHTML = '<span></span><p></p>';
      after.firstElementChild.textContent = t('suggested');
      after.querySelector('p').textContent = item.after;
      comparison.append(before, after);
      row.append(title, comparison);
      list.appendChild(row);
      return {item, choice};
    });

    setResultExpanded(card, true);
    setStatus(card, t('choose'), 'success');
    const apply = card.querySelector('.ai-apply-all');
    if (apply) {
      const updateSelection = () => { apply.disabled = !selections.some(({choice}) => choice.checked); };
      list.onchange = updateSelection;
      updateSelection();
      apply.onclick = () => {
        const selected = selections.filter(({choice}) => choice.checked);
        const applied = selected.filter(({item}) => item.apply()).length;
        setResultExpanded(card, false);
        setStatus(card, t(applied === selected.length ? 'applied' : applied ? 'partiallyApplied' : 'stale'), applied ? 'success' : 'error');
        card.querySelector('.ai-section-request')?.focus();
      };
    }
  }

  async function requestSuggestion(card, root, section) {
    if (card.getAttribute('aria-busy') === 'true') return;
    const button = card.querySelector('.ai-section-request');
    if (button?.disabled && button.dataset.loading !== 'true') {
      if (availability.quota?.exhausted) setStatus(card, exhaustedMessage(availability.quota), 'error');
      return;
    }
    setLoading(card, true);
    setStatus(card, tx("reviewing","Reviewing this section..."));
    setResultExpanded(card, false);
    const data = buildSectionData(root, section);
    const original = new Map([...root.querySelectorAll('input,textarea')].map(field => [field, field.value]));
    const result = await Api.suggestResumeSection({
      section,
      data,
      expectedCost: Number(availability.quota?.costs?.refine ?? availability.costs?.refine ?? 1),
      previousSuggestion: card._regenSuggestion || null,
    });
    setLoading(card, false);
    if (result.quota) setQuota(result.quota);
    if (!result.success || !result.suggestion) {
      const quotaExhausted = result.quota
        && Number(result.quota.remaining) < Number(result.quota.costs?.refine ?? 1);
      const message = result.status === 429 && quotaExhausted
        ? exhaustedMessage(result.quota)
        : result.message || tx("noSuggestion","Kerjayaku AI could not create a suggestion. Please try again.");
      setStatus(card, message, 'error');
      return;
    }
    card._regenSuggestion = result.suggestion;
    if (card.isConnected) renderSuggestion(card, root, section, result.suggestion, original);
  }

  function createCard(root, section) {
    const card = document.createElement('section');
    card.className = 'ai-section-assist';
    card.dataset.aiSection = section;
    card.setAttribute('aria-busy', 'false');
    const resultId = `ai-section-result-${section}`;
    const resultTitleId = `ai-section-result-title-${section}`;
    card.innerHTML = `
      <div class="ai-section-toolbar">
        <div class="ai-section-heading">
          <span class="ai-section-icon">${ReGenIcons.icon('sparkles')}</span>
          <h3>${ZeekeSafe.attr(ReGenText.get('studio.aiDesk'))}</h3>
        </div>
        <div class="ai-section-controls">
          <details class="ai-token-summary">
            <summary class="ai-token-badge">${tx("balance","AI balance")}</summary>
            <span class="ai-token-refill"></span>
          </details>
        </div>
      </div>
      <div class="ai-desk-actions"><div class="ai-refine-row">
          <button type="button" class="desk-command ai-section-request" aria-controls="${resultId}" aria-expanded="false" disabled>
            ${ReGenIcons.icon('edit')}<span class="desk-command-copy"><strong class="button-label">${ReGenText.get('studio.aiRefineAction')}</strong><small>${ReGenText.get('studio.aiRefineHint')}</small></span>
          </button>
      </div></div>
      <p class="ai-desk-unavailable">${ZeekeSafe.attr(ReGenText.get('studio.aiDeskOff'))}</p>
      <p class="ai-section-status" role="status"></p>
      <div class="ai-section-result hidden" id="${resultId}" role="region" aria-labelledby="${resultTitleId}">
        <div class="ai-result-head">
          <h4 id="${resultTitleId}">${ReGenText.get('refine.review')}</h4>
        </div>
        <div class="ai-change-list"></div>
        <div class="ai-result-actions">
          <button type="button" class="btn btn-primary ai-apply-all" disabled>${ReGenText.get('refine.applySelected')}</button>
          <button type="button" class="btn btn-secondary ai-regenerate">${ReGenIcons.icon('retry')} ${tx("regenerate","Regenerate")}</button>
          <button type="button" class="btn btn-ghost ai-dismiss">${tx("keep","Keep current")}</button>
        </div>

      </div>`;
    card.querySelector('.ai-section-request')?.addEventListener('click', () => requestSuggestion(card, root, section));
    card.querySelector('.ai-regenerate')?.addEventListener('click', () => requestSuggestion(card, root, section));
    card.querySelector('.ai-dismiss')?.addEventListener('click', () => {
      setResultExpanded(card, false);
      setStatus(card, tx("kept","Current wording kept."));
      card.querySelector('.ai-section-request')?.focus();
    });
    if (!SUPPORTED.has(section)) card.querySelectorAll('.ai-refine-row,.ai-section-result').forEach(element => { element.hidden = true; });
    window.ReGenAssist?.bind(card, root, section);
    updateCard(card);
    return card;
  }

  function bind(root = document, section = '') {
    if ((!SUPPORTED.has(section) && !window.ReGenAssist?.supported.has(section)) || root.querySelector('.ai-section-assist')) return;
    const body = root.querySelector('.form-body');
    if (!body) return;
    // Every section shows the desk in the same place: after the writing guide,
    // outside the section's form card, so single-field and list sections match.
    body.before(createCard(root, section));
    loadStatus();
  }

  window.addEventListener('storage', (event) => {
    if (event.key !== QUOTA_SYNC_KEY || !event.newValue) return;
    try {
      const payload = JSON.parse(event.newValue);
      if (payload?.quota) setQuota(payload.quota, { broadcast: false });
    } catch (error) {
      scheduleStatusRefresh();
    }
  });
  window.addEventListener('focus', scheduleStatusRefresh);
  window.addEventListener('regen:prices-updated',scheduleStatusRefresh);
  document.addEventListener('visibilitychange', scheduleStatusRefresh);

  return { bind, loadStatus, setQuota };
})();
