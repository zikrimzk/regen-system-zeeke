const SummarySection = (() => {
  const tx = key => window.ReGenText.get('form.' + key);
  function render(stepNum,writing={}) {
    const label=tx(writing.profileType==='objective'?'objective':'summary');
    return `
      <div class="step-header">
        <div class="step-header-info">
          <div class="step-count">${tx('step').replace('{n}', stepNum)}</div>
          <h2 class="step-title" data-profile-title>${label}</h2>
          <p class="step-subtitle">${tx('summaryLead')}</p>
        </div>
        <button type="button" class="skip-btn">${tx('skip')} ${ReGenIcons.icon('arrowRight')}</button>
      </div>
      <div class="form-body form-section">
        <div class="form-group form-group-full">
          <label class="form-label" for="s-summary"><span data-profile-title>${label}</span></label>
          <textarea id="s-summary" class="form-textarea summary-textarea" rows="4" data-max-height="240" placeholder="${tx('summaryExample')}" maxlength="1200" data-counter="1200"></textarea>
          <div class="form-hint">${tx('summaryHint')}</div>
        </div>
      </div>
    `;
  }

  function attachEvents(data) {
    if (data) {
      document.getElementById('s-summary').value = data;
    }
  }

  function getData() {
    return { isValid: true, data: getPreviewData() };
  }

  function getPreviewData() {
    return window.ZeekeSafe.value(document.getElementById('s-summary'));
  }

  document.addEventListener('regen:writing-settings-changed',event=>document.querySelectorAll('[data-profile-title]').forEach(el=>{el.textContent=tx(event.detail.profileType==='objective'?'objective':'summary');}));

  return { render, attachEvents, getData, getPreviewData };
})();
