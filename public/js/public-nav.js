'use strict';
/* Mobile menu for the shared public header. */
(() => {
  const header = document.querySelector('[data-pub-header]');
  if (header) {
    const mark = () => header.classList.toggle('is-scrolled', window.scrollY > 12);
    addEventListener('scroll', mark, {passive: true});
    mark();
  }
  const button = document.querySelector('.pub-menu-toggle');
  const panel = document.querySelector('#landing-navigation');
  if (!button || !panel) return;
  const narrow = matchMedia('(max-width: 940px)');
  header?.classList.add('is-ready');
  const grab = panel.querySelector('.pub-sheet-grab');
  const setMenu = (open, restoreFocus = false) => {
    const wasOpen = button.getAttribute('aria-expanded') === 'true';
    button.setAttribute('aria-expanded', String(open));
    const sheet = open && narrow.matches;
    header?.classList.toggle('is-open', sheet);
    button.querySelector('path')?.setAttribute('d', sheet ? 'M6 6l12 12M18 6L6 18' : 'M4 8h16M4 16h16');
    document.documentElement.classList.toggle('pub-lock', sheet);
    panel.inert = narrow.matches && !open;
    if (sheet) setTimeout(() => panel.querySelector('.pub-nav a')?.focus({preventScroll: true}), 340);
    if (wasOpen && !open) window.dispatchEvent(new CustomEvent('regen:menu-open', {detail: {owner: 'landing'}}));
    if (restoreFocus) button.focus();
  };
  setMenu(false);
  button.addEventListener('click', () => setMenu(button.getAttribute('aria-expanded') === 'false'));
  panel.addEventListener('click', event => { if (narrow.matches && event.target.closest('a')) setMenu(false); });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && button.getAttribute('aria-expanded') === 'true' && !event.target.closest?.('.appearance-panel')) {
      event.preventDefault();
      setMenu(false, true);
    }
  });
  document.addEventListener('click', event => {
    if (!button.contains(event.target) && !panel.contains(event.target) && !event.target.closest?.('.appearance-panel')) setMenu(false);
  });
  narrow.addEventListener('change', () => setMenu(false));
  // The sheet can be pulled down to close it.
  let startY = 0, dragging = false;
  grab?.addEventListener('click', () => setMenu(false, true));
  grab?.addEventListener('pointerdown', event => { startY = event.clientY; dragging = true; panel.style.transition = 'none'; grab.setPointerCapture(event.pointerId); });
  grab?.addEventListener('pointermove', event => { if (dragging) panel.style.transform = 'translateY(' + Math.max(0, event.clientY - startY) + 'px)'; });
  const release = event => {
    if (!dragging) return;
    dragging = false;
    const moved = event.clientY - startY;
    panel.style.transition = '';
    panel.style.transform = '';
    if (moved > 70) setMenu(false, true);
  };
  grab?.addEventListener('pointerup', release);
  grab?.addEventListener('pointercancel', release);
})();
