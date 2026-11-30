// Run via check-phase02n-http.php with KERJAYAKU_KPROGRESS_QA=1.
module.exports = async ({assert,appearance,click,enter,evaluate,noOverflow,page,resumeId,save,send,size,wait}) => {
  const widths = [360,390,768,1024,1440];
  for (const [theme,lang] of [['light','en'],['dark','ms']]) {
    await appearance(theme);
    await page(`/?lang=${lang}`);
    const hero = lang === 'ms' ? 'Bina resume anda. Jom mohon.' : 'Build your resume. Jom mohon.';
    assert(await evaluate("document.querySelector('#hero-title').textContent.trim()==="+JSON.stringify(hero)+" && document.querySelector('#progress-title').textContent.trim()==='K-Progress'"), 'Landing uses a localised resume heading and the K-Progress name');
    await evaluate("document.querySelector('[data-reject-privacy]')?.click()");
    for (const width of widths) {
      await size(width, 844);
      await noOverflow('Landing '+lang+' '+width);
    }
    await evaluate("document.querySelector('.progress-art img').scrollIntoView({block:'center', behavior:'instant'})");
    await wait("document.querySelector('.progress-art img').naturalWidth>0 && document.querySelector('.progress-art img').currentSrc.includes('dashboard-progress-closeup')", 'the supplied K-Progress product image');
    await evaluate("document.querySelector('.landing-mochi-chat img').scrollIntoView({block:'center', behavior:'instant'})");
    await wait("document.querySelector('.landing-mochi-chat img').naturalWidth>0 && document.querySelector('.landing-mochi-chat img').currentSrc.includes('mochi-chat-laptop')", 'the supplied Mochi chat laptop mockup');
    await size(390, 844);
    await wait("document.querySelector('.landing-mochi-chat img').naturalWidth>0 && document.querySelector('.landing-mochi-chat img').currentSrc.includes('mochi-chat-mobile')", 'the supplied Mochi chat phone mockup');
    await size(1440, 844);
    await evaluate("document.querySelector('.progress-art img').scrollIntoView({block:'center', behavior:'instant'})");
    await save('landing-kprogress-'+lang);
    await page(`/privacy?lang=${lang}`);
    const surfaces = `(()=>{const header=document.querySelector('.product-header'), intro=document.querySelector('.policy-intro'),
      layout=document.querySelector('.policy-layout');return [getComputedStyle(header).backgroundColor, getComputedStyle(intro).backgroundImage,
      getComputedStyle(layout).gridTemplateColumns, getComputedStyle(document.querySelector('.policy-contents')).position];})()`;
    const privacy = await evaluate(surfaces);
    await page(`/resume-guide${lang==='ms'?'?lang=ms':''}`);
    assert(JSON.stringify(await evaluate(surfaces))===JSON.stringify(privacy), 'Guide shares the Privacy page header, introduction and columns');
    assert(await evaluate("document.querySelectorAll('.policy-languages a').length===2 && document.querySelectorAll('.policy-contents li').length===6"), 'Guide offers two languages and a contents list');
    for (const width of widths) {
      await size(width, 844);
      await noOverflow('Guide '+lang+' '+width);
      if ([390,1440].includes(width)) await save('guide-'+lang+'-'+width);
    }
    await click('.policy-contents a[href="#evidence"]');
    assert(await evaluate("location.hash==='#evidence'"), 'Guide contents links move to their section');
  }

  await appearance('light');
  await size(390, 844);
  await enter('/login?lang=en', 'other');
  assert(await evaluate("document.querySelector('#overview-next-action h2').textContent==='Start your resume' && !document.querySelector('#download-resume') && document.querySelector('.progress-letters-header strong').textContent==='0'"), 'New candidate sees the resume entry point and their own empty letters');
  await enter('/login?lang=en');
  for (const [theme,lang] of [['light','en'],['dark','ms']]) {
    await appearance(theme);
    await page(`/dashboard?lang=${lang}`, 'Boolean(document.querySelector("#overview-resume-progress"))');
    assert(await evaluate("document.querySelector('h1').textContent==='K-Progress' && document.querySelector('.progress-letters-header strong').textContent==='4' && document.querySelectorAll('.progress-letter-list a').length===3"), 'Candidate sees the real count and three latest letters');
    assert(await evaluate("document.querySelector('#download-resume') && document.querySelector('#open-resume-preview') && document.querySelector('.progress-review h2')"), 'Preview, download and review are present in the candidate workspace');
    for (const width of widths) {
      await size(width, 844);
      await noOverflow('K-Progress '+lang+' '+width);
      const desktop = width>=981;
      assert(await evaluate(`(()=>{const a=document.querySelector('.progress-resume').getBoundingClientRect(),b=document.querySelector('.progress-review').getBoundingClientRect();return ${desktop} ? b.left>a.right : b.top>=a.bottom;})()`), 'Desktop uses side-by-side review and mobile follows the reading order');
      if ([390,1440].includes(width)) await save('kprogress-'+lang+'-'+width);
    }
    await click('.overview-section-details summary');
    assert(await evaluate("document.querySelectorAll('.overview-milestones a').length===11 && document.querySelector('#overview-resume-progress').max===11"), 'All eleven sections contribute to overall coverage');
    await page(`/builder?id=${resumeId}&section=personal&lang=${lang}`, 'Boolean(document.querySelector("#p-fullname"))');
    await click('#resume-layout-settings');
    await wait('Boolean(document.querySelector(".document-settings-dialog[open]"))', 'the Appearance dialog');
    const context = lang === 'ms' ? ['Konteks permohonan', 'Pelajar atau graduan', 'Huraian kerja atau syarat permohonan']
      : ['Application context', 'Student or graduate', 'Job description or application requirements'];
    assert(await evaluate(`(()=>{const dialog=document.querySelector('.document-settings-dialog[open]');
      return dialog.querySelector('[data-resume-only] summary').textContent===${JSON.stringify(context[0])}
        && dialog.querySelector('#writing-careerStage option[value=graduate]').textContent===${JSON.stringify(context[1])}
        && dialog.querySelector('label[for=writing-jobDescription]').textContent.startsWith(${JSON.stringify(context[2])});})()`), 'The guide uses the actual writing controls in both languages');
    await click('#close-document-settings');
  }

  await appearance('light');
  await page(`/builder?id=${resumeId}&section=personal&lang=en`, 'Boolean(document.querySelector("#p-fullname"))');
  const parity = await evaluate(`(async()=>{
    const library=await import('/lib/pdfjs/pdf.min.mjs');
    library.GlobalWorkerOptions.workerSrc='/lib/pdfjs/pdf.worker.min.mjs';
    const client=await Api.getResume(), original=client.data;
    const saved=async align=>{const result=await Api.saveSection('documentSettings',{sectionOrder:original.sectionOrder,
      appearance:{...original.appearance,headerAlign:align},writing:original.writing}); if(!result.success)throw new Error(result.message);};
    const pdf=async response=>{
      if(!response.ok)throw new Error('PDF endpoint returned '+response.status);
      return {revision:response.headers.get('X-Document-Revision'),position:await position(new Uint8Array(await response.arrayBuffer()))};
    };
    const position=async bytes=>{
      const document=await library.getDocument({data:bytes,standardFontDataUrl:'/lib/pdfjs/standard_fonts/',useWasm:false}).promise;
      try {const page=await document.getPage(1), items=(await page.getTextContent()).items;
        const name=items.find(item=>item.str?.includes(original.personal.fullName));
        if(!name) throw new Error('Missing candidate header');
        return name.transform[4];
      } finally {await document.destroy();}
    };
    const resumePreview='/api/pdf/${resumeId}/document', resumeExport='/api/pdf/${resumeId}/generate';
    const overview=await Api.getOverview(), letterId=overview.recentLetters[0].id;
    const letter=(await Api.getCoverLetter(letterId)).data;
    const letterPreview='/api/cover-letters/'+letterId+'/document', letterExport='/api/cover-letters/'+letterId+'/pdf';
    await saved('left');
    const left=await pdf(await fetch(resumePreview,{cache:'no-store'}));
    const leftLetter=await pdf(await fetch(letterPreview,{cache:'no-store'}));
    await saved('center');
    const mismatch=await fetch(resumeExport,{headers:{'X-Document-Revision':left.revision},cache:'no-store'});
    const letterMismatch=await fetch(letterExport,{headers:{'X-Document-Revision':leftLetter.revision},cache:'no-store'});
    const resumeDraft=await position(await Api.documentDraft({...original,appearance:{headerAlign:'left'}}));
    const letterDraft=await position(await Api.letterDraftPdf({letter}));
    const center=await pdf(await fetch(resumePreview,{cache:'no-store'}));
    const centerLetter=await pdf(await fetch(letterPreview,{cache:'no-store'}));
    const download=await pdf(await fetch(resumeExport,{headers:{'X-Document-Revision':center.revision},cache:'no-store'}));
    const letterDownload=await pdf(await fetch(letterExport,{headers:{'X-Document-Revision':centerLetter.revision},cache:'no-store'}));
    return {left,leftLetter,center,centerLetter,download,letterDownload,resumeDraft,letterDraft,
      mismatch:(await mismatch.json()).code,letterMismatch:(await letterMismatch.json()).code};
  })()`, 75000);
  assert(parity.mismatch==='DOCUMENT_CHANGED' && parity.letterMismatch==='DOCUMENT_CHANGED', 'Exports detect and refuse a superseded preview');
  assert(parity.center.position > parity.left.position+60 && parity.centerLetter.position > parity.leftLetter.position+60, 'Both document headers really move when centred');
  assert(parity.center.revision===parity.download.revision && parity.center.position===parity.download.position && parity.center.position===parity.resumeDraft,
    'Resume draft, saved preview and downloaded PDF use the same header position');
  assert(parity.centerLetter.revision===parity.letterDownload.revision && parity.centerLetter.position===parity.letterDownload.position && parity.centerLetter.position===parity.letterDraft,
    'Cover letter draft, saved preview and downloaded PDF use the same header position');
  await size(390,844);
  await page('/dashboard?lang=en', 'Boolean(document.querySelector("#open-resume-preview"))');
  await click('#account-menu-toggle');
  await click('[data-feedback-open]');
  await wait('Boolean(document.querySelector(".feedback-dialog[open]"))');
  assert(await evaluate('!document.querySelector(".feedback-launcher")'), 'Feedback stays available from the account menu without covering candidate actions');
  await click('.feedback-dialog [data-later]');
  await wait('!document.querySelector(".feedback-dialog")');
  await click('#open-resume-preview');
  await wait('Boolean(document.querySelector("#dashboard-pdf-pages canvas")?.width && !document.querySelector("#dashboard-pdf-pages[aria-busy=true]"))');
  await save('kprogress-resume-preview');
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
  await wait('!document.querySelector("#dashboard-preview-modal").open && document.activeElement.id==="open-resume-preview"');
  await evaluate('document.activeElement.blur()');
  await size(560, 844);
  await save('progress-landing-art', {format:'webp', clip:{x:0,y:0,width:560,height:574,scale:1}});
};
