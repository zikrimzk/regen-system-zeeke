// Run via check-phase02n-http.php with KERJAYAKU_WORKSPACE_FIXES_QA=1.
module.exports = async ({assert, appearance, base, click, enter, evaluate, noOverflow, page, resumeId, save, send, setField, size, wait}) => {
  const widths = [360, 390, 768, 1024, 1440];
  const builder = `/builder?id=${resumeId}&section=`;
  const escape = async () => {
    await send('Input.dispatchKeyEvent', {type:'keyDown', key:'Escape', code:'Escape', windowsVirtualKeyCode:27});
    await send('Input.dispatchKeyEvent', {type:'keyUp', key:'Escape', code:'Escape', windowsVirtualKeyCode:27});
  };

  for (const [theme, lang] of [['light', 'en'], ['dark', 'ms']]) {
    await appearance(theme);
    await page(lang==='ms' ? '/?lang=ms' : '/');
    assert(await evaluate(`document.documentElement.lang === '${lang}-MY' && document.querySelector('link[rel=icon]').getAttribute('href') === '/favicon.ico'`), 'Localized homepage advertises a stable favicon');
    const icon = await fetch(`${base}/favicon.ico`);
    assert(icon.ok && Number(icon.headers.get('content-length')) > 100, 'Brand favicon resolves as a static asset');
    await wait('document.querySelector("#hero-title").getBoundingClientRect().width > 0 && document.fonts.status === "loaded"');
    for (const width of widths) {
      await size(width, 844);
      await noOverflow(`Landing ${lang} at ${width}px`);
      if ([390,1440].includes(width)) await save(`landing-${lang}-${width}`);
    }
    await click('#faq a[href^="/resume-guide"]');
    await wait(`location.pathname==='/resume-guide' && document.readyState==='complete' && document.documentElement.lang==='${lang}-MY'`);
    assert(await evaluate("document.querySelector('link[rel=canonical]').href===location.href && document.querySelectorAll('link[hreflang]').length===3"), 'Guide links to its canonical locale variants');
    for (const width of widths) {
      await size(width, 844);
      await noOverflow(`Guide ${lang} at ${width}px`);
      if ([390,1440].includes(width)) await save(`guide-${lang}-${width}`);
    }
  }

  await appearance('light');
  await size(390, 844);
  await enter('/login?lang=en', 'other');
  assert(await evaluate("document.querySelector('#overview-next-action').textContent.includes('Start your resume') && !document.querySelector('#open-resume-preview')"), 'Empty overview offers resume creation');
  const locked = await evaluate("Api.getMochiStatus().then(r=>!r.access)");
  assert(locked, 'The other candidate has no Mochi entitlement');
  assert(await evaluate(`Api.chatWithMochi({intent:'draftFields',message:'Draft my summary.',screen:'builder',section:'summary',
    draftFields:[{field:'summary',text:''}]}).then(r=>r.status===403 && r.reason==='package')`), 'Draft requests use the server package gate');
  await enter('/login?lang=en');
  await wait('document.querySelector("#overview-resume-progress")?.max===11');
  await click('.overview-section-details summary');
  assert(await evaluate("document.querySelectorAll('.overview-milestones li').length===11 && Boolean(document.querySelector('.overview-milestones a[href$=\"section=additional\"]'))"), 'Checklist shows all eleven sections and links to additional entries');
  await click('.overview-section-details summary');
  await click('#open-resume-preview');
  await wait('document.querySelector("#dashboard-preview-modal").open && document.querySelector("#dashboard-pdf-pages canvas")');
  await escape();
  assert(await evaluate("!document.querySelector('#dashboard-preview-modal').open && document.activeElement.id==='open-resume-preview'"), 'Overview preview restores keyboard focus');
  await click('#download-resume');
  await wait('document.querySelector(".token-dialog[open]")');
  await escape();
  for (const [theme, lang] of [['light','en'],['dark','ms']]) {
    await appearance(theme);
    await page(`/dashboard?lang=${lang}`, 'document.querySelector("#overview-resume-progress")?.max===11');
    for (const width of widths) {
      await size(width, 844);
      await noOverflow(`Overview ${lang} at ${width}px`);
      if ([390,1440].includes(width)) await save(`overview-${lang}-${width}`);
    }
  }

  await appearance('light');
  await size(390, 844);
  await page(builder+'personal&lang=en', 'Boolean(document.querySelector("#photo-upload"))');
  assert(await evaluate(`(async()=>{
    const canvas=document.createElement('canvas'); canvas.width=canvas.height=850;
    const ctx=canvas.getContext('2d'), pixels=ctx.createImageData(850,850);
    let seed=19;
    for(let i=0;i<pixels.data.length;i+=4){seed=(Math.imul(seed,1664525)+1013904223)>>>0;pixels.data[i]=seed>>>24;pixels.data[i+1]=seed>>>16;pixels.data[i+2]=seed>>>8;pixels.data[i+3]=255;}
    ctx.putImageData(pixels,0,0);
    const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',.98));
    const transfer=new DataTransfer(); transfer.items.add(new File([blob],'fixture-portrait.jpg',{type:'image/jpeg'}));
    const input=document.querySelector('#photo-upload'); input.files=transfer.files;
    input.dispatchEvent(new Event('change',{bubbles:true})); return blob.size>512*1024;
  })()`), 'Upload a large synthetic photo through the file input');
  await wait('Api.getResume().then(r=>r.data?.personal?.photoBase64?.length>512*1024)', 'stored photo larger than the old section limit');
  await setField('#p-postcode', '75000');
  await click('#btn-next');
  await wait('Boolean(document.querySelector("#s-summary"))', 'navigation past personal details after photo save');
  assert(await evaluate('Api.getResume().then(r=>r.data.personal.address.includes("75000") && r.data.personal.photoBase64.length>512*1024)'), 'Personal fields and photo persist together');
  assert(await evaluate(`(async()=>{
    const [me,resume]=await Promise.all([Api.getMe(),Api.getResume()]);
    const response=await fetch('/api/resume/${resumeId}/section',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':me.csrfToken},
      body:JSON.stringify({section:'personal',data:resume.data.personal})});
    return response.ok;
  })()`), 'Existing cached clients can still send portrait data with the section');

  await page(builder+'experience', 'Boolean(document.querySelector(".exp-bullet-input"))');
  await wait('Api.getMochiStatus().then(r=>r.liveAvailable)');
  await click('.studio-mochi-chat');
  await wait('document.querySelector("#mochi-panel").matches(":modal") && !document.querySelector("[data-mochi-draft-fields]").hidden');
  const accessibility = await send('Accessibility.getFullAXTree');
  assert(accessibility.nodes.some(node=>node.role?.value==='dialog' && node.name?.value==='Mochi'
    && node.properties?.some(property=>property.name==='modal' && property.value.value===true)), 'Chrome exposes an accessible, named mobile chat modal');
  assert(await evaluate(`(()=>{const d=document.querySelector('#mochi-panel').getBoundingClientRect();return d.width===innerWidth&&d.height===innerHeight;})()`), 'Mobile chat fills the viewport as a modal');
  await evaluate("document.querySelector('#p-postcode,#btn-next')?.focus()");
  assert(await evaluate("document.querySelector('#mochi-panel').contains(document.activeElement)"), 'Modal keeps focus in chat');
  await setField('#mochi-message','I was Inventory Intern at Example Supply. I prepared weekly stock reports for the warehouse.');
  await click('[data-mochi-draft-disclosure] summary');
  await click('[data-mochi-draft-fields] button');
  await wait('document.querySelectorAll(".mochi-draft-review input").length>=2');
  await save('mochi-drafts-en-390');
  await evaluate("document.querySelector('.mochi-draft-review input').click()");
  await click('.mochi-draft-review button[type=submit]');
  await escape();
  assert(await evaluate("!document.querySelector('#mochi-panel').open && document.activeElement.matches('.studio-mochi-chat') && document.querySelector('.exp-title').value==='Inventory Intern' && document.querySelector('.exp-company').value!=='Example Supply'"), 'Mochi applies only the checked field and restores focus');
  await wait(`Api.getResume().then(r=>r.data?.experience[0]?.jobTitle==='Inventory Intern')`, 'accepted Mochi draft persisted through normal autosave');

  for (const width of widths) {
    await size(width, 844);
    await click('.studio-mochi-chat');
    await noOverflow(`Mochi at ${width}px`);
    assert(await evaluate(`(()=>{const panel=document.querySelector('#mochi-panel');const dims=panel.getBoundingClientRect();const toolbar=document.querySelector('.workbench-header').getBoundingClientRect();return ${width < 761} ? panel.matches(':modal') && dims.width===innerWidth && dims.height===innerHeight : !panel.matches(':modal') && dims.top>=toolbar.bottom && dims.height>=innerHeight-toolbar.bottom-40 && dims.right<=innerWidth;})()`), 'Chat mode and dimensions match viewport '+width);
    if ([390,1440].includes(width)) await save(`mochi-${width}`);
    await escape();
  }
  await appearance('dark', true);
  await page(builder+'experience&lang=ms', 'Boolean(document.querySelector(".exp-bullet-input"))');
  await click('.studio-mochi-chat');
  await wait('!document.querySelector("[data-mochi-draft-fields]").hidden');
  assert(await evaluate("getComputedStyle(document.querySelector('#mochi-panel')).backdropFilter==='none' && document.querySelector('[data-mochi-draft-fields] label').textContent.includes('Medan resume')"), 'Reduced transparency and Bahasa Melayu work in Mochi');
  await save('mochi-ms-1440');
  await escape();

  await appearance('light');
  await page(builder+'experience&lang=en', 'Boolean(document.querySelector(".exp-bullet-input"))');
  await setField('.exp-bullet-input', 'Prepared stock reports.\nHelped with warehouse files.\nChecked delivery logs.');
  await evaluate(`(()=>{
    window.ReGenAI.setQuota({remaining:10,costs:{refine:1}});
    const button=document.querySelector('.ai-section-request'); button.disabled=false;
    Api.suggestResumeSection=async()=>({success:true,suggestion:{entries:[{index:0,bullets:[
      {index:0,text:'Prepared reports for stock records.'},{index:1,text:'Organised warehouse files.'},{index:2,text:'Reviewed delivery logs.'}
    ]} ]}});
  })()`);
  await click('.ai-section-request');
  await wait('document.querySelectorAll(".ai-change-list input").length===3');
  assert(await evaluate("document.querySelector('.ai-apply-all').disabled"), 'Refine Me requires a selection when there are multiple changes');
  await evaluate("document.querySelectorAll('.ai-change-list input')[1].click()");
  for (const width of widths) {
    await size(width, 844);
    await noOverflow(`Refine Me at ${width}px`);
  }
  await size(390, 844);
  await evaluate("document.querySelector('.ai-section-result').scrollIntoView({block:'start'})");
  await save('refine-selected-390');
  await appearance('dark');
  await wait('document.documentElement.dataset.theme==="dark"');
  assert(await evaluate(`(()=>{
    const colors=[getComputedStyle(document.querySelector('.ai-change-label')).color,getComputedStyle(document.querySelector('.ai-change-item')).backgroundColor];
    const l=colors.map(color=>color.match(/\\d+/g).slice(0,3).map(Number).map(value=>{const s=value/255;return s<=.04045 ? s/12.92 : ((s+.055)/1.055)**2.4;})
      .reduce((sum,value,index)=>sum+value*[.2126,.7152,.0722][index],0));
    return (Math.max(...l)+.05)/(Math.min(...l)+.05)>=4.5;
  })()`), 'Refine Me selection labels meet normal-text contrast in dark mode');
  await save('refine-dark-390');
  await click('.ai-apply-all');
  assert(await evaluate("JSON.stringify(ReGenPoints.lines(document.querySelector('.exp-bullet-input').value))===JSON.stringify(['Prepared stock reports.','Organised warehouse files.','Checked delivery logs.'])"), 'Refine Me applies only the second point');
};
