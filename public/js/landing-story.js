'use strict';
/* Landing page motion and demos. Every section is complete without this script; the script adds playback and interaction.
   Scroll position drives --p (reveals) and --hp (hero), so motion runs forward and backward. */
(() => {
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const motionOn = () => !reduced.matches && !document.documentElement.hasAttribute('data-reduce-effects');
  const clamp = (value, low, high) => Math.min(high, Math.max(low, value));
  const vh = () => window.innerHeight || document.documentElement.clientHeight;

  const hero = document.querySelector('[data-hh]');
  const reveals = [...document.querySelectorAll('[data-lp-reveal]')];
  // Reveals are one-shot class changes handled by CSS transitions: no per-frame work while scrolling.
  if ('IntersectionObserver' in window && motionOn()) {
    for (const element of reveals) if (element.getBoundingClientRect().top < vh()) element.classList.add('is-vis');
    document.documentElement.classList.add('lp-js');
    const show = new IntersectionObserver(entries => {
      for (const entry of entries) if (entry.isIntersecting) { entry.target.classList.add('is-vis'); show.unobserve(entry.target); }
    }, {threshold: 0.1, rootMargin: '0px 0px -6% 0px'});
    reveals.forEach(element => { if (!element.classList.contains('is-vis')) show.observe(element); });
  }
  // The hero phone drifts with the scroll while the hero is on screen; one write per frame, nothing once it has left.
  let heroLive = true;
  let frame = 0;
  function update() {
    frame = 0;
    if (hero && heroLive) hero.style.setProperty('--hp', (motionOn() ? clamp(-hero.getBoundingClientRect().top / Math.max(1, hero.offsetHeight), 0, 1) : 0).toFixed(3));
  }
  const request = () => { if (!frame && heroLive) frame = requestAnimationFrame(update); };
  if (hero && 'IntersectionObserver' in window) {
    new IntersectionObserver(([entry]) => {
      heroLive = entry.isIntersecting;
      hero.classList.toggle('is-off', !heroLive);
      if (heroLive) request();
    }).observe(hero);
  }
  addEventListener('scroll', request, {passive: true});
  reduced.addEventListener('change', request);
  request();

  // Demos that play once when they scroll into view (progress ring, checklist, language bubbles).
  const demos = [...document.querySelectorAll('[data-lp-count], [data-lp-type]')];
  if (demos.length && 'IntersectionObserver' in window && motionOn()) {
    const watch = new IntersectionObserver(entries => {
      for (const entry of entries) {
        if (!entry.isIntersecting) continue;
        const target = entry.target;
        target.classList.add('is-in');
        watch.unobserve(target);
        const number = target.querySelector('[data-count]');
        if (number) {
          const end = Number(number.dataset.count);
          const start = performance.now();
          const tick = now => {
            const t = clamp((now - start) / 1500, 0, 1);
            number.textContent = Math.round(end * (1 - Math.pow(1 - t, 3))) + '%';
            if (t < 1) requestAnimationFrame(tick);
          };
          requestAnimationFrame(tick);
        }
      }
    }, {threshold: 0.3});
    for (const demo of demos) {
      if (demo.getBoundingClientRect().top < vh() * 0.7) continue;
      demo.setAttribute('data-lp-armed', '');
      const number = demo.querySelector('[data-count]');
      if (number) number.textContent = '0%';
      watch.observe(demo);
    }
  }

  // Colour and typeface demo: the sample resume changes straight away. Its extra typefaces download only when the tile is near the screen.
  for (const config of document.querySelectorAll('[data-lp-config]')) {
    if ('IntersectionObserver' in window) {
      const near = new IntersectionObserver(([entry]) => { if (entry.isIntersecting) { config.classList.add('is-fonts'); near.disconnect(); } }, {rootMargin: '600px 0px'});
      near.observe(config);
    } else config.classList.add('is-fonts');
    const doc = config.querySelector('[data-lp-doc]');
    const apply = button => {
      const group = button.closest('[role=radiogroup]');
      for (const other of group.querySelectorAll('[role=radio]')) {
        other.setAttribute('aria-checked', String(other === button));
        other.tabIndex = other === button ? 0 : -1;
      }
      const {set, value} = button.dataset;
      if (set === 'accent') doc.style.setProperty('--accent', value);
      if (set === 'font') doc.style.setProperty('--font', `"${value}"`);
    };
    config.addEventListener('click', event => {
      const button = event.target.closest('[role=radio][data-set]');
      if (button) apply(button);
    });
    config.addEventListener('keydown', event => {
      const button = event.target.closest('[role=radio][data-set]');
      if (!button) return;
      const radios = [...button.closest('[role=radiogroup]').querySelectorAll('[role=radio]')];
      const index = radios.indexOf(button);
      const next = {ArrowRight: index + 1, ArrowDown: index + 1, ArrowLeft: index - 1, ArrowUp: index - 1}[event.key];
      if (next === undefined) return;
      event.preventDefault();
      const target = radios[(next + radios.length) % radios.length];
      apply(target);
      target.focus();
    });
  }

  // Meet Mochi: the speech bubble cycles through short lines until the visitor plays with Mochi.
  const art = document.querySelector('[data-hero-mochi]');
  const bubble = document.querySelector('[data-mochi-greeting][data-cycle]');
  const play = document.querySelector('[data-mochi-play]');
  art?.addEventListener('click', () => { if (play && !play.hidden) play.click(); });
  if (bubble && motionOn()) {
    const lines = bubble.dataset.cycle.split('|').filter(Boolean);
    let index = 0;
    let touched = false;
    play?.addEventListener('click', () => { touched = true; });
    setInterval(() => {
      if (touched || document.hidden || lines.length < 2) return;
      bubble.classList.add('is-swap');
      setTimeout(() => {
        index = (index + 1) % lines.length;
        if (!touched) bubble.textContent = lines[index];
        bubble.classList.remove('is-swap');
      }, 320);
    }, 4600);
  }

  // Hero: the phone and its chips lean gently towards the pointer; Mochi waves hello.
  const stage = document.querySelector('[data-hh-stage]');
  if (stage && motionOn() && matchMedia('(hover: hover)').matches) {
    stage.addEventListener('pointermove', event => {
      const box = stage.getBoundingClientRect();
      const x = (event.clientX - box.left) / box.width - 0.5;
      const y = (event.clientY - box.top) / box.height - 0.5;
      stage.style.setProperty('--ry', (x * 10).toFixed(2));
      stage.style.setProperty('--rx', (-y * 8).toFixed(2));
      stage.style.setProperty('--px', x.toFixed(3));
      stage.style.setProperty('--py', y.toFixed(3));
    });
    stage.addEventListener('pointerleave', () => ['--ry', '--rx', '--px', '--py'].forEach(name => stage.style.setProperty(name, '0')));
  }
  const pet = document.querySelector('[data-wk-mochi]');
  if (pet && motionOn() && window.MochiAvatar) window.MochiAvatar.mount(pet).setMood('wave', 2200);

  // Meet Mochi: a chat that types a question, shows Mochi thinking, then the reply and a draft to review.
  for (const chat of document.querySelectorAll('[data-mc]')) {
    const steps = [...chat.querySelectorAll('[data-step]')];
    const field = chat.querySelector('[data-mc-field]');
    const send = chat.querySelector('.mc-send');
    if (!motionOn() || !steps.length || !field) continue;
    const text = field.dataset.text;
    const placeholder = field.dataset.placeholder;
    const mascot = document.querySelector('.mm-art');
    const nod = () => { mascot?.classList.remove('is-nod'); void mascot?.offsetWidth; mascot?.classList.add('is-nod'); };
    let visible = false;
    let run = 0;
    const wait = ms => new Promise(resolve => setTimeout(resolve, ms));
    const show = n => steps.forEach(step => step.classList.toggle('is-on', Number(step.dataset.step) <= n && !(n >= 3 && step.dataset.step === '2')));
    const reset = () => {
      show(0);
      field.textContent = placeholder;
      field.classList.add('is-ph');
      field.classList.remove('is-typing');
    };
    const play = async () => {
      const id = ++run;
      const alive = () => id === run && visible && !document.hidden;
      chat.classList.add('is-fading');
      await wait(220);
      reset();
      chat.classList.remove('is-fading');
      await wait(300);
      field.classList.remove('is-ph');
      field.classList.add('is-typing');
      field.textContent = '';
      for (let i = 1; i <= text.length && alive(); i++) { field.textContent = text.slice(0, i); field.scrollLeft = field.scrollWidth; await wait(16); }
      if (!alive()) return;
      field.classList.remove('is-typing');
      send?.classList.add('is-hit');
      await wait(160);
      send?.classList.remove('is-hit');
      field.textContent = placeholder;
      field.classList.add('is-ph');
      show(1);
      await wait(260); if (!alive()) return;
      show(2);
      await wait(750); if (!alive()) return;
      show(3);
      nod();
      await wait(550); if (!alive()) return;
      show(4);
      await wait(4200);
      if (alive()) play();
    };
    chat.classList.add('is-live');
    reset();
    if ('IntersectionObserver' in window) {
      new IntersectionObserver(([entry]) => {
        const was = visible;
        visible = entry.isIntersecting;
        if (visible && !was) play();
        if (!visible) run++;
      }, {threshold: 0.45}).observe(chat);
      document.addEventListener('visibilitychange', () => { if (!document.hidden && visible) play(); });
    } else {
      visible = true;
      play();
    }
  }

  // Assist Me / Refine Me: switches by itself while visible until the visitor chooses.
  for (const group of document.querySelectorAll('[data-kx-tabs]')) {
    const tabs = [...group.querySelectorAll('[role=tab]')];
    const caption = group.querySelector('#writing-caption');
    let chosen = false;
    let visible = false;
    const select = (tab, focus = false) => {
      for (const other of tabs) {
        const active = other === tab;
        other.setAttribute('aria-selected', String(active));
        other.tabIndex = active ? 0 : -1;
        const panel = group.querySelector('#' + other.getAttribute('aria-controls'));
        if (panel) { panel.hidden = !active; panel.classList.toggle('is-active', active); }
      }
      if (caption) caption.textContent = caption.dataset[tab.id === 'tab-refine' ? 'refine' : 'assist'] || '';
      if (focus) tab.focus();
    };
    for (const tab of tabs) {
      tab.addEventListener('click', () => { chosen = true; select(tab); });
      tab.addEventListener('keydown', event => {
        const index = tabs.indexOf(tab);
        const next = {ArrowRight: index + 1, ArrowLeft: index - 1, Home: 0, End: tabs.length - 1}[event.key];
        if (next === undefined) return;
        event.preventDefault();
        chosen = true;
        select(tabs[(next + tabs.length) % tabs.length], true);
      });
    }
    if ('IntersectionObserver' in window && motionOn()) {
      new IntersectionObserver(([entry]) => { visible = entry.isIntersecting; }, {threshold: 0.4}).observe(group);
      setInterval(() => {
        if (chosen || !visible || document.hidden) return;
        const current = tabs.findIndex(tab => tab.getAttribute('aria-selected') === 'true');
        select(tabs[(current + 1) % tabs.length]);
      }, 6500);
    }
  }

    // Product grid on phones: dots show which tile is in view and jump to a tile.
  const grid = document.querySelector('.bt-grid');
  if (grid) {
    const tiles = [...grid.querySelectorAll('.bt-tile:not(.bt-g)')];
    const dots = document.createElement('div');
    dots.className = 'bt-dots';
    dots.setAttribute('role', 'group');
    dots.setAttribute('aria-label', grid.closest('section')?.querySelector('h2')?.textContent || '');
    tiles.forEach((tile, i) => {
      const dot = document.createElement('button');
      dot.type = 'button';
      dot.className = 'bt-dot';
      dot.setAttribute('aria-label', tile.querySelector('h3')?.textContent || String(i + 1));
      dot.setAttribute('aria-current', String(i === 0));
      dot.addEventListener('click', () => grid.scrollTo({left: tile.offsetLeft - grid.offsetLeft - parseFloat(getComputedStyle(grid).scrollPaddingLeft || 0), behavior: motionOn() ? 'smooth' : 'auto'}));
      dots.append(dot);
    });
    grid.after(dots);
    let tick = 0;
    grid.addEventListener('scroll', () => {
      if (tick) return;
      tick = requestAnimationFrame(() => {
        tick = 0;
        const left = grid.scrollLeft;
        let best = 0;
        tiles.forEach((tile, i) => { if (Math.abs(tile.offsetLeft - grid.offsetLeft - left) < Math.abs(tiles[best].offsetLeft - grid.offsetLeft - left)) best = i; });
        [...dots.children].forEach((dot, i) => dot.setAttribute('aria-current', String(i === best)));
      });
    }, {passive: true});
  }

  // Phones: a Start free bar appears once the hero has scrolled away, and hides again near the packages and footer.
  const sticky = document.querySelector('[data-sticky]');
  if (sticky) {
    sticky.hidden = false;
    const first = document.querySelector('[data-hh]');
    const end = document.querySelectorAll('.mm, #premium, .pub-close, .pub-footer');
    const check = () => {
      const past = first ? first.getBoundingClientRect().bottom < 0 : window.scrollY > 600;
      const covered = [...end].some(el => { const r = el.getBoundingClientRect(); return r.top < vh() * 0.85 && r.bottom > 0; });
      sticky.classList.toggle('is-on', past && !covered);
    };
    addEventListener('scroll', check, {passive: true});
    addEventListener('resize', check, {passive: true});
    check();
  }

  update();
})();
