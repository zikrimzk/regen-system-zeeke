const assert = require('node:assert/strict');
const {mkdirSync} = require('node:fs');
const {join} = require('node:path');
const {chromium} = require(process.env.REGEN_NODE_MODULES ? join(process.env.REGEN_NODE_MODULES,'playwright') : 'playwright');
const [base,resume] = process.argv.slice(2);
const evidence = join('tmp','mochi-intake-evidence');
const work = 'aku pernah kerja dekat cedar coffee batu berendam as part time barista, kerja aku dekat sana layan customer, buat air based on menu and client need, pastu handle the branch chores, aku kerja dari 09/2026–10/2026';
const skills = 'aku ade html, css, visual basic 6, and vscode skiils,';
mkdirSync(evidence,{recursive:true});

async function chatWithMochi(page) {
  const response = await page.request.get(base+'/api/mochi/status',{timeout:15000});
  assert.equal(response.status(),200,'The browser session can read Mochi status.');
  const status = await response.json();
  assert.equal(status.access,true,'The fixture candidate has Mochi access.');
  assert.equal(status.chatAllowed,true,'The fixture candidate can chat with Mochi.');
  await page.locator('.mochi-header-chat:visible, .mochi-float-chat:visible').first().click();
  const chat = page.locator('#mochi-panel');
  try {
    await chat.locator('#mochi-message').waitFor();
  } catch (error) {
    throw new Error('Mochi chat did not open. Visible panel text: '+(await chat.innerText()).slice(0,400),{cause:error});
  }
  return chat;
}

async function say(chat, words) {
  const input = chat.locator('#mochi-message');
  await input.fill(words);
  await input.press('Enter');
}

