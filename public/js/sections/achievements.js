const AchievementsSection = (() => {
  const tx = key => window.ReGenText.get('form.' + key);
  function render(stepNum) { return `<div class="step-header"><div class="step-header-info"><div class="step-count">${tx('step').replace('{n}', stepNum)}</div><h2 class="step-title">${tx('achievementsTitle')}</h2><p class="step-subtitle">${tx('achievementsLead')}</p></div><button type="button" class="skip-btn">${tx('skip')} ${ReGenIcons.icon('arrowRight')}</button></div><div class="form-body form-section"><label class="form-label" for="ach-points">${tx('achievementsLabel')}</label><textarea id="ach-points" class="points-editor ach-input" data-preserve-spaces="true" rows="8" maxlength="16000" placeholder="${tx('achievementsExample')}"></textarea><p class="points-hint">${tx('bulletHint')}</p></div>`; }
  function attachEvents(data) { document.getElementById('ach-points').value = ReGenPoints.format(data || []); ReGenPoints.bind(document.getElementById('step-content')); }
  function getData() { return {isValid:true, data:ReGenPoints.lines(document.getElementById('ach-points').value)}; }
  return {render,attachEvents,getData};
})();
