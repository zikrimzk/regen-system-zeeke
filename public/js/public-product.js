'use strict';
/* Landing hero: the live Mochi greets the visitor and plays when asked. */
const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
const motionAllowed = () => !reducedMotion.matches && !document.documentElement.hasAttribute('data-reduce-effects');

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
  };
  playButton.hidden = false;
  playButton.addEventListener('click', () => {
    greeted = true;
    const [pose, duration] = poses[nextPose];
    nextPose = (nextPose + 1) % poses.length;
    greetingText.lang = pose === 'wave' ? 'ms' : document.documentElement.lang;
    greetingText.textContent = greetingText.dataset[pose];
    express(pose, duration);
  });
  if ('IntersectionObserver' in window) {
    const wave = new IntersectionObserver(([entry]) => {
      if (!entry.isIntersecting) return;
      wave.disconnect();
      if (!greeted) express('wave', 1750);
    }, {threshold: 0.4});
    wave.observe(greeting);
  } else {
    express('wave', 1750);
  }
}
