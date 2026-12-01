/* Marks Resume Studio sections that already hold content, using the same overview the K-Progress page reads. */
document.addEventListener('DOMContentLoaded', () => {
  if (!document.getElementById('stepper-track') || typeof Api === 'undefined') return;
  let filled = {}, timer, request = 0;

  function apply() {
    const label = window.ReGenText?.get('kp.filled') || 'Filled';
    document.querySelectorAll('#stepper-track [data-step], #mobile-section-list [data-step]').forEach(item => {
      const isFilled = filled[item.dataset.step] === true;
      item.toggleAttribute('data-filled', isFilled);
      let note = item.querySelector('.step-filled-note');
      if (isFilled && !note) {
        note = document.createElement('span');
        note.className = 'sr-only step-filled-note';
        note.textContent = ', ' + label;
        item.append(note);
      } else if (!isFilled) note?.remove();
    });
  }

  async function refresh() {
    const id = ++request;
    const result = await Api.getOverview();
    if (id !== request || !result.success || !result.profile) return;
    filled = Object.fromEntries(result.profile.sections.map(section => [section.id, section.complete]));
    apply();
  }

  document.addEventListener('regen:studio-track-rendered', apply);
  document.addEventListener('regen:studio-save-state', event => {
    if (event.detail?.state !== 'saved') return;
    clearTimeout(timer);
    timer = setTimeout(refresh, 400);
  });
  void refresh();
});
