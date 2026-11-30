window.DocumentSettings = (() => {

  const labels={summary:'Profile',education:'Education',experience:'Work experience',projects:'Projects',extracurricular:'Activities',skills:'Skills',achievements:'Achievements',certifications:'Certifications',additional:'More sections',references:'References'};

  const presets={experience:['summary','experience','education','skills','projects'],education:['summary','education','projects','extracurricular','experience','skills'],hybrid:['summary','skills','experience','projects','education'],academic:['summary','education','additional','experience','projects','skills','achievements']};

  const t = key => ReGenText.get('studio.' + key);
  let order=Object.keys(labels),dialog,config,opening=false;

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

      <details data-resume-only><summary>${ReGenText.get('studio.contextSettings')}</summary><div class="document-appearance-grid">

      <label>Document type<select id="writing-documentType"><option value="resume">Job resume</option><option value="academic-cv">Academic CV</option></select></label>

      <label>${ReGenText.get('studio.careerStage')}<select id="writing-careerStage"><option value="auto">${ReGenText.get('studio.careerStageAuto')}</option><option value="graduate">${ReGenText.get('studio.careerStageGraduate')}</option><option value="experienced">${ReGenText.get('studio.careerStageExperienced')}</option><option value="career-change">${ReGenText.get('studio.careerStageChange')}</option></select></label>

      <label>Opening profile<select id="writing-profileType"><option value="summary">Professional summary</option><option value="objective">Career objective</option></select></label>

      <label>Work and education dates<select id="writing-dateOrder"><option value="entered">Keep my entry order</option><option value="newest">Newest first in the PDF</option></select></label></div>

      <p class="settings-description" id="writing-type-guide"></p>

      <label class="writing-job-label" for="writing-jobDescription">${ReGenText.get('studio.jobRequirements')} <span class="text-muted">(${ReGenText.get('common.optional').toLocaleLowerCase(ReGenText.locale)})</span></label><textarea class="form-textarea" id="writing-jobDescription" rows="5" maxlength="6000" placeholder="${ZeekeSafe.attr(ReGenText.get('studio.jobRequirementsHint'))}"></textarea><p class="settings-description">${ReGenText.get('studio.jobRequirementsUse')}</p>

      </details>${isLetter ? `<p class="settings-shared">${t('sharedSettings')}</p>` : ''}

      <details open><summary>${ReGenText.get('studio.typeSettings')}</summary><div class="document-appearance-grid">

      <label>Font family<select id="document-font"><option value="template">Template default (${ZeekeSafe.attr(template?.font||'Inter')})</option><option value="sans">Inter · clean &amp; contemporary</option><option value="source">Source Sans 3 · clear &amp; versatile</option><option value="lato">Lato · warm &amp; professional</option><option value="garamond">EB Garamond · classic &amp; elegant</option><option value="baskerville">Libre Baskerville · formal &amp; assured</option><option value="serif">DejaVu Serif · traditional</option></select></label>

      <label>Body text<select id="document-size"><option value="10">10 pt</option><option value="10.5">10.5 pt</option><option value="11">11 pt · recommended</option><option value="11.5">11.5 pt</option><option value="12">12 pt</option></select></label>

      <label>Name size<select id="document-nameSize"><option value="template">Designed for this template</option><option value="22">22 pt</option><option value="26">26 pt</option><option value="30">30 pt</option></select></label>

      <label data-resume-only>Section heading size<select id="document-headingSize"><option value="template">Designed for this template</option><option value="11">11 pt</option><option value="12">12 pt</option><option value="13">13 pt</option></select></label>

      </div></details><details><summary>${ReGenText.get('studio.layoutSettings')}</summary><div class="document-appearance-grid"><label>Section spacing<select id="document-spacing"><option value="compact">Compact</option><option value="balanced">Balanced · recommended</option><option value="comfortable">Relaxed</option></select></label>

      <label>Line spacing<select id="document-lineHeight"><option value="template">Follow section spacing</option><option value="1.25">1.25 · compact</option><option value="1.3">1.30 · balanced</option><option value="1.35">1.35 · open</option><option value="1.45">1.45 · relaxed</option></select></label>

      <label>${t('headerAlign')}<select id="document-headerAlign"><option value="template">${t('templateDefault')}</option><option value="left">${t('leftAlign')}</option><option value="center">${t('centerAlign')}</option></select></label>
      <label>${t('headingRule')}<select id="document-headingRule"><option value="template">${t('templateDefault')}</option><option value="line">${t('ruleSimple')}</option><option value="none">${t('ruleNone')}</option></select></label>
      <label data-letter-only>${t('letterSubject')}<select id="document-letterSubject"><option value="show">${t('subjectShow')}</option><option value="hide">${t('subjectHide')}</option></select></label>
      <label data-letter-only>${t('letterSignoff')}<select id="document-letterSignoff"><option value="formal">${t('signoffDefault')}</option><option value="regards">${t('signoffRegards')}</option></select></label>
      <label>Page margins<select id="document-margins"><option value="compact">${isLetter ? '19' : '12.7'} mm · compact</option><option value="balanced">${isLetter ? '23' : '16'} mm · balanced</option><option value="generous">${isLetter ? '25.4' : '22'} mm · generous</option></select></label>

      <label data-resume-only>Heading case<select id="document-headingStyle"><option value="template">Template default</option><option value="title">Title case</option><option value="uppercase">UPPERCASE</option></select></label>

      <label data-resume-only>Dates<select id="document-dates"><option value="right">Align right beside the role</option><option value="inline">On a separate line</option></select></label>

      </div></details><details><summary>${ReGenText.get('studio.colourSettings')}</summary><div class="document-appearance-grid"><label>Color<select id="document-color"><option value="black">Monochrome</option><option value="accent">${t('templateDefault')}</option><option value="crimson">${t('colorCrimson')}</option><option value="navy">${t('colorNavy')}</option><option value="jade">${t('colorJade')}</option></select></label></div></details>

      <p class="settings-description">${template?.photo?'This template includes a portrait. Upload your photo in Personal details.':'This is a text-only template. Choose a photo template in the gallery to include a portrait.'}</p><div class="document-photo-settings" ${template?.photo?'':'hidden'}><h3>Portrait framing</h3><div class="document-appearance-grid"><label>Photo frame<select id="document-photoShape"><option value="portrait">Portrait · 3:4</option><option value="square">Square · 1:1</option></select></label><label>Photo placement<select id="document-photoPosition"><option value="right">Right of your introduction</option><option value="left">Left of your introduction</option></select></label><label>Crop focus<select id="document-photoFocus"><option value="top">Upper area · portraits</option><option value="center">Centre of image</option><option value="bottom">Lower area</option></select></label></div><p class="settings-description">Upload or replace the photo in Personal details. The image is cropped proportionally to the frame. Use a text-only design when the employer does not request a photo.</p></div>

      <details data-resume-only><summary>${ReGenText.get('studio.orderSettings')}</summary><div class="writing-order-tools"><label for="writing-preset">Starting structure</label><select id="writing-preset" class="form-select"><option value="experience">Experience first</option><option value="education">Education and projects first</option><option value="hybrid">Skills first (hybrid)</option><option value="academic">Academic CV</option></select><button type="button" class="btn btn-secondary" id="writing-apply-order">Use this order</button></div><p class="settings-description">This changes section order only. Dates and work history remain visible. Empty sections are omitted.</p><ol id="document-section-order"></ol></details></div></div>`;

    const choices={font:'template',size:'11',spacing:'balanced',color:'black',nameSize:'template',headingSize:'template',lineHeight:'template',margins:'balanced',headingStyle:'template',dates:'right',photoShape:'portrait',photoPosition:'right',photoFocus:'top',headerAlign:'template',headingRule:'template',letterSubject:'show',letterSignoff:'formal'};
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
        if (!control.closest('[hidden]') || (!isLetter && control.closest('.document-photo-settings'))) control.value = value;
      }
      showProof();
    };

    Object.entries({documentType:'resume',careerStage:'auto',profileType:'summary',dateOrder:'entered',jobDescription:''}).forEach(([key,fallback])=>{const control=dialog.querySelector('#writing-'+key);control.value=writing[key]||fallback;if(control.tagName==='SELECT'&&!control.value)control.value=fallback;});

    const type=()=>{dialog.querySelector('#writing-type-guide').textContent=dialog.querySelector('#writing-documentType').value==='academic-cv'?'Use research, teaching and publication sections where relevant. CV length follows your discipline and application requirements.':'For most job applications, one or two focused pages are useful. A short profile is optional; projects and volunteering can demonstrate experience.';};

    dialog.querySelector('#writing-documentType').onchange=type;

    dialog.querySelector('#writing-apply-order').onclick=()=>{const selected=presets[dialog.querySelector('#writing-preset').value];order=[...selected,...order.filter(id=>!selected.includes(id))];render();showProof();dialog.querySelector('.settings-status').textContent='Order updated below. Save settings to apply it.';};

    dialog.querySelectorAll('[data-letter-only]').forEach(node => { node.hidden = !isLetter; });
    if (isLetter) {
      dialog.querySelectorAll('[data-resume-only], .document-photo-settings, .document-type-sample, .settings-description').forEach(node=>node.hidden=true);
    }
    const context = dialog.querySelector('.settings-body > details[data-resume-only]');
    dialog.querySelector('#document-color').closest('details').after(context);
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
      try{const result=await Api.saveSection('documentSettings',settings);if(!result.success)throw new Error(result.message||'Unable to save document settings.');config.apply(settings);opened.close();}
      catch(error){opened.querySelector('.settings-status').textContent=error.message;}
      finally{opened.removeEventListener('cancel',preventClose);opened.inert=false;button.disabled=false;if(opened.open)button.focus();}

    };

  }

  function render(focusId,direction){const list=dialog.querySelector('ol');list.innerHTML=order.map((id,index)=>`<li><span class="order-number">${index+1}</span><strong>${labels[id]}</strong><button type="button" class="btn btn-ghost btn-icon" data-section="${id}" data-direction="-1" aria-label="Move ${labels[id]} up" ${index===0?'disabled':''}>${ReGenIcons.icon('arrowUp')}</button><button type="button" class="btn btn-ghost btn-icon" data-section="${id}" data-direction="1" aria-label="Move ${labels[id]} down" ${index===order.length-1?'disabled':''}>${ReGenIcons.icon('arrowDown')}</button></li>`).join('');list.querySelectorAll('button').forEach(button=>button.onclick=()=>{const index=order.indexOf(button.dataset.section),delta=Number(button.dataset.direction);[order[index],order[index+delta]]=[order[index+delta],order[index]];render(button.dataset.section,delta);dialog.dispatchEvent(new Event('change'));});if(focusId)list.querySelector(`[data-section="${focusId}"][data-direction="${direction}"]`)?.focus();}

  return {init};

})();

