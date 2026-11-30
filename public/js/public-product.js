'use strict';

const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
const motionAllowed = () => !reducedMotion.matches && !document.documentElement.hasAttribute('data-reduce-effects');
const depthStage = document.querySelector('[data-product-depth]');
if (depthStage) {
  const pointer = matchMedia('(hover: hover) and (pointer: fine)');
  const resetDepth = () => {
    depthStage.style.removeProperty('--hero-x');
    depthStage.style.removeProperty('--hero-y');
  };
  depthStage.addEventListener('pointermove', event => {
    if (!motionAllowed() || !pointer.matches || event.pointerType === 'touch') return;
    const area = depthStage.getBoundingClientRect();
    depthStage.style.setProperty('--hero-x', `${(0.5 - (event.clientY - area.top) / area.height) * 7}deg`);
    depthStage.style.setProperty('--hero-y', `${((event.clientX - area.left) / area.width - 0.5) * 9}deg`);
  }, {passive: true});
  depthStage.addEventListener('pointerleave', resetDepth);
  reducedMotion.addEventListener('change', resetDepth);
  pointer.addEventListener('change', resetDepth);
  window.addEventListener('regen:appearance', resetDepth);
}

const menuButton = document.querySelector('.landing-menu-toggle');
const navigation = document.querySelector('#landing-navigation');
if (menuButton && navigation) {
  const mobile = matchMedia('(max-width: 820px)');
  const setMenu = (open, restoreFocus = false) => {
    const wasOpen = menuButton.getAttribute('aria-expanded') === 'true';
    menuButton.setAttribute('aria-expanded', String(open));
    navigation.hidden = mobile.matches && !open;
    if (wasOpen && !open) window.dispatchEvent(new CustomEvent('regen:menu-open', {detail:{owner:'landing'}}));
    if (restoreFocus) menuButton.focus();
  };
  setMenu(false);
  menuButton.addEventListener('click', () => {
    setMenu(menuButton.getAttribute('aria-expanded') === 'false');
  });
  navigation.addEventListener('click', event => {
    if (mobile.matches && event.target.closest('a')) setMenu(false);
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && menuButton.getAttribute('aria-expanded') === 'true'
      && !event.target.closest?.('.appearance-panel')) {
      event.preventDefault();
      setMenu(false, true);
    }
  });
  document.addEventListener('click', event => {
    if (!menuButton.contains(event.target) && !navigation.contains(event.target)
      && !event.target.closest?.('.appearance-panel')) setMenu(false);
  });
  mobile.addEventListener('change', () => setMenu(false, mobile.matches && navigation.contains(document.activeElement)));
}

const greeting = document.querySelector('[data-greeting-avatar]');
const greetingText = document.querySelector('[data-mochi-greeting]');
const playButton = document.querySelector('[data-mochi-play]');
if (greeting && greetingText && playButton && !greeting.closest('[hidden]')) {
  const poses = [['yarn', 3300], ['hop', 1450], ['dance', 1750], ['wave', 1750]];
  let avatar;
  let nextPose = 0;
  let greeted = false;
  const express = (pose, duration) => {
    if (!motionAllowed()) return;
    avatar ??= window.MochiAvatar?.mount(greeting);
    avatar?.setMood(pose, duration);
    greeting.removeAttribute('data-pose');
    requestAnimationFrame(() => { greeting.dataset.pose = pose; });
  };
  playButton.hidden = false;
  playButton.addEventListener('click', () => {
    greeted = true;
    const [pose, duration] = poses[nextPose];
    nextPose = (nextPose + 1) % poses.length;
    const message = greetingText.dataset[pose];
    greetingText.lang = pose === 'wave' ? 'ms' : document.documentElement.lang;
    greetingText.textContent = message;
    express(pose, duration);
  });
  if ('IntersectionObserver' in window) {
    const wave = new IntersectionObserver(([entry]) => {
      if (!entry.isIntersecting) return;
      wave.disconnect();
      if (!greeted) express('wave', 1750);
    }, {threshold: 0.4});
    wave.observe(greeting);
  }
}

const finePointer = matchMedia('(hover: hover) and (pointer: fine)');
for (const stage of document.querySelectorAll('[data-showcase-tilt]')) {
  let frame = 0;
  let pointerX, pointerY;
  const reset = () => {
    cancelAnimationFrame(frame);
    frame = 0;
    stage.style.removeProperty('--showcase-x');
    stage.style.removeProperty('--showcase-y');
  };
  stage.addEventListener('pointermove', event => {
    if (!motionAllowed() || !finePointer.matches || event.pointerType === 'touch') return;
    pointerX = event.clientX;
    pointerY = event.clientY;
    if (frame) return;
    frame = requestAnimationFrame(() => {
      frame = 0;
      const {top, left, height, width} = stage.getBoundingClientRect();
      if (!width || !height) return;
      stage.style.setProperty('--showcase-x', `${(0.5 - (pointerY - top) / height) * 7}deg`);
      stage.style.setProperty('--showcase-y', `${((pointerX - left) / width - 0.5) * 9}deg`);
    });
  }, {passive: true});
  stage.addEventListener('pointerleave', reset);
  reducedMotion.addEventListener('change', reset);
  finePointer.addEventListener('change', reset);
  window.addEventListener('regen:appearance', reset);
}

if ('IntersectionObserver' in window
    && !CSS.supports('(animation-timeline: view()) and (animation-range: entry 0% entry 38%)')) {
  const reveals = new IntersectionObserver(entries => {
    for (const entry of entries) {
      // Only reset sections below the viewport. Sections passed above it stay ready to read.
      const bottom = entry.rootBounds?.bottom ?? window.innerHeight;
      entry.target.toggleAttribute('data-reveal-below', !entry.isIntersecting && entry.boundingClientRect.top >= bottom);
    }
  }, {rootMargin: '0px 0px -56px 0px'});
  document.querySelectorAll('[data-landing-reveal]').forEach(section => reveals.observe(section));
}
