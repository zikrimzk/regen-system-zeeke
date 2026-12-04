(() => {
  // Wording lives in InterfaceText (coach.*). Resolve it when drawing: the dictionary loads after this file.
  const tx = (key, values = {}) => Object.entries(values).reduce((text, [name, value]) => text.replace(`{${name}}`, () => value), window.ReGenText.get(`coach.${key}`));
  const tipCounts = {personal: 3, summary: 3, education: 3, experience: 4, projects: 2, extracurricular: 2, skills: 3, achievements: 2, certifications: 2, additional: 3, references: 2};
  let dispose = () => {};
  document.addEventListener('regen:section-ready', event => {
    dispose();
    const content = document.getElementById('step-content');
    const section = event.detail.section;
    if (!content || !tipCounts[section]) return;
    const controller = new AbortController();
    const on = (element, type, handler) => element.addEventListener(type, handler, {signal:controller.signal});
    const details = document.createElement('details');
    details.className = 'candidate-guidance';
    const summary = document.createElement('summary');
    const title = document.createElement('span'); title.textContent = tx('writingGuide');
    const state = document.createElement('span'); state.className = 'coach-state';
    summary.append(title, state);
    const body = document.createElement('div'); body.className = 'coach-body';
    const heading = document.createElement('h3'); heading.textContent = tx(`${section}.title`);
    const help = document.createElement('p'); help.textContent = tx(`${section}.help`);
    const sample = document.createElement('p'); sample.className = 'guidance-example'; sample.textContent = tx('example', {text: tx(`${section}.sample`)});
    const principles=document.createElement('ul');principles.className='writing-principles';for(let index=1;index<=tipCounts[section];index++){const li=document.createElement('li');li.textContent=tx(`${section}.tip${index}`);principles.append(li);}
    const checklist = document.createElement('div'); checklist.className = 'coach-checklist';
    const actions = document.createElement('div'); actions.className = 'coach-actions';
    const check = document.createElement('button'); check.type = 'button'; check.className = 'btn btn-secondary btn-sm'; check.textContent = tx('checkDetails');
    const feedback = document.createElement('p'); feedback.className = 'coach-feedback'; feedback.setAttribute('role','status');
    actions.append(check); body.append(heading, help, sample, principles, checklist, actions, feedback); details.append(summary, body);
    const header = content.querySelector('.step-header');
    if (header) header.after(details);

    const fields = () => [...content.querySelectorAll('input[required],select[required],textarea[required]')].filter(field => !field.disabled && !field.closest('.candidate-guidance'));
    const label = field => (field.closest('.form-group')?.querySelector('.form-label')?.textContent || tx('details')).replace('*','').trim();
    function focusField(field) {
      const card = field.closest('.entry-card');
      card?.querySelector('.entry-collapse[aria-expanded="false"]')?.click();
      field.focus();
    }
    function update() {
      const missing = fields().filter(field => !field.value.trim());
      const cards = content.querySelectorAll('.entry-card').length;
      const words = String(content.querySelector('#s-summary')?.value || '').trim().split(/\s+/).filter(Boolean).length;
      const points = [...content.querySelectorAll('.points-editor')].reduce((count,field) => count + ReGenPoints.lines(field.value).length, 0);
      const skills = [...content.querySelectorAll('[data-comma-list]')].reduce((count,field) => count + field.value.split(/[,;\n]/).filter(value => value.trim()).length, 0);
      const counted = (key, count) => tx(`${key}${count === 1 ? 'One' : 'Many'}`, {count});
      state.textContent = section === 'summary' ? tx('words', {count: words}) : missing.length ? counted('detail', missing.length) : cards ? counted('entry', cards) : points ? counted('item', points) : skills ? tx('skillCount', {count: skills}) : tx(section === 'personal' ? 'contactEssentials' : 'optionalSection');
      checklist.replaceChildren();
      missing.slice(0,3).forEach(field => {
        const button = document.createElement('button'); button.type = 'button'; button.textContent = tx('addField', {field: label(field).toLowerCase()});
        button.addEventListener('click', () => focusField(field)); checklist.append(button);
      });
      enhanceFields(content);
      if(['experience','projects','extracurricular'].includes(section))content.querySelectorAll('.points-editor').forEach(field=>addContributionBuilder(field,on));
    }
    on(check,'click', () => {
      window.FormCards?.expand(content);
      const valid = window.ZeekeForm?.validateScope(content);
      feedback.textContent = tx(valid ? 'complete' : 'attention');
      if (section === 'references' && [...content.querySelectorAll('.entry-card')].some(card => !card.querySelector('.ref-email').value.trim() && !card.querySelector('.ref-phone').value.trim())) feedback.textContent = tx('refereeContact');
    });

    if (section === 'summary') {
      const choices = document.createElement('div'); choices.className = 'coach-choices'; choices.setAttribute('role','group'); choices.setAttribute('aria-label',tx('outlines'));
      const outline = document.createElement('p'); outline.className = 'coach-outline';
      ['frameStart','frameExperienced','frameChange'].forEach((key,index) => {
        const frame = tx(`${key}Text`);
        const button = document.createElement('button'); button.type = 'button'; button.textContent = tx(key); button.setAttribute('aria-pressed',String(index === 0));
        on(button,'click', () => { choices.querySelectorAll('button').forEach(choice => choice.setAttribute('aria-pressed',String(choice === button))); outline.textContent = frame; });
        choices.append(button); if (!index) outline.textContent = frame;
      });
      sample.replaceWith(choices, outline);
      const approach=document.createElement('button');approach.type='button';approach.className='btn btn-secondary btn-sm';approach.textContent=tx('approach');on(approach,'click',()=>document.getElementById('resume-layout-settings')?.click());actions.prepend(approach);
    }
    if (section === 'skills') {
      const tidy = document.createElement('button'); tidy.type = 'button'; tidy.className = 'btn btn-secondary btn-sm'; tidy.textContent = tx('tidy');
      on(tidy,'click', () => {
        let removed = 0;
        content.querySelectorAll('[data-comma-list]').forEach(field => {
          const items = field.value.split(/[,;\n]/).map(value => value.trim()).filter(Boolean);
          const seen = new Set(); const unique = items.filter(value => {const key = value.toLocaleLowerCase(); if (seen.has(key)) return false; seen.add(key); return true;});
          const next = unique.join(', '); removed += items.length - unique.length;
          if (field.value !== next) {field.value = next; field.dispatchEvent(new Event('input',{bubbles:true}));}
        });
        feedback.textContent = removed ? tx(removed === 1 ? 'removedOne' : 'removedMany', {count: removed}) : tx('tidied');
      }); actions.prepend(tidy);
    }
    if (section === 'achievements' || section === 'certifications') addItemComposer(body, section, feedback, on);

    let scheduled = false;
    const schedule = () => { if (scheduled) return; scheduled = true; queueMicrotask(() => { scheduled = false; if (!controller.signal.aborted) update(); }); };
    on(content,'input', event => {if (!event.target.closest('.candidate-guidance,.contribution-builder')) schedule();});
    on(content,'change', event => {if (!event.target.closest('.candidate-guidance,.contribution-builder')) schedule();});
    const observer = new MutationObserver(records => {
      if (records.some(record => [...record.addedNodes,...record.removedNodes].some(node => node.nodeType === 1 && (node.matches('.entry-card') || node.querySelector('.entry-card'))))) schedule();
    });
    observer.observe(content,{childList:true,subtree:true});
    dispose = () => {controller.abort(); observer.disconnect();};
    update();
  });

  function enhanceFields(content) {
    content.querySelectorAll('.edu-degree').forEach(field => {
      let hint = field.parentElement.querySelector('.qualification-guide');
      if (!hint) {hint = document.createElement('p'); hint.className = 'form-hint qualification-guide'; hint.id = `${field.closest('.entry-card').id}-qualification-guide`; field.after(hint); field.setAttribute('aria-describedby',hint.id);}
      const value = field.value.toLowerCase();
      const text = tx(/spm|igcse|gcse|o[ -]?level/.test(value) ? 'qualSchool'
        : /stpm|a[ -]?level|matric|foundation|baccalaureate/.test(value) ? 'qualPreU'
        : /ph\.?d|doctor/.test(value) ? 'qualDoctor'
        : /diploma|bachelor|master|degree|honour/.test(value) ? 'qualDegree'
        : /certificat|professional|course/.test(value) ? 'qualCourse'
        : 'qualOther');
      if (hint.textContent !== text) hint.textContent = text;
    });
    content.querySelectorAll('.points-editor').forEach(field => {
      let note = field.parentElement.querySelector('.writing-feedback');
      if (!note) {note = document.createElement('p'); note.className = 'writing-feedback'; field.after(note);}
      const items = ReGenPoints.lines(field.value);
      const long = items.some(item => item.split(/\s+/).length > 40);
      const ending=items.filter(item=>/[.!?]$/.test(item)).length;
      const text = items.length ? [tx(items.length === 1 ? 'pointOne' : 'pointMany', {count: items.length}), long && tx('shorten'), ending>0&&ending<items.length && tx('punctuation')].filter(Boolean).join(' · ') : tx('onePerLine');
      if (note.textContent !== text) note.textContent = text;
    });
  }

  function addContributionBuilder(field,on){
    if(field.parentElement.querySelector('.contribution-builder'))return;
    const builder=document.createElement('details');builder.className='contribution-builder';
    const summary=document.createElement('summary');summary.textContent=tx('build');
    const body=document.createElement('div');body.className='contribution-body';
    const hint=document.createElement('p');hint.className='form-hint';hint.textContent=tx('buildHint');
    const inputs=[];
    ['action','how','result'].forEach((key,index)=>{
      const group=document.createElement('div');group.className='form-group';
      const caption=document.createElement('label');caption.className='form-label';caption.textContent=tx(key);
      const input=document.createElement('input');input.type='text';input.className='form-input';input.id=`${field.id}-contribution-${index}`;input.maxLength=index?200:240;input.placeholder=tx(`${key}Example`);caption.htmlFor=input.id;
      group.append(caption,input);body.append(group);inputs.push(input);
    });
    const preview=document.createElement('p');preview.className='contribution-preview';preview.setAttribute('aria-live','polite');
    const feedback=document.createElement('p');feedback.className='form-hint';feedback.setAttribute('role','status');
    const add=document.createElement('button');add.type='button';add.className='btn btn-secondary btn-sm';add.textContent=tx('addPoint');add.disabled=true;
    const sentence=()=>inputs.map(input=>input.value.trim().replace(/\s+/g,' ').replace(/[.;]+$/,'')).filter(Boolean).join(' ');
    on(builder,'input',()=>{preview.textContent=sentence();add.disabled=!inputs[0].value.trim();});
    on(add,'click',()=>{
      const line=sentence();if(!inputs[0].value.trim())return;
      const existing=ReGenPoints.lines(field.value),next=ReGenPoints.format([...existing,line]);
      if(existing.length>=50||(field.maxLength>0&&next.length>field.maxLength)){feedback.textContent=tx('entryFull');return;}
      if(existing.some(item=>item.toLowerCase()===line.toLowerCase())){feedback.textContent=tx('pointExists');return;}
      field.value=next;field.dispatchEvent(new Event('input',{bubbles:true}));inputs.forEach(input=>{input.value='';});preview.textContent='';add.disabled=true;feedback.textContent=tx('pointAdded');field.focus();
    });
    body.prepend(hint);body.append(preview,add,feedback);builder.append(summary,body);field.parentElement.append(builder);
  }

  function addItemComposer(body, section, feedback, on) {
    const isCertification = section === 'certifications';
    const composer = document.createElement('div'); composer.className = 'item-composer';
    const heading = document.createElement('h4'); heading.textContent = tx(isCertification ? 'credentialHeading' : 'awardHeading'); composer.append(heading);
    const fields = {};
    const labels = {name:isCertification ? 'certName' : 'awardName',issuer:isCertification ? 'certIssuer' : 'awardIssuer',year:isCertification?'certYear':'awardYear',...(isCertification ? {expiry:'expiryYear'} : {})};
    Object.entries(labels).forEach(([key,label]) => {
      const group = document.createElement('div'); group.className = 'form-group';
      const caption = document.createElement('label'); caption.className = 'form-label'; caption.textContent = tx(label);
      const input = document.createElement('input'); input.type = 'text'; input.className = 'form-input'; input.id = `coach-${section}-${key}`; input.dataset.coachInput = 'true'; input.maxLength = key === 'year' || key === 'expiry' ? 4 : 180;
      if (input.maxLength === 4) input.inputMode = 'numeric';
      caption.htmlFor = input.id; group.append(caption,input); composer.append(group); fields[key] = input;
    });
    let credentialStatus;
    if(isCertification){const group=document.createElement('label');group.className='credential-status-label';group.textContent=tx('status');credentialStatus=document.createElement('select');credentialStatus.className='form-select';credentialStatus.setAttribute('aria-label',tx('statusLabel'));[['completed','completed'],['in-progress','inProgress'],['expired','expired']].forEach(([value,key])=>{const option=document.createElement('option');option.value=value;option.textContent=tx(key);credentialStatus.append(option);});group.append(credentialStatus);composer.append(group);on(credentialStatus,'change',()=>{fields.expiry.disabled=credentialStatus.value==='in-progress';if(fields.expiry.disabled)fields.expiry.value='';});}
    const add = document.createElement('button'); add.type = 'button'; add.className = 'btn btn-secondary btn-sm'; add.textContent = tx('addResume'); add.disabled = true;
    on(composer,'input', () => {add.disabled = !fields.name.value.trim() || !fields.issuer.value.trim();});
    on(add,'click', () => {
      const year = fields.year.value.trim(), expiry = fields.expiry?.value.trim();
      if ((year && !/^\d{4}$/.test(year)) || (expiry && (!/^\d{4}$/.test(expiry) || (year && expiry < year)))) {feedback.textContent = tx('years'); return;}
      const field = document.getElementById(isCertification ? 'cert-points' : 'ach-points');
      const pending=credentialStatus?.value==='in-progress',expired=credentialStatus?.value==='expired';
      const line = `${fields.name.value.trim()} - ${fields.issuer.value.trim()}${pending?' (in progress'+(year?'; expected '+year:'')+')':year?', '+year:''}${expired?' (expired'+(expiry?' '+expiry:'')+')':!pending&&expiry?' (expires '+expiry+')':''}`;
      const current = ReGenPoints.lines(field.value);
      if (current.length >= 50 || ReGenPoints.format([...current,line]).length > field.maxLength) {feedback.textContent = tx('sectionFull'); return;}
      field.value = ReGenPoints.format([...current,line]); field.dispatchEvent(new Event('input',{bubbles:true}));
      Object.values(fields).forEach(input => {input.value = '';}); add.disabled = true;
      feedback.textContent = tx('addedResume'); field.focus();
    });
    composer.append(add); body.insertBefore(composer,body.querySelector('.coach-actions'));
  }
})();
