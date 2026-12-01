/* Admin interface enhancements, applied to whatever a module renders (pages and modals).
   Presentation only: every native control stays in the form and remains the source of truth, so module code,
   validation and submitted values are unchanged.
   - Switch groups: consecutive switches become a 2–3 column grid of setting tiles on wide screens.
   - Number fields: − / + steppers that respect min, max, step and disabled.
   - Short choices: a select with 2–4 short options gains a segmented control that drives the select.
   - Text areas: grow with their content and show a character count near the limit.
   - Password fields: a show/hide button.
   - Long tables: pages of 15 rows with a pager, unless the module already pages them on the server. */
window.ReGenAdminEnhance = (() => {
  const text = (key, fallback) => window.ReGenText?.get(key, fallback) ?? fallback;
  const PAGE_SIZE = 15;
  const fire = (element, ...types) => types.forEach(type => element.dispatchEvent(new Event(type, {bubbles: true})));
  const make = (tag, className, html = '') => { const node = document.createElement(tag); if (className) node.className = className; if (html) node.innerHTML = html; return node; };

  /* Switch groups */
  function groupSwitches(scope) {
    scope.querySelectorAll('label.k-check.form-switch:not([data-k-grouped])').forEach(first => {
      if (first.closest('.k-switch-grid, .k-table, .k-matrix, .k-tiers')) { first.dataset.kGrouped = '1'; return; }
      const run = [first];
      let next = first.nextElementSibling;
      while (next && next.matches('label.k-check.form-switch')) { run.push(next); next = next.nextElementSibling; }
      run.forEach(item => { item.dataset.kGrouped = '1'; });
      const grid = make('div', 'k-switch-grid' + (run.length === 1 ? ' is-single' : ''));
      first.before(grid);
      grid.append(...run);
    });
  }

  /* Number steppers */
  function steppers(scope) {
    scope.querySelectorAll('input.form-control[type="number"]:not([data-k-stepper])').forEach(input => {
      input.dataset.kStepper = '1';
      if (input.closest('.k-table, .k-rules, .k-filter-grid')) return;
      const wrap = make('div', 'k-stepper');
      input.before(wrap);
      const minus = make('button', 'k-step', '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 12h12"/></svg>');
      const plus = make('button', 'k-step', '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M6 12h12"/></svg>');
      [minus, plus].forEach(button => { button.type = 'button'; button.tabIndex = -1; });
      minus.setAttribute('aria-label', text('shell.decrease', 'Decrease'));
      plus.setAttribute('aria-label', text('shell.increase', 'Increase'));
      wrap.append(minus, input, plus);
      const nudge = direction => {
        if (input.disabled || input.readOnly) return;
        try { direction > 0 ? input.stepUp() : input.stepDown(); }
        catch { input.value = String((Number(input.value) || 0) + direction * (Number(input.step) || 1)); }
        fire(input, 'input', 'change');
      };
      minus.addEventListener('click', () => nudge(-1));
      plus.addEventListener('click', () => nudge(1));
      const sync = () => {
        const value = Number(input.value), min = input.min === '' ? -Infinity : Number(input.min), max = input.max === '' ? Infinity : Number(input.max);
        minus.disabled = input.disabled || input.readOnly || (input.value !== '' && value <= min);
        plus.disabled = input.disabled || input.readOnly || (input.value !== '' && value >= max);
        wrap.classList.toggle('is-disabled', input.disabled);
      };
      sync();
      input.addEventListener('input', sync);
      input.form?.addEventListener('input', () => requestAnimationFrame(sync));
      input.form?.addEventListener('change', () => requestAnimationFrame(sync));
      new MutationObserver(sync).observe(input, {attributes: true, attributeFilter: ['disabled', 'readonly', 'min', 'max']});
    });
  }

  /* Segmented control for short selects */
  function segments(scope) {
    scope.querySelectorAll('select.form-select:not([data-k-segment])').forEach(select => {
      select.dataset.kSegment = '1';
      const options = [...select.options];
      const labels = options.map(option => option.textContent.trim());
      if (select.multiple || select.closest('.k-table, .k-rules, .k-filter-grid, .k-filter, .k-toolbar, .k-inline-field, .k-period')
        || options.length < 2 || options.length > 4 || labels.some(label => !label || label.length > 22) || labels.join('').length > 56
        || options.some(option => option.value === '' && option.disabled)) return;
      const group = make('div', 'k-segmented k-choice');
      group.setAttribute('role', 'radiogroup');
      const label = select.id && select.form?.querySelector(`label[for="${CSS.escape(select.id)}"]`);
      if (label) { label.id ||= select.id + '-label'; group.setAttribute('aria-labelledby', label.id); }
      const buttons = options.map((option, index) => {
        const button = make('button');
        button.type = 'button';
        button.textContent = labels[index];
        button.setAttribute('role', 'radio');
        button.addEventListener('click', () => {
          if (select.disabled || option.disabled || select.value === option.value) return;
          select.value = option.value;
          fire(select, 'input', 'change');
          sync();
        });
        group.append(button);
        return button;
      });
      group.addEventListener('keydown', event => {
        if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) return;
        event.preventDefault();
        const enabled = buttons.filter(button => !button.disabled);
        const index = enabled.indexOf(document.activeElement);
        const next = enabled[(index + (['ArrowRight', 'ArrowDown'].includes(event.key) ? 1 : -1) + enabled.length) % enabled.length];
        next?.focus(); next?.click();
      });
      const sync = () => buttons.forEach((button, index) => {
        const on = options[index].selected;
        button.setAttribute('aria-checked', String(on));
        button.setAttribute('aria-pressed', String(on));
        button.tabIndex = on ? 0 : -1;
        button.disabled = select.disabled || options[index].disabled;
      });
      select.after(group);
      select.classList.add('k-proxied');
      select.setAttribute('aria-hidden', 'true');
      select.tabIndex = -1;
      sync();
      select.addEventListener('change', sync);
      select.form?.addEventListener('reset', () => setTimeout(sync));
      select.form?.addEventListener('change', () => requestAnimationFrame(sync));
      new MutationObserver(sync).observe(select, {attributes: true, attributeFilter: ['disabled']});
    });
  }

  /* Text areas */
  function textareas(scope) {
    scope.querySelectorAll('textarea.form-control:not([data-k-area])').forEach(area => {
      area.dataset.kArea = '1';
      const fit = () => { area.style.height = 'auto'; area.style.height = Math.min(area.scrollHeight + 2, 480) + 'px'; };
      area.addEventListener('input', fit);
      requestAnimationFrame(fit);
      const max = Number(area.getAttribute('maxlength'));
      if (max >= 80) {
        const count = make('span', 'k-count-hint');
        count.setAttribute('aria-hidden', 'true');
        const update = () => { count.textContent = `${area.value.length} / ${max}`; count.classList.toggle('is-near', area.value.length > max * .9); };
        update();
        area.addEventListener('input', update);
        area.after(count);
      }
    });
  }

  /* Password reveal */
  function passwords(scope) {
    scope.querySelectorAll('input.form-control[type="password"]:not([data-k-reveal])').forEach(input => {
      input.dataset.kReveal = '1';
      const wrap = make('div', 'k-password');
      input.before(wrap);
      const button = make('button', 'k-reveal', '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>');
      button.type = 'button';
      button.setAttribute('aria-label', text('login.showPassword', 'Show password'));
      button.setAttribute('aria-pressed', 'false');
      wrap.append(input, button);
      button.addEventListener('click', () => {
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(show));
        button.setAttribute('aria-label', text(show ? 'login.hidePassword' : 'login.showPassword', show ? 'Hide password' : 'Show password'));
        input.focus();
      });
    });
  }

  /* Client pages for long tables. Modules that page on the server render their own pager and are left alone.
     Rows a module hides with its own filter are not counted; paging only uses data-k-page-hidden, never "hidden".
     Every DOM write checks for a change first, so the observer that calls this never loops. */
  const pagers = new WeakMap();
  const setText = (node, value) => { if (node.textContent !== value) node.textContent = value; };
  function paginate(scope) {
    scope.querySelectorAll('table.k-table').forEach(table => {
      const body = table.tBodies[0];
      if (!body) return;
      const container = table.closest('.card, .k-sheet-body, .admin-view') || table.parentElement;
      if (container.querySelector('.k-pager:not(.k-client-pager), [data-page], .k-more')) return;
      const rows = [...body.rows].filter(row => !row.hidden);
      let state = pagers.get(table);
      if (rows.length <= PAGE_SIZE) {
        if (state) { state.nav.remove(); pagers.delete(table); }
        [...body.rows].forEach(row => { if (row.hasAttribute('data-k-page-hidden')) row.removeAttribute('data-k-page-hidden'); });
        return;
      }
      if (!state) {
        const nav = make('nav', 'k-pager k-client-pager');
        nav.setAttribute('aria-label', text('kit.pages', 'Pages'));
        const previous = make('button', 'btn btn-secondary btn-sm', text('kit.previous', 'Previous'));
        const next = make('button', 'btn btn-secondary btn-sm', text('kit.next', 'Next'));
        const status = make('span', 'k-muted');
        status.setAttribute('aria-live', 'polite');
        [previous, next].forEach(button => { button.type = 'button'; });
        nav.append(previous, status, next);
        (table.closest('.table-responsive') || table).after(nav);
        state = {nav, previous, next, status, page: 1, signature: ''};
        const move = step => { state.page += step; state.signature = ''; schedule(); table.closest('.card, .k-sheet-body')?.scrollIntoView({block: 'nearest', behavior: 'smooth'}); };
        previous.addEventListener('click', () => move(-1));
        next.addEventListener('click', () => move(1));
        pagers.set(table, state);
      }
      const pages = Math.ceil(rows.length / PAGE_SIZE);
      state.page = Math.min(Math.max(1, state.page), pages);
      const signature = rows.length + ':' + state.page + ':' + (rows[0]?.rowIndex ?? 0);
      if (signature === state.signature && state.nav.isConnected) return;
      state.signature = signature;
      rows.forEach((row, index) => {
        const off = Math.floor(index / PAGE_SIZE) + 1 !== state.page;
        if (off !== row.hasAttribute('data-k-page-hidden')) row.toggleAttribute('data-k-page-hidden', off);
      });
      setText(state.status, text('kit.pageOf', 'Page {page} of {pages}').replace('{page}', state.page).replace('{pages}', pages)
        + ' · ' + text('kit.rows', '{from}–{to} of {total}').replace('{from}', (state.page - 1) * PAGE_SIZE + 1).replace('{to}', Math.min(state.page * PAGE_SIZE, rows.length)).replace('{total}', rows.length));
      state.previous.disabled = state.page <= 1;
      state.next.disabled = state.page >= pages;
    });
  }

  /* Page-level forms: the action bar floats at the bottom while there are unsaved changes. */
  function dirtyBars(scope) {
    scope.querySelectorAll('#admin-view form:not([data-k-dirtybar])').forEach(form => {
      form.dataset.kDirtybar = '1';
      const actions = [...form.children].reverse().find(child => child.classList?.contains('k-actions'));
      if (!actions || form.closest('.k-sheet')) return;
      actions.classList.add('k-page-actions');
      actions.dataset.unsaved = text('kit.unsaved', 'Unsaved changes');
      const mark = () => form.classList.add('is-dirty');
      form.addEventListener('input', mark);
      form.addEventListener('change', event => { if (!event.target.closest('.k-filter-grid')) mark(); });
      form.addEventListener('submit', () => setTimeout(() => form.classList.remove('is-dirty'), 400));
    });
  }

  function enhance(scope = document) {
    groupSwitches(scope);
    steppers(scope);
    segments(scope);
    textareas(scope);
    passwords(scope);
    paginate(scope);
    dirtyBars(scope);
  }

  let queued = false;
  const schedule = () => { if (queued) return; queued = true; requestAnimationFrame(() => { queued = false; enhance(); }); };
  // Row filters in modules toggle the hidden attribute, so paging is recalculated when it changes.
  new MutationObserver(schedule).observe(document.body, {childList: true, subtree: true, attributes: true, attributeFilter: ['hidden']});
  enhance();
  return {enhance};
})();
