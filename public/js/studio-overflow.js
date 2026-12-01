/* On phones, secondary studio commands move into a "More" sheet. Each sheet row runs the original control,
   so pricing, locks and handlers stay in one place. */
document.addEventListener('DOMContentLoaded', () => {
  const header = document.querySelector('.workbench-header');
  if (!header) return;
  const phone = matchMedia('(max-width: 600px)');
  const selectors = ['#resume-rename', '[data-studio-focus]', '#change-resume-template', '#resume-layout-settings', '#studio-review',
    '#new-letter', '#letter-design-settings', '#preview-letter', '#download-letter', '.mochi-header-toggle', '.mochi-header-chat'];
  const items = selectors.flatMap(selector => [...header.querySelectorAll(selector)]);
  if (!items.length) return;
  items.forEach(item => item.setAttribute('data-overflow-item', ''));
  const text = key => window.ReGenText?.get(key) || key;
  const more = document.createElement('button');
  more.type = 'button';
  more.className = 'studio-icon studio-more-toggle';
  more.setAttribute('aria-haspopup', 'dialog');
  more.setAttribute('aria-label', text('common.more'));
  more.title = text('common.more');
  more.innerHTML = '<svg class="ui-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="12" r="1.2"/><circle cx="12" cy="12" r="1.2"/><circle cx="19" cy="12" r="1.2"/></svg>';
  const save = header.querySelector('#studio-save, #save-letter');
  (save?.parentElement || header).insertBefore(more, save || null);

  const sheet = document.createElement('dialog');
  sheet.className = 'studio-more-sheet';
  sheet.setAttribute('aria-label', text('common.more'));
  document.body.append(sheet);

  const label = item => (item.querySelector('.sr-only')?.textContent || item.getAttribute('aria-label') || item.title || '').trim();
  const available = item => !item.hidden && !item.closest('[hidden]') && !item.hasAttribute('data-package-hidden') && getComputedStyle(item).visibility !== 'hidden';

  function open() {
    const rows = items.filter(available);
    sheet.innerHTML = `<div class="studio-more-grabber" aria-hidden="true"></div><ul>${rows.map((item, index) => {
      const icon = item.querySelector('svg, img')?.outerHTML || '';
      const badge = item.querySelector('.token-action-status')?.textContent.trim();
      return `<li><button type="button" data-index="${index}"${item.disabled ? ' disabled' : ''}>
        <span class="studio-more-icon" aria-hidden="true">${icon}</span><span class="studio-more-label">${ZeekeSafe.attr(label(item))}</span>
        ${badge ? `<span class="studio-more-badge">${ZeekeSafe.attr(badge)}</span>` : ''}</button></li>`;
    }).join('')}</ul><button type="button" class="studio-more-cancel">${ZeekeSafe.attr(text('common.close'))}</button>`;
    sheet.querySelectorAll('[data-index]').forEach(button => button.addEventListener('click', () => {
      const target = rows[Number(button.dataset.index)];
      sheet.close();
      requestAnimationFrame(() => target.click());
    }));
    sheet.querySelector('.studio-more-cancel').addEventListener('click', () => sheet.close());
    sheet.showModal();
    sheet.querySelector('[data-index]:not(:disabled)')?.focus();
  }
  more.addEventListener('click', open);
  sheet.addEventListener('click', event => { if (event.target === sheet) sheet.close(); });
  sheet.addEventListener('close', () => { if (phone.matches) more.focus(); });
  phone.addEventListener('change', event => { if (!event.matches && sheet.open) sheet.close(); });
});
