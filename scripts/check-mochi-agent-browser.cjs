const assert = require('node:assert/strict');
const {mkdirSync} = require('node:fs');
const {join} = require('node:path');
const {chromium} = require(process.env.REGEN_NODE_MODULES ? join(process.env.REGEN_NODE_MODULES,'playwright') : 'playwright');
const [base,resume,letter,language] = process.argv.slice(2);
const evidence = join('tmp','mochi-agent-evidence');
const widths = [360,390,768,1024,1440];
mkdirSync(evidence, {recursive:true});

async function noOverflow(page, label) {
  const overflow = await page.evaluate(() => {
    const root=document.documentElement;
    if (root.scrollWidth<=root.clientWidth+1) return [];
    return [['viewport',root.clientWidth,root.scrollWidth],...Array.from(document.querySelectorAll('body *'))
      .filter(node=>node.getBoundingClientRect().right>root.clientWidth+1)
      .slice(0,8).map(node=>[node.localName,node.id,String(node.className),Math.round(node.getBoundingClientRect().right)])];
  });
  assert.deepEqual(overflow,[],label);
  const panel = page.locator('#mochi-panel[open]');
  if (await panel.isVisible()) {
    const bounds = await panel.boundingBox();
    const viewport = page.viewportSize();
    assert(bounds.x >= -1 && bounds.y >= -1 && bounds.x + bounds.width <= viewport.width + 1
      && bounds.y + bounds.height <= viewport.height + 1, label + ' chat stays in the viewport');
  }
}

async function openMochi(page) {
  const opener = page.locator('.mochi-header-chat:visible, .mochi-float-chat:visible').first();
  await opener.click();
  const dialog = page.locator('#mochi-panel');
  await dialog.locator('#mochi-message').waitFor();
  return {dialog,opener};
}

async function textContrast(page, foreground, background) {
  const ratio = await page.evaluate(([foreground,background])=>{
    const luminance = color => {
      const [r,g,b]=color.match(/[\d.]+/g).slice(0,3).map(value=>{
        const channel=Number(value)/255;
        return channel<=0.04045 ? channel/12.92 : ((channel+0.055)/1.055)**2.4;
      });
      return 0.2126*r+0.7152*g+0.0722*b;
    };
    const fg=luminance(getComputedStyle(document.querySelector(foreground)).color);
    const bg=luminance(getComputedStyle(document.querySelector(background)).backgroundColor);
    return (Math.max(fg,bg)+0.05)/(Math.min(fg,bg)+0.05);
  },[foreground,background]);
  assert(ratio>=4.5,foreground+' normal text contrast measured '+ratio.toFixed(2));
}

async function say(dialog, words) {
  const input = dialog.locator('#mochi-message');
  await input.fill(words);
  await input.press('Enter');
}

