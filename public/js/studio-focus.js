/* Focus mode is a view preference for the open editor.
   It keeps the document, the current section and Save; everything else steps back.
   The choice lasts for this tab, Esc leaves it, and the change is announced. */
(() => {
  const button = document.querySelector('[data-studio-focus]');
  if (!button) return;
  const key = 'regen-studio-focus';
  const label = button.querySelector('.sr-only');
  const text = (name, fallback) => window.ReGenText?.get(name, fallback) || fallback;
  const announcer = document.createElement('p');
  announcer.className = 'sr-only';
  announcer.setAttribute('role', 'status');
  document.body.append(announcer);

  function apply(active, { announce = true, remember = true } = {}) {
    document.body.classList.toggle('studio-focus-mode', active);
    button.setAttribute('aria-pressed', String(active));
    const name = active ? text('studio.focusExit', 'Exit focus') : text('studio.focus', 'Focus mode');
    button.title = active ? `${name} (Esc)` : name;
    if (label) label.textContent = name;
    if (remember) { try { sessionStorage.setItem(key, active ? '1' : '0'); } catch {} }
    if (announce) announcer.textContent = active ? text('studio.focusOn', 'Focus mode on. Press Esc to exit.') : text('studio.focusOff', 'Focus mode off.');
    document.dispatchEvent(new CustomEvent('regen:studio-focus', { detail: { active } }));
  }

  button.addEventListener('click', () => apply(!document.body.classList.contains('studio-focus-mode')));

  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape' || event.defaultPrevented || !document.body.classList.contains('studio-focus-mode')) return;
    // Esc belongs to open dialogs, menus and pickers first.
    if (document.querySelector('dialog[open], [aria-haspopup][aria-expanded="true"]')) return;
    apply(false);
    button.focus({ preventScroll: true });
  });

  let restored = false;
  try { restored = sessionStorage.getItem(key) === '1'; } catch {}
  if (restored) apply(true, { announce: false, remember: false });
})();
