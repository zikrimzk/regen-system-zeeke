'use strict';
/* Sign-in and sign-up: a quiet carousel of phone screens. Advances by itself unless the visitor pauses it or prefers reduced motion. */
(() => {
  const root = document.querySelector('[data-ac]');
  if (!root) return;
  const slides = [...root.querySelectorAll('[data-ac-slide]')];
  const dots = [...root.querySelectorAll('[data-ac-go]')];
  const caption = root.querySelector('[data-ac-caption]');
  const toggle = root.querySelector('[data-ac-toggle]');
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  let index = 0;
  let paused = reduced.matches || document.documentElement.hasAttribute('data-reduce-effects');
  let hover = false;
  let timer = 0;
  const n = slides.length;

  dots.forEach((dot, i) => dot.setAttribute('aria-label', dot.getAttribute('aria-label').replace('{n}', String(i + 1))));
  const label = () => {
    toggle.setAttribute('aria-label', paused ? toggle.dataset.play : toggle.dataset.pause);
    toggle.classList.toggle('is-paused', paused);
  };

  const show = next => {
    index = (next + n) % n;
    slides.forEach((slide, i) => {
      const offset = (i - index + n) % n;
      slide.dataset.pos = offset === 0 ? 'now' : offset === 1 ? 'next' : offset === n - 1 ? 'prev' : 'far';
      slide.setAttribute('aria-hidden', String(offset !== 0));
    });
    dots.forEach((dot, i) => dot.setAttribute('aria-current', String(i === index)));
    if (caption) caption.textContent = dots[index].dataset.label;
  };

  const schedule = () => {
    clearTimeout(timer);
    if (!paused && !hover && !document.hidden) timer = setTimeout(() => { show(index + 1); schedule(); }, 3600);
  };

  dots.forEach(dot => dot.addEventListener('click', () => { show(Number(dot.dataset.acGo)); schedule(); }));
  toggle.addEventListener('click', () => { paused = !paused; label(); schedule(); });
  root.addEventListener('pointerenter', () => { hover = true; schedule(); });
  root.addEventListener('pointerleave', () => { hover = false; schedule(); });
  root.addEventListener('focusin', () => { hover = true; schedule(); });
  root.addEventListener('focusout', () => { hover = false; schedule(); });
  document.addEventListener('visibilitychange', schedule);
  reduced.addEventListener('change', () => { paused = reduced.matches; label(); schedule(); });
  root.addEventListener('keydown', event => {
    if (event.key === 'ArrowRight') { show(index + 1); schedule(); }
    if (event.key === 'ArrowLeft') { show(index - 1); schedule(); }
  });
  let startX = 0;
  root.addEventListener('pointerdown', event => { startX = event.clientX; });
  root.addEventListener('pointerup', event => {
    const dx = event.clientX - startX;
    if (Math.abs(dx) > 40) { show(index + (dx < 0 ? 1 : -1)); schedule(); }
  });
  root.dataset.live = '';
  label();
  show(0);
  schedule();
})();