(async () => {
  const browser = await chromium.launch({channel:'chrome', headless:true, args:['--disable-background-networking']});
  try {
    for (const [theme,lang] of [['light','en'],['dark','ms']].filter(([,lang])=>!language || language===lang)) {
      const context = await browser.newContext({viewport:{width:390,height:844},reducedMotion:'reduce',colorScheme:theme,hasTouch:true});
      const login = await context.request.post(base+'/api/auth/login',{data:{email:'amina@qa.regen.local',password:'New-Password-567890'},headers:{origin:base}});
      assert.equal(login.status(),200);
      const page = await context.newPage();
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      page.setDefaultTimeout(12000);
      await page.goto(base+'/dashboard?lang='+lang);
      const progress = page.locator('#overview-resume-progress');
      await progress.waitFor({state:'attached'});
      assert.equal(await progress.getAttribute('max'),'11');
      for (const width of widths) {
        await page.setViewportSize({width,height:844});
        await noOverflow(page,'K-Progress '+lang+' '+width);
        if ([390,1440].includes(width)) await page.screenshot({path:join(evidence,`progress-${theme}-${width}.png`)});
      }
      await page.locator('#progress-group-core').focus();
      await page.keyboard.press('Enter');
      assert.equal(await page.locator('.overview-milestones li:visible').count(),4);
      assert.equal(await page.locator('#progress-section-summary').evaluate(node=>node===document.activeElement),true);
      await page.locator('#progress-group-optional').click();
      assert.equal(await page.locator('.overview-milestones li:visible').count(),7);
      await page.locator('#progress-show-all').click();
      assert.equal(await page.locator('.overview-milestones li:visible').count(),11);
      await textContrast(page,'.progress-group-count','.progress-group');
      await page.evaluate(()=>{document.documentElement.style.fontSize='200%';});
      await noOverflow(page,'K-Progress at 200% text size');
      await page.evaluate(()=>{document.documentElement.style.removeProperty('font-size');});

      await page.goto(base+'/profile?lang='+lang);
      await page.setViewportSize({width:390,height:844});
      const {dialog,opener}=await openMochi(page);
      await say(dialog,'summary ni kena tulis apa?');
      await page.waitForURL(url=>url.pathname==='/builder' && url.searchParams.get('section')==='summary');
      await dialog.getByText('What role are you targeting?').waitFor();
      await say(dialog,'I built an inventory dashboard');
      const card = dialog.locator('.mochi-proposal');
      await card.locator('dd').filter({hasText:'Web development candidate who built an inventory dashboard.'}).waitFor();
      assert.equal(await card.locator('dd').getAttribute('lang'),'en');
      await card.locator('details').last().locator('summary').click();
      await card.getByText('built an inventory dashboard',{exact:true}).waitFor();
      await textContrast(page,'.mochi-proposal-values dd','.mochi-proposal-values');
      await page.evaluate(()=>{document.documentElement.style.fontSize='200%';});
      assert.equal(await card.evaluate(node=>node.scrollWidth<=node.clientWidth+1),true,'Proposal text reflows at 200%');
      await page.evaluate(()=>{document.documentElement.style.removeProperty('font-size');});
      for (const width of widths) {
        await page.setViewportSize({width,height:844});
        await noOverflow(page,'Mochi '+lang+' '+width);
        const isModal = await dialog.evaluate(el=>el.matches(':modal'));
        assert.equal(isModal,width<=760);
        if ([390,1440].includes(width)) await page.screenshot({path:join(evidence,`mochi-${theme}-${width}.png`)});
      }
      await page.setViewportSize({width:390,height:844});
      await page.waitForFunction(()=>document.querySelector('#mochi-panel').matches(':modal'));
      await page.keyboard.press('Escape');
      await dialog.waitFor({state:'hidden'});
      await page.waitForFunction(()=>document.activeElement.matches('[data-mochi-open]'));
      await opener.click();
      if (lang==='en') {
        const mochiStatus = await page.evaluate(()=>Api.getMochiStatus());
        await page.route('**/api/mochi/status', route=>route.fulfill({
          json:{...mochiStatus,chatAllowed:false,liveAvailable:false},
        }),{times:1});
        await page.evaluate(()=>window.dispatchEvent(new CustomEvent('regen:live-change',{detail:{topic:'store'}})));
        await dialog.getByText('Your chat allowance is used up.',{exact:false}).waitFor();
        const [saved] = await Promise.all([
          page.waitForResponse(response=>response.url()===base+'/api/mochi/apply'),
          card.getByRole('button',{name:'Apply and save'}).click(),
        ]);
        const outcome = await saved.json();
        assert.equal(outcome.success,true,'Apply failed: '+JSON.stringify({status:saved.status(),reason:outcome.reason,message:outcome.message,code:outcome.code}));
        await card.getByRole('link',{name:'Open document'}).waitFor();
        await card.getByRole('link',{name:'Open document'}).click();
        assert.equal(await page.locator('#s-summary').inputValue(),'Web development candidate who built an inventory dashboard.');
      } else {
        await card.getByRole('button',{name:'Buang cadangan',exact:false}).click();
        await card.waitFor({state:'detached'});
      }
      for (const route of ['/mochi','/store','/profile','/builder?id='+resume+'&section=experience','/cover-letters?id='+letter]) {
        await page.setViewportSize({width:390,height:844});
        await page.goto(base+route+(route.includes('?')?'&':'?')+'lang='+lang);
        const ready = route==='/mochi' ? '[data-mochi-den]' : route==='/store' ? '.store-wallet-breakdown'
          : route==='/profile' ? '#profile-form' : route.startsWith('/builder') ? '.exp-company' : '#letter-body';
        await page.locator(ready).first().waitFor();
        for (const width of widths) {
          await page.setViewportSize({width,height:844});
          await noOverflow(page,route+' '+lang+' '+width);
          if ([390,1440].includes(width)) await page.screenshot({path:join(evidence,`surface-${route.split('?')[0].slice(1)}-${theme}-${width}.png`)});
        }
      }
      if (lang==='en') {
        const {dialog:letterChat}=await openMochi(page);
        await say(letterChat,'Help draft my Operations Intern cover letter. I trained the warehouse team.');
        const letterCard = letterChat.locator('.mochi-proposal');
        await letterCard.getByRole('button',{name:'Apply and save'}).click();
        await letterCard.getByRole('link',{name:'Open document'}).waitFor();
        assert.match(await page.locator('#letter-body').inputValue(),/trained the warehouse team/);
        await page.route('**/api/store?**', async route => {
          await route.fulfill({status:503,json:{success:false,message:'Package catalogue is temporarily unavailable.'}});
        },{times:1});
        await page.goto(base+'/store?lang=en');
        await page.locator('.store-load-recovery').getByText('Package catalogue is temporarily unavailable.').waitFor();
        await page.locator('.store-load-recovery').getByRole('button',{name:'Try again'}).click();
        await page.locator('.store-wallet-breakdown').waitFor();
        assert.equal(await page.locator('.store-load-recovery').isVisible(),false);
        await page.goto(base+'/dashboard?lang=en');
        const {dialog:progressChat}=await openMochi(page);
        assert.equal(await progressChat.locator('[data-mochi-draft-disclosure]').count(),0);
        const sharing = progressChat.getByRole('button',{name:'Use saved documents'});
        assert.equal(await sharing.getAttribute('aria-pressed'),'false');
        await sharing.tap();
        await say(progressChat,'Can you improve my teaching experience?');
        await progressChat.getByText('Do you mean your Teaching Assistant role or the Teaching Experience section?').waitFor();
        await page.goto(base+'/store?lang=en');
        const {dialog:storeChat}=await openMochi(page);
        assert.equal(await storeChat.getByRole('button',{name:'Use saved documents'}).getAttribute('aria-pressed'),'true');
        await storeChat.getByText('Do you mean your Teaching Assistant role or the Teaching Experience section?').waitFor();
        await page.route('**/api/mochi/chat', route=>route.fulfill({
          status:429, json:{success:false,reason:'busy'},
        }),{times:1});
        await say(storeChat,'The first point under Teaching Experience, please.');
        await storeChat.getByText('Mochi is busy. Try again in a moment.').waitFor();
        await storeChat.getByRole('button',{name:'Try again',exact:true}).tap();
        await page.waitForURL(url=>url.pathname==='/builder' && url.searchParams.get('section')==='additional');
        const revision=storeChat.locator('.mochi-proposal');
        await revision.getByText('Helped pupils practise working with fractions.',{exact:true}).waitFor();
        await revision.getByText('Helped pupils practise fractions.',{exact:true}).first().waitFor();
        assert.match(await revision.locator('.mochi-proposal-destination').textContent(),/Teaching Experience · 1/);
        await page.screenshot({path:join(evidence,'mochi-cross-page-revision.png')});
        await revision.getByRole('button',{name:'Apply and save'}).click();
        await revision.getByRole('link',{name:'Open document'}).waitFor();
        await storeChat.getByRole('button',{name:'Use saved documents'}).click();
        await storeChat.locator('[data-mochi-resume][aria-pressed="false"]').waitFor();
        assert.equal(await storeChat.getByRole('button',{name:'Use saved documents'}).getAttribute('aria-pressed'),'false');
        assert.equal(await storeChat.getByText('The first point under Teaching Experience, please.').count(),0);
        await page.reload();
        const {dialog:resetChat}=await openMochi(page);
        assert.equal(await resetChat.getByText('Can you improve my teaching experience?',{exact:true}).count(),0);
        await say(resetChat,'Can you improve my teaching experience?');
        await resetChat.getByText('Turn on saved documents or paste the point you want to improve.').waitFor();

        await page.goto(base+'/store?lang=en');
        const {dialog:reviewChat}=await openMochi(page);
        const daily = await reviewChat.locator('[data-mochi-model]').textContent();
        assert.match(daily,/of \d+ daily AI requests left/);
        assert.equal(await reviewChat.getByText('Live replies use your chat allowance and send messages to OpenAI.').count(),0);
        await say(reviewChat,'Mochi, resume aku okay x, cun x?');
        await page.waitForURL(url=>url.pathname==='/builder' && url.searchParams.get('review')==='1');
        await page.locator('#resume-review-title').waitFor({state:'attached'});
        await reviewChat.getByText(/semak resume tersimpan|checked your saved resume/).waitFor();
        assert.equal(await reviewChat.locator('[data-mochi-model]').textContent(),daily);
        await page.setViewportSize({width:390,height:844});
        await page.screenshot({path:join(evidence,'mochi-review-navigation-390.png')});

        await say(reviewChat,'Mochi, aku pernah kerja dekat 99 Speedmart');
        await page.waitForURL(url=>url.pathname==='/builder' && url.searchParams.get('section')==='experience');
        await reviewChat.getByText(/jawatan anda di 99 Speedmart|your role at 99 Speedmart/).waitFor();
        assert.match(await reviewChat.getByRole('link',{name:'99 Speedmart'}).getAttribute('href'),/^https:\/\/99speedmart\.com\.my/);

        await say(reviewChat,'I have created one project during my internship, the project called ABD System');
        await page.waitForURL(url=>url.pathname==='/builder' && url.searchParams.get('section')==='projects');
        await reviewChat.getByText('What part of ABD System did you build yourself?').waitFor();
        await say(reviewChat,'I built the check-in flow in PHP.');
        const project=reviewChat.locator('.mochi-proposal');
        await project.locator('dd').filter({hasText:/^ABD System$/}).waitFor();
        await project.locator('dd').filter({hasText:/^Built the check-in flow in PHP\.$/}).waitFor();
        await project.getByRole('button',{name:'Discard proposal'}).click();
        await say(reviewChat,'I gave a lightning talk about accessibility at a meetup.');
        await reviewChat.getByText('Would you like to list the talk under More sections as a presentation?').waitFor();
        assert.match(page.url(),/section=projects/);
        await reviewChat.getByRole('link',{name:'Open More sections',exact:true}).click();
        try {
          await page.waitForURL(url=>url.pathname==='/builder' && url.searchParams.get('section')==='additional');
        } catch (error) {
          const state=await page.evaluate(()=>({
            location:location.pathname+location.search,
            status:document.querySelector('[data-mochi-status]').textContent,
            dialogs:[...document.querySelectorAll('dialog[open]')].map(dialog=>dialog.id),
            canNavigate:Stepper.canNavigateForMochi(), hidden:document.hidden,
          }));
          throw new Error('More sections jump stalled: '+JSON.stringify(state)+'; '+errors.join(', '),{cause:error});
        }
        await reviewChat.getByRole('button',{name:'Clear chat',exact:true}).tap();
        await reviewChat.getByText('Remove this conversation and its pending suggestions?',{exact:false}).waitFor();
        await reviewChat.getByRole('button',{name:'Cancel',exact:true}).tap();
        await reviewChat.getByText('What part of ABD System did you build yourself?').waitFor();
        await reviewChat.getByRole('button',{name:'Clear chat',exact:true}).tap();
        await reviewChat.locator('[data-mochi-confirm-clear]').tap();
        await reviewChat.getByText('What part of ABD System did you build yourself?').waitFor({state:'detached'});
        assert.equal(await reviewChat.getByText('What part of ABD System did you build yourself?').count(),0);
        assert.equal(await page.evaluate(()=>sessionStorage.getItem('kerjayaku-mochi-chat')),null);

        await say(reviewChat,'Mochi, resume aku okay x, cun x?');
        await page.locator('#resume-review-title').waitFor({state:'attached'});
        await reviewChat.getByText(/semak resume tersimpan|checked your saved resume/).waitFor();
        await page.evaluate(()=>{
          const key='kerjayaku-mochi-chat';
          const state=JSON.parse(sessionStorage.getItem(key));
          state.startedAt=Date.now()-23*60*60*1000-1000;
          sessionStorage.setItem(key,JSON.stringify(state));
          window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true}));
        });
        await reviewChat.getByText(/semak resume tersimpan|checked your saved resume/).waitFor({state:'detached'});

        await page.setViewportSize({width:1440,height:844});
        await page.goto(base+'/profile?lang=en');
        const firstName=page.locator('#first-name');
        await firstName.fill('Amina QA');
        const {dialog:profileChat}=await openMochi(page);
        await say(profileChat,'Is my resume okay?');
        await profileChat.getByText('Finish or save your current edits before opening the next section.').waitFor();
        assert.match(page.url(),/\/profile/);
        assert.equal(await firstName.inputValue(),'Amina QA');
        const [profileSaved]=await Promise.all([
          page.waitForResponse(response=>response.url()===base+'/api/profile' && response.request().method()!=='GET'),
          page.locator('#profile-save').press('Enter'),
        ]);
        assert.equal((await profileSaved.json()).success,true);
        await page.locator('#profile-feedback').filter({hasText:'Details saved.'}).waitFor();
        await profileChat.getByRole('link',{name:'Open Resume review',exact:true}).click();
        await page.waitForURL(url=>url.pathname==='/builder' && url.searchParams.get('review')==='1');

        await page.goto(base+'/builder?id='+resume+'&section=education&lang=en');
        await page.locator('.edu-inst').first().waitFor();
        const {dialog:educationChat}=await openMochi(page);
        await educationChat.getByRole('button',{name:'Use saved documents'}).click();
        await say(educationChat,'Update education: untuk spm 2016-01 habis 2020-12, untuk diploma 2021-08 habis 2024-03');
        const education=educationChat.locator('.mochi-proposal');
        await education.getByText('Update study dates',{exact:true}).waitFor();
        const fields=education.locator('.mochi-proposal-values');
        assert.equal(await fields.count(),2);
        assert.match(await fields.first().textContent(),/SPM|Sijil Pelajaran Malaysia/);
        assert.match(await fields.first().textContent(),/2016-01.*2020-12/s);
        assert.match(await fields.last().textContent(),/2021-08.*2024-03/s);
        for (const width of widths) {
          await page.setViewportSize({width,height:844});
          await noOverflow(page,'Education batch '+width);
          assert.equal(await education.evaluate(node=>node.scrollWidth<=node.clientWidth+1),true);
        }
        await page.emulateMedia({colorScheme:'dark',reducedMotion:'reduce'});
        await page.setViewportSize({width:390,height:844});
        await education.scrollIntoViewIfNeeded();
        await page.screenshot({path:join(evidence,'mochi-education-batch-390.png')});
        await education.getByRole('button',{name:'Apply and save'}).tap();
        await education.getByText('Change saved.',{exact:false}).waitFor();
        const storedEducation=await page.evaluate(async()=> (await Api.getResume()).data.education);
        assert.deepEqual(storedEducation.map(entry=>entry.endDate),['2020-12','2024-03']);
      }
      await page.emulateMedia({colorScheme:theme,reducedMotion:'reduce'});
      await page.goto(base+'/mochi?lang='+lang);
      await page.setViewportSize({width:390,height:844});
      if (await page.locator('html').getAttribute('data-theme')!==theme) {
        await page.locator('.appearance-toggle').click();
        await page.locator('[data-appearance-choice="'+theme+'"]').click();
      }
      assert.equal(await page.locator('html').getAttribute('data-theme'),theme);
      const memoryChat=(await openMochi(page)).dialog;
      await memoryChat.locator('[data-mochi-options-button]').click();
      const memoryButton=memoryChat.locator('[data-mochi-memory]');
      await memoryButton.waitFor();
      for (const width of widths) {
        await page.setViewportSize({width,height:844});
        await noOverflow(page,'Mochi chat storage preference '+lang+' '+width);
        if ([390,1440].includes(width)) await page.screenshot({path:join(evidence,'mochi-memory-'+theme+'-'+width+'.png')});
      }
      await page.setViewportSize({width:390,height:844});
      assert.equal(await memoryButton.getAttribute('aria-pressed'),'false');
      await textContrast(page,'[data-mochi-memory]','[data-mochi-memory]');
      await page.evaluate(()=>{document.documentElement.style.fontSize='200%';});
      await noOverflow(page,'Mochi account storage at 200% text size');
      await page.evaluate(()=>{document.documentElement.style.removeProperty('font-size');});
      await memoryButton.focus();
      await page.keyboard.press('Enter');
      await page.waitForFunction(()=>document.querySelector('[data-mochi-memory]').getAttribute('aria-pressed')==='true');
      if (lang==='en') {
        await memoryChat.locator('[data-mochi-options-button]').click();
        await say(memoryChat,'Prepare a support ticket about my PDF button not responding.');
        await memoryChat.locator('.mochi-proposal').filter({hasText:'PDF download button does not respond'}).waitFor();
      }
      await page.reload();
      const restoredChat=(await openMochi(page)).dialog;
      if (lang==='en') {
        const support=restoredChat.locator('.mochi-proposal').filter({hasText:'PDF download button does not respond'});
        await page.screenshot({path:join(evidence,'mochi-support-draft-390.png')});
        await support.getByRole('button',{name:'Review in Support'}).click();
        await page.waitForURL(url=>url.pathname==='/support'&&url.searchParams.get('new')==='1');
        const form=page.locator('#support-create');
        await form.waitFor();
        assert.equal(await form.locator('[name="subject"]').inputValue(),'');
        await restoredChat.getByRole('button',{name:'Use in support form'}).click();
        assert.equal(await form.locator('[name="subject"]').inputValue(),'PDF download button does not respond');
        assert.equal(await form.locator('[name="category"]').inputValue(),'resume');
        assert.equal(await form.locator('[name="body"]').inputValue(),'I clicked Download PDF. The button did not respond.');
        assert.equal(await form.locator('[name="subject"]').evaluate(field=>field===document.activeElement),true);
        await page.goto(base+'/mochi?lang=en');
        await openMochi(page);
      }
      await restoredChat.locator('[data-mochi-options-button]').click();
      await restoredChat.locator('[data-mochi-memory][aria-pressed="true"]').click();
      await restoredChat.locator('[data-mochi-confirm-clear]').click();
      await page.waitForFunction(()=>document.querySelector('[data-mochi-memory]').getAttribute('aria-pressed')==='false');
      if (lang==='en') {
        // The authenticated PHP suite exercises issuing this proposal. Keep the
        // browser handoff independent of the shared minute cap after earlier flows.
        await page.route('**/api/mochi/chat',route=>{
          assert.equal(route.request().postDataJSON().message,'Buat surat baru untuk Software Engineer di Contoh Systems.');
          const navigation={section:'letter',href:'/cover-letters?new=1'};
          return route.fulfill({json:{
            success:true,kind:'proposal',mood:'bright',reply:'The application details are ready for review.',navigation,
            proposal:{section:'letter',documentId:0,mode:'newLetter',url:navigation.href,
              expiresAt:Math.floor(Date.now()/1000)+900,fields:{company:'Contoh Systems',role:'Software Engineer'},
              evidence:{company:'Contoh Systems',role:'Software Engineer'}},
          }});
        },{times:1});
        await say(restoredChat,'Buat surat baru untuk Software Engineer di Contoh Systems.');
        await page.waitForURL(url=>url.pathname==='/cover-letters'&&url.searchParams.get('new')==='1');
        await page.waitForFunction(()=>window.ReGenMochiLetter?.context()?.id===0);
        const draft=restoredChat.locator('.mochi-proposal').filter({hasText:'Contoh Systems'});
        await draft.getByRole('button',{name:'Use in this draft'}).click();
        assert.equal(await page.locator('#letter-company').inputValue(),'Contoh Systems');
        assert.equal(await page.locator('#letter-role').inputValue(),'Software Engineer');
        assert.equal(await page.locator('#letter-body').inputValue(),'');
        assert.equal(await page.evaluate(()=>window.ReGenMochiLetter.context().id),0);
      }
      await page.goto(base+'/privacy?lang='+lang);
      await page.locator('#ai').getByText(lang==='en'?'Recent chat stays in the browser tab':'Sembang terkini kekal dalam tab pelayar',{exact:false}).waitFor();
      for (const width of widths) {
        await page.setViewportSize({width,height:844});
        await noOverflow(page,'Privacy notice '+lang+' '+width);
      }
      assert.deepEqual(errors,[]);
      await context.close();
      console.log(`Mochi agent and K-Progress browser checks passed at ${widths.join(', ')} px (${lang}/${theme}).`);
    }
  } finally {
    await browser.close();
  }
})().catch(error => {console.error(error);process.exitCode=1;});