(async () => {
  const browser = await chromium.launch({channel:'chrome',headless:true,args:['--disable-background-networking']});
  try {
    const context = await browser.newContext({viewport:{width:390,height:844},hasTouch:true,reducedMotion:'reduce',serviceWorkers:'block'});
    const login = await context.request.post(base+'/api/auth/login',{
      data:{email:'amina@qa.regen.local',password:'New-Password-567890'},headers:{origin:base},
    });
    assert.equal(login.status(),200);
    const page = await context.newPage();
    page.setDefaultTimeout(16000);
    const errors = [];
    page.on('pageerror',error=>errors.push(error.message));
    await page.goto(base+'/builder?id='+resume+'&section=experience&lang=en');
    await page.locator('.exp-company').first().waitFor();
    const chat = await chatWithMochi(page);
    await page.route('**/api/mochi/chat',route=>route.fulfill({json:{success:true,reason:'unavailable'}}),{times:1});
    await say(chat,work);
    await chat.getByText('Your message is still here.',{exact:false}).waitFor();
    assert.equal(await chat.getByText('Fill in the facts you can verify.',{exact:false}).count(),0);
    const [request] = await Promise.all([
      page.waitForRequest(request=>request.url()===base+'/api/mochi/chat'),
      say(chat,'help me with expereince entry'),
    ]);
    assert(request.postDataJSON().history.some(turn=>turn.role==='user' && turn.text===work),'Keep the original rejected message for the follow-up.');
    const proposal = chat.locator('.mochi-proposal');
    await proposal.getByText('Cedar Coffee',{exact:true}).waitFor();
    assert.equal(await chat.getByText(/in the future|masih akan datang|2025/).count(),0);
    const draft = await proposal.locator('dd').allTextContents();
    for (const value of ['Barista','Batu Berendam','Part-time','2026-09','2026-10']) assert(draft.includes(value),value);
    assert(draft.some(value=>value.includes('adjusted orders to customer requests')));
    const before = await page.evaluate(async()=> (await Api.getResume()).data.experience.length);
    await proposal.getByRole('button',{name:'Apply and save'}).click();
    assert.equal(await page.evaluate(async()=> (await Api.getResume()).data.experience.length),before);

    for (const width of [360,390,768,1024,1440]) {
      await page.setViewportSize({width,height:844});
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=document.documentElement.clientWidth+1),true,'No horizontal scroll at '+width);
      assert.equal(await proposal.evaluate(card=>card.scrollWidth<=card.clientWidth+1),true,'Proposal fits at '+width);
      if (width===390) await page.screenshot({path:join(evidence,'experience-mobile.png')});
    }
    await proposal.getByRole('checkbox',{name:/I checked this employer name/}).check();
    await proposal.getByRole('button',{name:'Apply and save'}).click();
    await proposal.getByRole('link',{name:'Open document'}).waitFor();
    await page.keyboard.press('Escape');
    const savedEntry = page.locator('.entry-card').filter({has:page.locator('.exp-company[value="Cedar Coffee"]')});
    await savedEntry.waitFor();
    assert.equal(await savedEntry.locator('.exp-loc').inputValue(),'Batu Berendam');
    assert.equal(await savedEntry.locator('.exp-end').inputValue(),'2026-10');

    await page.setViewportSize({width:390,height:844});
    await page.goto(base+'/profile?lang=en');
    const skillChat = await chatWithMochi(page);
    await say(skillChat,skills);
    const skillProposal = skillChat.locator('.mochi-proposal');
    await skillProposal.getByText('VS Code',{exact:true}).waitFor();
    assert.deepEqual(await skillProposal.locator('dd').allTextContents(),['HTML\nCSS\nVisual Basic 6','VS Code']);
    await page.screenshot({path:join(evidence,'skills-mobile.png')});
    await skillProposal.getByRole('button',{name:'Apply and save'}).click();
    await skillProposal.getByRole('link',{name:'Open document'}).click();
    await page.locator('#sk-tech').waitFor({state:'attached'});
    const technical = (await page.locator('#sk-tech').inputValue()).split(',').map(value=>value.trim());
    for (const value of ['HTML','CSS','Visual Basic 6']) assert(technical.includes(value),value);
    assert((await page.locator('#sk-soft').inputValue()).split(',').map(value=>value.trim()).includes('VS Code'));

    await page.goto(base+'/profile?lang=ms');
    const employerChat = await chatWithMochi(page);
    const tiWork = 'aku pernah kerja dekat texas instrument as web developer intern, bina stock dashboard untuk warehouse dari Mac 2026 sampai August 2026';
    await page.route('**/api/mochi/chat', async route => {
      await employerChat.locator('.mochi-thinking').waitFor();
      assert.equal(await employerChat.locator('.mochi-thinking-dots span').first().evaluate(dot=>getComputedStyle(dot).animationName),'none');
      await route.continue();
    },{times:1});
    await say(employerChat,tiWork);
    await employerChat.getByText(/di Batu Berendam, Melaka atau Kuala Lumpur\?/).waitFor();
    assert.equal(await employerChat.locator('.mochi-thinking').count(),0);
    assert.equal(await employerChat.locator('.mochi-proposal').count(),0);
    await page.emulateMedia({reducedMotion:'no-preference'});
    const log = employerChat.locator('[data-mochi-history]');
    for (let count=0;count<6;count++) await say(employerChat,'hi');
    await log.evaluate(element=>element.scrollTo({top:0,behavior:'instant'}));
    await page.route('**/api/mochi/chat', async route => {
      const dot = employerChat.locator('.mochi-thinking-dots span').first();
      await dot.waitFor();
      assert.equal(await dot.evaluate(element=>getComputedStyle(element).animationName),'mochi-thinking-dot');
      await page.waitForFunction(()=>{
        const element = document.querySelector('[data-mochi-history]');
        return element.scrollTop>0 && element.scrollHeight-element.clientHeight-element.scrollTop<12;
      });
      await route.continue();
    },{times:1});
    await say(employerChat,'texas batu berendam');
    const employerProposal = employerChat.locator('.mochi-proposal');
    await employerProposal.getByRole('link',{name:'Maklumat lokasi Texas Instruments'}).waitFor();
    const employerFields = await employerProposal.locator('dd').allTextContents();
    for (const value of ['Texas Instruments','Batu Berendam, Melaka','2026-03','2026-08','Built a stock dashboard for the warehouse.']) {
      assert(employerFields.includes(value),value);
    }
    await employerChat.evaluate(panel=>panel.querySelector('.mochi-history').scrollTo(0,0));
    await employerProposal.getByRole('checkbox').check();
    await employerProposal.locator('button[type=submit]').click();
    const documentLink = employerProposal.getByRole('link',{name:'Buka dokumen'});
    await documentLink.waitFor();
    await page.screenshot({path:join(evidence,'verified-employer-mobile.png')});
    await documentLink.click();
    const employerEntry = page.locator('.entry-card').filter({has:page.locator('.exp-company[value="Texas Instruments"]')});
    await employerEntry.waitFor();
    assert.equal(await employerEntry.locator('.exp-loc').inputValue(),'Batu Berendam, Melaka');
    assert.deepEqual(errors,[]);
    await context.close();
    console.log('Experience, skills and employer follow-up passed in Chrome with proposal review, persistence and reduced motion.');
  } finally {
    await browser.close();
  }
})().catch(error=>{console.error(error);process.exitCode=1;});
