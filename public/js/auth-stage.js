'use strict';
/* Gives the sign-in and sign-up stage a live Mochi that follows the existing form moods (see mochi-auth.js). */
document.addEventListener('DOMContentLoaded', () => {
  const guide = document.getElementById('auth-mochi-guide');
  const stage = document.getElementById('auth-mochi-stage');
  if (!guide || !stage || !window.MochiAvatar) return;
  if (matchMedia('(prefers-reduced-motion: reduce)').matches || document.documentElement.hasAttribute('data-reduce-effects')) return;
  const avatar = window.MochiAvatar.mount(stage);
  const moods = {welcome: 'wave', attentive: 'curious', typing: 'bright', error: 'sad', success: 'dance'};
  const apply = () => avatar.setMood(moods[guide.dataset.authMood] || 'curious', 1700);
  new MutationObserver(apply).observe(guide, {attributes: true, attributeFilter: ['data-auth-mood']});
  apply();
  stage.addEventListener('click', () => avatar.setMood(['hop', 'wave', 'dance'][Math.floor(Math.random() * 3)], 1500));
});
