/* Admin redesign: menus (account, appearance) and the command menu. Pages and actions come from the real
   navigation registry and the signed-in administrator's permissions; nothing here grants or implies access. */
window.ReGenAdminShellUI = ({show, pages, icon, safe, actions}) => {
  const tx = (key, fallback) => ReGenText.get('shell.' + key, fallback);

  /* ---------- Menus ---------- */
  const menus = [];
  function menu(button, panel, {placeFocus = true} = {}) {
    const items = () => [...panel.querySelectorAll('[role^="menuitem"], .language-link')].filter(item => item.getClientRects().length);
    const open = (focusFirst = false) => {
      menus.forEach(other => other !== api && other.close(false));
      panel.hidden = false;
      button.setAttribute('aria-expanded', 'true');
      if (focusFirst && placeFocus) (panel.querySelector('[aria-checked="true"]') || items()[0])?.focus();
    };
    const close = (returnFocus = true) => {
      if (panel.hidden) return;
      panel.hidden = true;
      button.setAttribute('aria-expanded', 'false');
      if (returnFocus) button.focus();
    };
    const api = {open, close, panel, button};
    button.addEventListener('click', () => panel.hidden ? open(false) : close(false));
    button.addEventListener('keydown', event => {
      if (['ArrowDown', 'ArrowUp'].includes(event.key) || ((event.key === 'Enter' || event.key === ' ') && panel.hidden)) { event.preventDefault(); open(true); }
    });
    panel.addEventListener('keydown', event => {
      const list = items();
      const index = list.indexOf(document.activeElement);
      if (event.key === 'Escape') { event.preventDefault(); close(); }
      else if (event.key === 'ArrowDown') { event.preventDefault(); list[(index + 1) % list.length]?.focus(); }
      else if (event.key === 'ArrowUp') { event.preventDefault(); list[(index - 1 + list.length) % list.length]?.focus(); }
      else if (event.key === 'Home') { event.preventDefault(); list[0]?.focus(); }
      else if (event.key === 'End') { event.preventDefault(); list.at(-1)?.focus(); }
      else if (event.key === 'Tab') close(false);
    });
    panel.addEventListener('click', event => { if (event.target.closest('[role^="menuitem"], .language-link')) setTimeout(() => close(false), 0); });
    menus.push(api);
    return api;
  }
  document.addEventListener('pointerdown', event => {
    for (const item of menus) if (!item.panel.hidden && !item.panel.contains(event.target) && !item.button.contains(event.target)) item.close(false);
  });
  const themeMenu = menu(document.getElementById('k-theme-button'), document.getElementById('k-theme-menu'));

  /* Appearance: theme.js applies and (with preference consent) remembers the choice. The menu mirrors its state. */
  const choices = [...themeMenu.panel.querySelectorAll('[data-appearance-choice]')];
  const storedChoice = () => {
    try { const saved = localStorage.getItem('regen:appearance'); if (['light', 'dark', 'system'].includes(saved) && window.ReGenPrivacy?.get().preferences) return saved; } catch {}
    return document.documentElement.dataset.defaultAppearance === 'light' ? 'light' : 'system';
  };
  const markChoice = value => choices.forEach(button => button.setAttribute('aria-checked', String(button.dataset.appearanceChoice === value)));
  const rememberNote = document.getElementById('k-remember-note');
  const syncRemember = () => { if (rememberNote) rememberNote.hidden = window.ReGenPrivacy?.get().preferences === true; };
  markChoice(storedChoice());
  window.addEventListener('regen:appearance', event => markChoice(event.detail?.preference));
  // Once preference storage is allowed, keep the choice made before it.
  window.addEventListener('regen:privacy', event => {
    syncRemember();
    if (event.detail?.preferences) choices.find(button => button.getAttribute('aria-checked') === 'true')?.click();
  });
  window.addEventListener('DOMContentLoaded', syncRemember);
  syncRemember();
  const account = menu(document.getElementById('k-account-button'), document.getElementById('k-account-menu'));
  account.panel.querySelectorAll('[data-view-link]').forEach(link => link.addEventListener('click', event => {
    if (event.button || event.metaKey || event.ctrlKey || event.shiftKey) return;
    event.preventDefault();
    show(link.dataset.viewLink, true);
  }));

  /* ---------- Command menu ---------- */
  const dialog = document.getElementById('k-command');
  const input = document.getElementById('k-command-input');
  const list = document.getElementById('k-command-list');
  const opener = document.getElementById('k-search-open');
  const mac = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);
  document.getElementById('k-search-kbd').textContent = mac ? '⌘ K' : 'Ctrl K';
  let options = [];
  let active = 0;
  const normalise = value => String(value).toLocaleLowerCase(ReGenText.locale).normalize('NFD').replace(/[̀-ͯ]/g, '');
  const highlight = (label, query) => {
    if (!query) return safe(label);
    const at = normalise(label).indexOf(query);
    return at < 0 ? safe(label) : safe(label.slice(0, at)) + '<mark>' + safe(label.slice(at, at + query.length)) + '</mark>' + safe(label.slice(at + query.length));
  };
  function score(entry, query) {
    if (!query) return 1;
    const label = normalise(entry.label), context = normalise(entry.context || '');
    if (label.startsWith(query)) return 4;
    if (label.split(/\s+/).some(word => word.startsWith(query))) return 3;
    if (label.includes(query)) return 2;
    return context.includes(query) ? 1 : 0;
  }
  function render() {
    const query = normalise(input.value.trim());
    const groups = [[tx('pages', 'Pages'), pages()], [tx('actions', 'Actions'), actions()]];
    options = [];
    let html = '';
    for (const [title, entries] of groups) {
      const matches = entries.map(entry => ({entry, rank: score(entry, query)})).filter(item => item.rank > 0).sort((a, b) => b.rank - a.rank).map(item => item.entry);
      if (!matches.length) continue;
      html += `<p class="k-command-group" role="presentation">${safe(title)}</p>`;
      for (const entry of matches) {
        const id = 'k-cmd-' + options.length;
        options.push(entry);
        html += `<div class="k-command-option" role="option" id="${id}" data-index="${options.length - 1}" aria-selected="false"><span data-icon>${icon(entry.icon)}</span><span>${highlight(entry.label, query)}</span>${entry.context ? `<small>${safe(entry.context)}</small>` : ''}</div>`;
      }
    }
    list.innerHTML = html || `<p class="k-command-empty" role="status">${safe(tx('noResults', 'Nothing matches “{query}”.').replace('{query}', input.value.trim()))}</p>`;
    select(0);
  }
  function select(index) {
    active = Math.max(0, Math.min(options.length - 1, index));
    list.querySelectorAll('[role="option"]').forEach(option => option.setAttribute('aria-selected', String(Number(option.dataset.index) === active)));
    const current = list.querySelector(`[data-index="${active}"]`);
    if (current) { input.setAttribute('aria-activedescendant', current.id); current.scrollIntoView({block: 'nearest'}); }
    else input.removeAttribute('aria-activedescendant');
  }
  function run(index) {
    const entry = options[index];
    if (!entry) return;
    dialog.close();
    entry.run();
  }
  function openCommand() {
    if (dialog.open) return;
    input.value = '';
    render();
    dialog.showModal();
    input.focus();
  }
  input.addEventListener('input', render);
  input.addEventListener('keydown', event => {
    if (event.key === 'ArrowDown') { event.preventDefault(); select(active + 1 >= options.length ? 0 : active + 1); }
    else if (event.key === 'ArrowUp') { event.preventDefault(); select(active - 1 < 0 ? options.length - 1 : active - 1); }
    else if (event.key === 'Enter') { event.preventDefault(); run(active); }
  });
  list.addEventListener('pointermove', event => { const option = event.target.closest('[role="option"]'); if (option && Number(option.dataset.index) !== active) select(Number(option.dataset.index)); });
  list.addEventListener('click', event => { const option = event.target.closest('[role="option"]'); if (option) run(Number(option.dataset.index)); });
  dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
  dialog.addEventListener('close', () => opener.focus({preventScroll: true}));
  opener.addEventListener('click', openCommand);
  document.addEventListener('keydown', event => {
    if ((event.metaKey || event.ctrlKey) && !event.altKey && event.key.toLowerCase() === 'k') {
      // Only when no other modal task is open, so a form in progress keeps the keyboard.
      if (document.querySelector('dialog[open]:not(#k-command)')) return;
      event.preventDefault();
      dialog.open ? dialog.close() : openCommand();
    }
  });

  return {closeMenus: () => menus.forEach(item => item.close(false)), openCommand};
};
