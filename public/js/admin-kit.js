/* Admin v3 phase A11: small helpers shared by the settings, account and sales modules. */
window.ReGenAdminKit = (prefix, {root, safe}) => {
  const t = (key, values = {}) => Object.entries(values).reduce(
    (text, [name, value]) => text.replaceAll('{' + name + '}', String(value)),
    ReGenText.get(prefix + '.' + key, key));
  const number = value => new Intl.NumberFormat(ReGenText.locale).format(Number(value || 0));
  const money = (minor, currency = 'MYR') => new Intl.NumberFormat(ReGenText.locale, {style: 'currency', currency}).format(Number(minor || 0) / 100);
  const badge = (label, tone) => `<span class="badge k-badge is-${tone}">${safe(label)}</span>`;
  const el = html => { const template = document.createElement('template'); template.innerHTML = html.trim(); return template.content.firstElementChild; };
  const busy = (button, on, label) => {
    if (!button) return;
    if (on) { button.dataset.label = button.textContent; button.textContent = label; button.disabled = true; }
    else { button.textContent = button.dataset.label || button.textContent; button.disabled = false; }
  };
  // Gives each cell its column name so narrow screens can show rows as labelled cards.
  const labelTables = (scope = root) => scope.querySelectorAll('.k-table').forEach(table => {
    const headers = [...table.tHead.rows[0].cells].map(cell => cell.textContent.trim());
    for (const row of table.tBodies[0].rows) [...row.cells].forEach((cell, index) => {
      cell.dataset.label = headers[index] || '';
      if (index && !cell.classList.contains('k-cell-actions') && cell.childNodes.length > 1) { const wrap = document.createElement('div'); wrap.append(...cell.childNodes); cell.append(wrap); }
    });
  });
  const table = (headers, rows) => `<div class="table-responsive"><table class="table k-table"><thead><tr>${headers.map(h => `<th scope="col">${safe(h)}</th>`).join('')}</tr></thead><tbody>${rows.join('')}</tbody></table></div>`;
  const empty = (title, help = '') => `<div class="card-body k-empty"><p><strong>${safe(title)}</strong></p>${help ? `<p class="k-muted">${safe(help)}</p>` : ''}</div>`;
  const pager = (page, pages) => pages > 1 ? `<nav class="card-body k-pager" aria-label="${safe(ReGenText.get('kit.pages', 'Pages'))}"><button type="button" class="btn btn-secondary" data-page="${page - 1}"${page <= 1 ? ' disabled' : ''}>${safe(ReGenText.get('kit.previous', 'Previous'))}</button><span class="k-muted">${safe(ReGenText.get('kit.pageOf', 'Page {page} of {pages}').replace('{page}', page).replace('{pages}', pages))}</span><button type="button" class="btn btn-secondary" data-page="${page + 1}"${page >= pages ? ' disabled' : ''}>${safe(ReGenText.get('kit.next', 'Next'))}</button></nav>` : '';
  const field = (id, label, control, help = '', optional = false) => `<div><label class="form-label" for="${id}">${safe(label)}${optional ? ` <span class="k-muted">${safe(ReGenText.get('kit.optional', 'optional'))}</span>` : ''}</label>${control}${help ? `<p class="k-muted" id="${id}-help">${safe(help)}</p>` : ''}</div>`;
  const switchRow = (name, label, help, on, disabled = false) => `<label class="form-check form-switch k-check"><input class="form-check-input" type="checkbox" role="switch" name="${name}"${on ? ' checked' : ''}${disabled ? ' disabled' : ''}> <span><strong>${safe(label)}</strong>${help ? `<span class="k-muted d-block">${safe(help)}</span>` : ''}</span></label>`;
  const readOnly = (form, can) => { if (!can) form.querySelectorAll('input, select, textarea, button[type=submit]').forEach(control => { control.disabled = true; }); };
  return {t, number, money, badge, el, busy, labelTables, table, empty, pager, field, switchRow, readOnly};
};
