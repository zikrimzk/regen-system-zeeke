const ReferencesSection = (() => {
  const tx = key => window.ReGenText.get('form.' + key);
  let entries = [];
  let nextId = 0;

  function countryOptions(selected = 'Malaysia') {
    return ZeekeLookups.COUNTRIES.filter(country => country !== 'Worldwide').map(country =>
      `<option value="${window.ZeekeSafe.attr(country)}" ${country === selected ? 'selected' : ''}>${window.ZeekeSafe.attr(country)}</option>`
    ).join('');
  }
  
  function render(stepNum) {
    return `
      <div class="step-header">
        <div class="step-header-info">
          <div class="step-count">${tx('step').replace('{n}', stepNum)}</div>
          <h2 class="step-title">${tx('referencesTitle')}</h2>
          <p class="step-subtitle">${tx('referencesLead')}</p>
        </div>
        <button type="button" class="skip-btn">${tx('skip')} ${ReGenIcons.icon('arrowRight')}</button>
      </div>
      <div class="form-body form-section repeatable-form">
        <div id="ref-list" class="entry-cards"></div>
        <button type="button" class="add-entry-btn" id="btn-add-ref">${ReGenIcons.icon('add')} ${tx('addReference')}</button>
      </div>
    `;
  }

  function renderForm(id, data = {}) {
    const esc = window.ZeekeSafe.attr;
    return `
      <div class="entry-card" id="ref-${id}">
        <div class="entry-card-header">
          <div class="entry-card-num">${entries.length + 1}</div>
          <div class="entry-card-title">${tx('reference')}</div>
          <button type="button" class="entry-delete-btn" aria-label="${tx('removeReference')}" title="${tx('removeReference')}">${ReGenIcons.icon('trash')}</button>
        </div>
        <div class="form-section">
          <div class="form-row">
            <div class="form-group">
              <label class="form-label">${tx('fullName')} <span class="req">*</span></label>
              <input type="text" class="form-input ref-name" value="${esc(data.name)}" placeholder="${tx('referenceNameExample')}" maxlength="120" autocomplete="name" required>
            </div>
            <div class="form-group">
              <label class="form-label">${tx('positionCompany')}</label>
              <input type="text" class="form-input ref-pos" value="${esc(data.position)}" placeholder="${tx('positionExample')}" maxlength="180">
            </div>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label class="form-label">${tx('email')}</label>
              <input type="email" class="form-input ref-email" value="${esc(data.email)}" placeholder="jane.smith@email.com" maxlength="200" autocomplete="email">
            </div>
            <div class="form-group">
              <label class="form-label">${tx('phoneCountry')}</label>
              <select class="form-select ref-country">${countryOptions(data.phoneCountry || 'Malaysia')}</select>
            </div>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label class="form-label">${tx('phoneNumber')}</label>
              <input type="tel" class="form-input ref-phone" data-phone-country=".ref-country" value="${esc(data.phone)}" placeholder="${tx('phoneExample')}" maxlength="30" autocomplete="tel" inputmode="tel">
            </div>
            <div class="form-group"></div>
          </div>
        </div>
      </div>
    `;
  }

  function attachEvents(data) {
    entries = [];
    document.getElementById('ref-list').innerHTML = '';
    
    if (data && data.length) {
      data.forEach(d => addEntry(d));
    }

    document.getElementById('btn-add-ref').addEventListener('click', () => {
      if (entries.length >= 2) {
        App.showToast(tx('referenceLimit'), 'error');
        return;
      }
      addEntry();
    });
  }

  function addEntry(data = {}) {
    const id = ++nextId;
    entries.push(id);
    document.getElementById('ref-list').insertAdjacentHTML('beforeend', renderForm(id, data));
    const card = document.getElementById(`ref-${id}`);
    card.querySelector('.entry-delete-btn')?.addEventListener('click', () => removeEntry(id));
    window.ZeekeForm?.bind(card);
    updateNumbers();
  }

  function removeEntry(id) {
    entries = entries.filter(e => e !== id);
    const el = document.getElementById(`ref-${id}`);
    if (el) el.remove();
    updateNumbers();
  }

  function updateNumbers() {
    const cards = document.querySelectorAll('#ref-list .entry-card');
    cards.forEach((card, idx) => {
      card.querySelector('.entry-card-num').textContent = idx + 1;
    });
  }

  function getData() {
    let isValid = true;
    const data = [];

    if (entries.length === 0) return { isValid: true, data: [] };

    FormCards.ordered(entries, 'ref-list').forEach(id => {
      const card = document.getElementById(`ref-${id}`);
      if (!card) return;

      const name = card.querySelector('.ref-name');
      const pos  = card.querySelector('.ref-pos');

      [name].forEach(el => {
        if (!el.value.trim()) { el.classList.add('is-error'); isValid = false; }
        else el.classList.remove('is-error');
      });
      pos.classList.remove('is-error');

      if (isValid) {
        data.push({
          name:     window.ZeekeSafe.value(name),
          position: window.ZeekeSafe.value(pos),
          email:    window.ZeekeSafe.value(card.querySelector('.ref-email')),
          phone:    window.ZeekeSafe.value(card.querySelector('.ref-phone')),
          phoneCountry: window.ZeekeSafe.value(card.querySelector('.ref-country'))
        });
      }
    });

    return { isValid, data: isValid ? data : null };
  }

  function getPreviewData() {
    return Array.from(document.querySelectorAll('#ref-list .entry-card')).map(card => ({
      name:     window.ZeekeSafe.value(card.querySelector('.ref-name')),
      position: window.ZeekeSafe.value(card.querySelector('.ref-pos')),
      email:    window.ZeekeSafe.value(card.querySelector('.ref-email')),
      phone:    window.ZeekeSafe.value(card.querySelector('.ref-phone')),
      phoneCountry: window.ZeekeSafe.value(card.querySelector('.ref-country')),
    })).filter(ref => ref.name || ref.position || ref.email || ref.phone);
  }

  return { render, attachEvents, getData, getPreviewData, removeEntry };
})();
