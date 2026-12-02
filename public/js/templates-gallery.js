'use strict';
/* Template gallery: tier filter plus name/career-stage search. The full list is server-rendered; this only narrows it. */
const filters = [...document.querySelectorAll('[data-template-filter]')];
const items = [...document.querySelectorAll('.pub-gitem')];
const search = document.querySelector('[data-template-search]');
const count = document.querySelector('[data-template-count]');
const none = document.querySelector('[data-template-none]');
const clear = document.querySelector('[data-template-clear]');
const grid = document.querySelector('.pub-ggrid');
let tier = 'all';

function apply() {
  const query = (search?.value || '').trim().toLowerCase();
  let shown = 0;
  for (const item of items) {
    const match = (tier === 'all' || item.dataset.tier === tier) && (!query || item.dataset.search.includes(query));
    item.hidden = !match;
    if (match) shown++;
  }
  if (count) count.textContent = (count.dataset.template || '{n}').replace('{n}', String(shown));
  if (none) none.hidden = shown > 0 || !items.length;
  if (grid) grid.hidden = shown === 0 && items.length > 0;
}

for (const filter of filters) {
  filter.addEventListener('click', () => {
    tier = filter.dataset.templateFilter;
    for (const button of filters) button.setAttribute('aria-pressed', String(button === filter));
    apply();
  });
}
search?.addEventListener('input', apply);
clear?.addEventListener('click', () => {
  if (search) { search.value = ''; search.focus(); }
  tier = 'all';
  for (const button of filters) button.setAttribute('aria-pressed', String(button.dataset.templateFilter === 'all'));
  apply();
});
apply();
