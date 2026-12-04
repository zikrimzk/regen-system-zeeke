window.DocumentSettings = (() => {
  const tx=(key,fallback,values={})=>Object.entries(values).reduce((text,[name,value])=>text.replace('{'+name+'}',()=>value),window.ReGenText?.get('docset.'+key,fallback)||fallback);

  const labels={summary:'Profile',education:'Education',experience:'Work experience',projects:'Projects',extracurricular:'Activities',skills:'Skills',achievements:'Achievements',certifications:'Certifications',additional:'More sections',references:'References'};

  const presets={experience:['summary','experience','education','skills','projects'],education:['summary','education','projects','extracurricular','experience','skills'],hybrid:['summary','skills','experience','projects','education'],academic:['summary','education','additional','experience','projects','skills','achievements']};

  const t = key => ReGenText.get('studio.' + key);
  let order=Object.keys(labels),dialog,config,opening=false;
  const sectionName=id=>window.ReGenText?.get('docset.'+id,labels[id])||labels[id];

  function init({button,read,apply,letterDraft=null,template=null}){
    config={read,apply,letterDraft,template};
    button?.addEventListener('click',open);
  }

  async function open(){

    const previous=document.activeElement;

    if (dialog?.open || opening) return;
    opening=true;
    dialog?.remove();dialog=document.createElement('dialog');dialog.className='document-settings-dialog appearance-inspector live-appearance-dialog';dialog.setAttribute('aria-labelledby','document-settings-title');

    const draft = config.read();
    if (!draft) { opening = false; return; }
    const appearance = draft.appearance || {}, writing = draft.writing || {};
    const isLetter = !!config.letterDraft;

    let template=config.template?.();
    try { if (!template) template=(await ReGenTemplates.catalog()).find(t=>t.id===draft.templateId); }
    catch { template=null; }
    finally { opening=false; }

    order=[...new Set([...(draft.sectionOrder||[]),...Object.keys(labels)])].filter(id=>labels[id]);

    const s = key => ReGenText.get('setup.' + key);
    const swatches = [['accent', template?.accent || '#24516a', s('designColour')], ['black', '#1f1f1f', t('colorMono')], ['navy', '#233b61', t('colorNavy')],
      ['teal', '#155e63', s('teal')], ['jade', '#254a3c', t('colorJade')], ['forest', '#2f5130', s('forest')], ['slate', '#3c4a5c', s('slate')],
      ['plum', '#5b2a52', s('plum')], ['crimson', '#802822', t('colorCrimson')]];
    const fonts = [['template', 'inherit', s('designFont'), ZeekeSafe.attr(template?.font || 'Inter')], ['sans', '"KX Inter",sans-serif', 'Inter', s('fontSans')],
      ['source', '"KX Source",sans-serif', 'Source Sans 3', s('fontSource')], ['lato', '"KX Lato",sans-serif', 'Lato', s('fontLato')],
      ['garamond', '"KX Garamond",serif', 'EB Garamond', s('fontGaramond')], ['baskerville', '"KX Baskerville",serif', 'Libre Baskerville', s('fontBaskerville')],
      ['serif', '"KX Serif",serif', 'DejaVu Serif', s('fontSerif')]];
    const slider = (key, label, min, max, step, unit, fallback, designValue) => `<div class="setup-slider" data-slider="${key}" data-unit="${unit}" data-design="${designValue ?? fallback}">
      <div class="setup-slider-head"><label for="setup-range-${key}">${label}</label><output id="setup-out-${key}" for="setup-range-${key}"></output>
        ${fallback === null ? `<button type="button" class="setup-reset" data-reset="${key}">${s('design')}</button>` : ''}</div>
      <input type="range" id="setup-range-${key}" min="${min}" max="${max}" step="${step}"><input type="hidden" id="document-${key}"></div>`;
    const segment = (key, label, options) => `<div class="setup-segment-row"><span class="setup-label" id="setup-label-${key}">${label}</span>
      <div class="setup-segment" role="radiogroup" aria-labelledby="setup-label-${key}" data-segment="${key}">${options.map(([value, text]) => `<button type="button" role="radio" data-value="${value}">${text}</button>`).join('')}</div>
      <input type="hidden" id="document-${key}"></div>`;
    const iconButton = (id, name, label) => `<button type="button" id="${id}" class="settings-command" aria-label="${ZeekeSafe.attr(label)}" title="${ZeekeSafe.attr(label)}">${ReGenIcons.icon(name)}</button>`;
    const compact = matchMedia('(max-width: 680px)');
    dialog.dataset.pane = 'edit';
    dialog.innerHTML=`<header><div class="settings-heading"><div class="settings-identity"><h2 id="document-settings-title" tabindex="-1">${ReGenText.get('common.appearance','Appearance')}</h2><span>${ZeekeSafe.attr(template?.name || '')}</span></div><div class="settings-actions">
      ${iconButton('toggle-settings-preview','eye',ReGenText.get('common.preview'))}
      ${iconButton('reset-document-design','retry',t('resetDesign'))}
      ${iconButton('save-document-settings','check',t('saveSettings'))}
      ${iconButton('close-document-settings','close',ReGenText.get('common.close'))}
      </div></div><p class="settings-status" role="status"></p></header><div class="settings-workspace">
      <section class="settings-preview" aria-labelledby="settings-preview-title"><header><h3 id="settings-preview-title">${t('pdfCanvas')}</h3><span class="studio-paper-label">${t('live')}</span></header>
        <div class="settings-preview-scroll"><div class="live-proof" id="settings-pdf-pages"></div></div></section>
      <div class="settings-body">
      <div class="setup-tabs" role="tablist" aria-label="${ZeekeSafe.attr(s('tabs'))}">
        <button type="button" role="tab" id="setup-tab-style" aria-controls="setup-panel-style" aria-selected="true">${s('style')}</button>
        <button type="button" role="tab" id="setup-tab-layout" aria-controls="setup-panel-layout" aria-selected="false" tabindex="-1">${s('layout')}</button>
        <button type="button" role="tab" id="setup-tab-sections" aria-controls="setup-panel-sections" aria-selected="false" tabindex="-1" data-resume-only>${s('sections')}</button>
      </div>
      <section class="setup-panel" id="setup-panel-style" role="tabpanel" aria-labelledby="setup-tab-style">
        <div class="setup-group"><h3>${s('colour')}</h3>
          <div class="setup-swatches" role="radiogroup" aria-label="${ZeekeSafe.attr(s('colour'))}">${swatches.map(([value, color, label]) => `<button type="button" role="radio" class="setup-swatch" data-color="${value}" aria-label="${ZeekeSafe.attr(label)}" title="${ZeekeSafe.attr(label)}" style="--swatch:${color}"></button>`).join('')}
            <label class="setup-swatch setup-swatch-custom" title="${ZeekeSafe.attr(s('custom'))}"><input type="color" id="setup-custom-color" value="#1f4e79" aria-label="${ZeekeSafe.attr(s('custom'))}"></label>
          </div>
          <p class="setup-hint" id="setup-color-hint" role="status"></p>
          <input type="hidden" id="document-color"><input type="hidden" id="document-customColor">
        </div>
        <div class="setup-group"><h3>${s('typeface')}</h3>
          <div class="setup-fonts" role="radiogroup" aria-label="${ZeekeSafe.attr(s('typeface'))}">${fonts.map(([value, family, label, note]) => `<button type="button" role="radio" class="setup-font" data-font="${value}"><span class="setup-font-sample" style="font-family:${family}">Aa</span><span><strong>${label}</strong><small>${note}</small></span></button>`).join('')}</div>
          <input type="hidden" id="document-font">
        </div>
        <div class="setup-group"><h3>${s('textSize')}</h3>
          ${slider('size', s('bodyText'), 10, 12.5, .5, 'pt', '11')}
          ${slider('nameSize', s('nameText'), 18, 36, 1, 'pt', null, 28)}
          <div data-resume-only>${slider('headingSize', s('headingText'), 9, 14, .5, 'pt', null, 11)}</div>
        </div>
        <div class="setup-group" data-resume-only><h3>${s('headings')}</h3>
          ${segment('headingStyle', s('headingCase'), [['template', s('design')], ['title', s('titleCase')], ['uppercase', s('capitals')]])}
          ${segment('headingRule', s('headingRule'), [['template', s('design')], ['line', s('line')], ['none', s('noLine')]])}
        </div>
      </section>
      <section class="setup-panel" id="setup-panel-layout" role="tabpanel" aria-labelledby="setup-tab-layout" hidden>
        <div class="setup-group"><h3>${s('page')}</h3>
          ${slider('margins', s('margins'), 13, 25, 1, 'mm', null, isLetter ? 23 : 16)}
          ${slider('lineHeight', s('lineSpacing'), 1.15, 1.6, .05, '', null, isLetter ? 1.35 : 1.25)}
          ${slider('sectionGap', s(isLetter ? 'paragraphSpacing' : 'sectionSpacing'), 4, 20, 1, 'pt', null, isLetter ? 11 : 8)}
          <input type="hidden" id="document-spacing">
        </div>
        <div class="setup-group"><h3>${s('masthead')}</h3>
          ${segment('headerAlign', s('alignment'), [['template', s('design')], ['left', s('left')], ['center', s('centre')]])}
        </div>
        <div class="setup-group" data-resume-only><h3>${s('details')}</h3>
          ${segment('dates', s('dates'), [['right', s('datesRight')], ['inline', s('datesBelow')]])}
          ${segment('bullets', s('bullets'), [['template', s('design')], ['disc', '•'], ['square', '▪'], ['dash', '–']])}
          ${segment('skillsLayout', s('skills'), [['template', s('design')], ['rows', s('skillsRows')], ['inline', s('skillsInline')]])}
        </div>
        <div class="setup-group" data-letter-only><h3>${s('letter')}</h3>
          ${segment('letterSubject', t('letterSubject'), [['show', t('subjectShow')], ['hide', t('subjectHide')]])}
          ${segment('letterSignoff', t('letterSignoff'), [['formal', t('signoffDefault')], ['regards', t('signoffRegards')]])}
        </div>
        <div class="setup-group" data-resume-only><p class="settings-description">${template?.photo?tx("portraitNote","This template includes a portrait. Upload your photo in Personal details."):tx("textOnly","This is a text-only template. Choose a photo template in the gallery to include a portrait.")}</p><div class="document-photo-settings" ${template?.photo?'':'hidden'}><h3>${tx("framing","Portrait framing")}</h3><div class="document-appearance-grid"><label>${tx("frame","Photo frame")}<select id="document-photoShape"><option value="portrait">${tx("portrait","Portrait · 3:4")}</option><option value="square">${tx("square","Square · 1:1")}</option></select></label><label>${tx("placement","Photo placement")}<select id="document-photoPosition"><option value="right">${tx("rightIntro","Right of your introduction")}</option><option value="left">${tx("leftIntro","Left of your introduction")}</option></select></label><label>${tx("crop","Crop focus")}<select id="document-photoFocus"><option value="top">${tx("cropTop","Upper area · portraits")}</option><option value="center">${tx("cropCentre","Centre of image")}</option><option value="bottom">${tx("cropLower","Lower area")}</option></select></label></div><p class="settings-description">${tx("photoHelp","Upload or replace the photo in Personal details. The image is cropped proportionally to the frame. Use a text-only design when the employer does not request a photo.")}</p></div></div>
      </section>
      <section class="setup-panel" id="setup-panel-sections" role="tabpanel" aria-labelledby="setup-tab-sections" hidden data-resume-only>
        <details open><summary>${ReGenText.get('studio.orderSettings')}</summary><div class="writing-order-tools"><label for="writing-preset">${tx("structure","Starting structure")}</label><select id="writing-preset" class="form-select"><option value="experience">${tx("expFirst","Experience first")}</option><option value="education">${tx("eduFirst","Education and projects first")}</option><option value="hybrid">${tx("skillsFirst","Skills first (hybrid)")}</option><option value="academic">${tx("academic","Academic CV")}</option></select><button type="button" class="btn btn-secondary" id="writing-apply-order">${tx("useOrder","Use this order")}</button></div><p class="settings-description">${tx("orderNote","This changes section order only. Dates and work history remain visible. Empty sections are omitted.")}</p><ol id="document-section-order"></ol></details>
        <details open><summary>${ReGenText.get('studio.contextSettings')}</summary><div class="document-appearance-grid">

      <label>${tx("documentType","Document type")}<select id="writing-documentType"><option value="resume">${tx("jobResume","Job resume")}</option><option value="academic-cv">${tx("academic","Academic CV")}</option></select></label>

      <label>${ReGenText.get('studio.careerStage')}<select id="writing-careerStage"><option value="auto">${ReGenText.get('studio.careerStageAuto')}</option><option value="graduate">${ReGenText.get('studio.careerStageGraduate')}</option><option value="experienced">${ReGenText.get('studio.careerStageExperienced')}</option><option value="career-change">${ReGenText.get('studio.careerStageChange')}</option></select></label>

      <label>${tx("openingProfile","Opening profile")}<select id="writing-profileType"><option value="summary">${tx("proSummary","Professional summary")}</option><option value="objective">${tx("objective","Career objective")}</option></select></label>

      <label>${tx("dates","Work and education dates")}<select id="writing-dateOrder"><option value="entered">${tx("keepOrder","Keep my entry order")}</option><option value="newest">${tx("newest","Newest first in the PDF")}</option></select></label></div>

      <p class="settings-description" id="writing-type-guide"></p>

      <label class="writing-job-label" for="writing-jobDescription">${ReGenText.get('studio.jobRequirements')} <span class="text-muted">(${ReGenText.get('common.optional').toLocaleLowerCase(ReGenText.locale)})</span></label><textarea class="form-textarea" id="writing-jobDescription" rows="5" maxlength="6000" placeholder="${ZeekeSafe.attr(ReGenText.get('studio.jobRequirementsHint'))}"></textarea><p class="settings-description">${ReGenText.get('studio.jobRequirementsUse')}</p>

      </details>
      </section>
      </div></div>`;

    const choices={customColor:'',sectionGap:'template',bullets:'template',skillsLayout:'template',font:'template',size:'11',spacing:'balanced',color:'accent',nameSize:'template',headingSize:'template',lineHeight:'template',margins:'balanced',headingStyle:'template',dates:'right',photoShape:'portrait',photoPosition:'right',photoFocus:'top',headerAlign:'template',headingRule:'template',letterSubject:'show',letterSignoff:'formal'};
    const currentAppearance=()=>Object.fromEntries(Object.keys(choices).map(key=>[key,dialog.querySelector('#document-'+key).value]));
    const proof = LiveDocumentPreview.create(dialog.querySelector('#settings-pdf-pages'),
      isLetter ? Api.letterDraftPdf : (payload, options) => Api.documentDraft(payload, {...options, previewSettings:true}));
    const writingValues = () => Object.fromEntries(['documentType','careerStage','profileType','dateOrder','jobDescription']
      .map(key => [key, dialog.querySelector('#writing-' + key).value]));
    function showProof(immediate = false) {
      if (!dialog.open || (compact.matches && dialog.dataset.pane === 'edit')) return;
      if (!LiveDocumentPreview.allowed()) {
        proof.clear(t('settingsPreviewHelp'));
        return;
      }
      const candidate = {...draft, appearance:currentAppearance(), sectionOrder:[...order], writing:writingValues()};
      const payload = isLetter ? {letter:config.letterDraft(), appearance:candidate.appearance} : candidate;
      proof.update(payload, {immediate});
    }
    const updateProofAccess = () => showProof(true);
    const clearProof = () => proof.clear(t('settingsPreviewHelp'));
    window.addEventListener('regen:prices-updated', updateProofAccess);
    window.addEventListener('regen:preview-availability', updateProofAccess);
    window.addEventListener('regen:session-expired', clearProof);
    dialog.addEventListener('change', () => showProof());

    Object.entries(choices).forEach(([key, fallback]) => {
      const control = dialog.querySelector('#document-' + key);
      control.value = appearance[key] || fallback;
      if (!control.value) control.value = fallback;
    });
    dialog.querySelector('#reset-document-design').onclick = () => {
      for (const [key, value] of Object.entries(choices)) {
        const control = dialog.querySelector('#document-' + key);
        if (!control.closest('[data-letter-only][hidden],[data-resume-only][hidden]') || (!isLetter && control.closest('.document-photo-settings'))) control.value = value;
      }
      dialog.dispatchEvent(new Event('setup:sync'));
      showProof();
    };

    Object.entries({documentType:'resume',careerStage:'auto',profileType:'summary',dateOrder:'entered',jobDescription:''}).forEach(([key,fallback])=>{const control=dialog.querySelector('#writing-'+key);control.value=writing[key]||fallback;if(control.tagName==='SELECT'&&!control.value)control.value=fallback;});

    const type=()=>{dialog.querySelector('#writing-type-guide').textContent=dialog.querySelector('#writing-documentType').value==='academic-cv'?tx("academicGuide","Use research, teaching and publication sections where relevant. CV length follows your discipline and application requirements."):tx("jobGuide","For most job applications, one or two focused pages are useful. A short profile is optional; projects and volunteering can demonstrate experience.");};

    dialog.querySelector('#writing-documentType').onchange=type;

    dialog.querySelector('#writing-apply-order').onclick=()=>{const selected=presets[dialog.querySelector('#writing-preset').value];order=[...selected,...order.filter(id=>!selected.includes(id))];render();showProof();dialog.querySelector('.settings-status').textContent=tx("orderUpdated","Order updated below. Save settings to apply it.");};

    dialog.querySelectorAll('[data-letter-only]').forEach(node => { node.hidden = !isLetter; });
    if (isLetter) {
      dialog.querySelectorAll('[data-resume-only], .document-photo-settings, .document-type-sample, .settings-description').forEach(node=>node.hidden=true);
    }
    const toggle = dialog.querySelector('#toggle-settings-preview');
    toggle.setAttribute('aria-controls', 'settings-pdf-pages');
    toggle.setAttribute('aria-pressed', 'false');
    toggle.onclick = () => {
      const preview = dialog.dataset.pane !== 'preview';
      dialog.dataset.pane = preview ? 'preview' : 'edit';
      toggle.setAttribute('aria-pressed', String(preview));
      showProof(true);
    };
    const close = dialog.querySelector('#close-document-settings');
    close.onclick = () => dialog.close();
    compact.addEventListener('change',updateProofAccess);
    bindSetup(dialog, isLetter);
    document.body.append(dialog);render();type();dialog.showModal();
    dialog.querySelector('#document-settings-title').focus();
    showProof(true);

    const opened=dialog;dialog.addEventListener('close',()=>{
      compact.removeEventListener('change',updateProofAccess);
      window.removeEventListener('regen:prices-updated',updateProofAccess);
      window.removeEventListener('regen:preview-availability',updateProofAccess);
      window.removeEventListener('regen:session-expired',clearProof);
      proof.clear();opened.remove();previous?.focus();
    },{once:true});

    dialog.querySelector('#save-document-settings').onclick=async event=>{

      const button=event.currentTarget;button.disabled=true;

      const settings = {sectionOrder:[...order],appearance:currentAppearance(),writing:writingValues()};

      opened.inert = true;
      const preventClose = event => event.preventDefault();
      opened.addEventListener('cancel',preventClose);
      try{const result=await Api.saveSection('documentSettings',settings);if(!result.success)throw new Error(result.message||tx("saveFailed","Unable to save document settings."));config.apply(settings);opened.close();}
      catch(error){opened.querySelector('.settings-status').textContent=error.message;}
      finally{opened.removeEventListener('cancel',preventClose);opened.inert=false;button.disabled=false;if(opened.open)button.focus();}

    };

  }


  /* Page setup controls write to hidden inputs; one sync pass keeps every control's state honest. */
  function bindSetup(root, isLetter) {
    const s = key => ReGenText.get('setup.' + key);
    const value = key => root.querySelector('#document-' + key).value;
    const set = (key, next) => { root.querySelector('#document-' + key).value = next; sync(); root.dispatchEvent(new Event('change')); };
    const legacyMargin = {compact: isLetter ? 19 : 12.7, balanced: isLetter ? 23 : 16, generous: isLetter ? 25.4 : 22};
    function sync() {
      root.querySelectorAll('[data-segment]').forEach(group => group.querySelectorAll('[role="radio"]').forEach(button => {
        const on = button.dataset.value === value(group.dataset.segment);
        button.setAttribute('aria-checked', String(on)); button.tabIndex = on ? 0 : -1;
      }));
      root.querySelectorAll('.setup-swatch[data-color]').forEach(button => button.setAttribute('aria-checked', String(button.dataset.color === value('color'))));
      root.querySelector('.setup-swatch-custom').classList.toggle('is-selected', value('color') === 'custom');
      root.querySelectorAll('.setup-font').forEach(button => button.setAttribute('aria-checked', String(button.dataset.font === value('font'))));
      root.querySelectorAll('[data-slider]').forEach(box => {
        const key = box.dataset.slider, raw = value(key), range = box.querySelector('input[type="range"]');
        const design = raw === 'template' || raw === '' || (key === 'margins' && legacyMargin[raw] !== undefined);
        const shown = key === 'margins' && legacyMargin[raw] !== undefined ? legacyMargin[raw] : design ? Number(box.dataset.design) : Number(raw);
        range.value = String(shown);
        box.querySelector('output').textContent = design && raw !== 'balanced' && key !== 'size' ? s('design') : `${shown}${box.dataset.unit ? ' ' + box.dataset.unit : ''}`;
        box.classList.toggle('is-design', design);
        range.setAttribute('aria-valuetext', box.querySelector('output').textContent);
      });
    }
    root.querySelectorAll('[data-segment]').forEach(group => {
      group.addEventListener('click', event => { const button = event.target.closest('[role="radio"]'); if (button) set(group.dataset.segment, button.dataset.value); });
      group.addEventListener('keydown', event => {
        if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) return;
        const buttons = [...group.querySelectorAll('[role="radio"]')], index = buttons.findIndex(button => button.tabIndex === 0);
        const next = buttons[(index + (['ArrowRight', 'ArrowDown'].includes(event.key) ? 1 : buttons.length - 1)) % buttons.length];
        event.preventDefault(); set(group.dataset.segment, next.dataset.value); next.focus();
      });
    });
    root.querySelectorAll('.setup-swatch[data-color]').forEach(button => button.addEventListener('click', () => { root.querySelector('#setup-color-hint').textContent = ''; set('color', button.dataset.color); }));
    const picker = root.querySelector('#setup-custom-color');
    if (/^#[0-9a-f]{6}$/i.test(value('customColor'))) picker.value = value('customColor');
    picker.addEventListener('input', () => {
      const hint = root.querySelector('#setup-color-hint');
      if (!readable(picker.value)) { hint.textContent = s('colourTooLight'); return; }
      hint.textContent = '';
      root.querySelector('#document-customColor').value = picker.value;
      set('color', 'custom');
    });
    root.querySelectorAll('.setup-font').forEach(button => button.addEventListener('click', () => set('font', button.dataset.font)));
    root.querySelectorAll('[data-slider] input[type="range"]').forEach(range => range.addEventListener('input', () => {
      const key = range.closest('[data-slider]').dataset.slider;
      root.querySelector('#document-' + key).value = String(Number(range.value));
      if (key === 'sectionGap' || key === 'lineHeight') root.querySelector('#document-spacing').value = 'balanced';
      sync(); root.dispatchEvent(new Event('change'));
    }));
    root.querySelectorAll('[data-reset]').forEach(button => button.addEventListener('click', () => set(button.dataset.reset, button.dataset.reset === 'margins' ? 'balanced' : 'template')));
    const tabs = [...root.querySelectorAll('.setup-tabs [role="tab"]')].filter(tab => !tab.hidden);
    const select = tab => {
      tabs.forEach(item => { const on = item === tab; item.setAttribute('aria-selected', String(on)); item.tabIndex = on ? 0 : -1; root.querySelector('#' + item.getAttribute('aria-controls')).hidden = !on; });
    };
    tabs.forEach((tab, index) => {
      tab.addEventListener('click', () => select(tab));
      tab.addEventListener('keydown', event => {
        if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
        const next = tabs[(index + (event.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length];
        select(next); next.focus();
      });
    });
    root.addEventListener('setup:sync', sync);
    sync();
  }

  /* Mirrors the server rule: custom colours need 4.5:1 contrast on white paper. */
  function readable(hex) {
    const channel = value => { const c = parseInt(value, 16) / 255; return c <= .03928 ? c / 12.92 : ((c + .055) / 1.055) ** 2.4; };
    const [r, g, b] = [hex.slice(1, 3), hex.slice(3, 5), hex.slice(5, 7)].map(channel);
    return 1.05 / (.2126 * r + .7152 * g + .0722 * b + .05) >= 4.5;
  }

  function render(focusId,direction){const list=dialog.querySelector('ol');list.innerHTML=order.map((id,index)=>`<li><span class="order-number">${index+1}</span><strong>${sectionName(id)}</strong><button type="button" class="btn btn-ghost btn-icon" data-section="${id}" data-direction="-1" aria-label="${tx("moveUp","Move {name} up",{name:sectionName(id)})}" ${index===0?'disabled':''}>${ReGenIcons.icon('arrowUp')}</button><button type="button" class="btn btn-ghost btn-icon" data-section="${id}" data-direction="1" aria-label="${tx("moveDown","Move {name} down",{name:sectionName(id)})}" ${index===order.length-1?'disabled':''}>${ReGenIcons.icon('arrowDown')}</button></li>`).join('');list.querySelectorAll('button').forEach(button=>button.onclick=()=>{const index=order.indexOf(button.dataset.section),delta=Number(button.dataset.direction);[order[index],order[index+delta]]=[order[index+delta],order[index]];render(button.dataset.section,delta);dialog.dispatchEvent(new Event('change'));});if(focusId)list.querySelector(`[data-section="${focusId}"][data-direction="${direction}"]`)?.focus();}

  return {init};

})();

