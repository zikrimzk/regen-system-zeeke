const {spawn} = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const [upstream, output, resumeId] = process.argv.slice(2);
const base=upstream;
if (new URL(base).hostname !== '127.0.0.1') throw new Error('Use a synthetic loopback fixture.');
const qaWork = process.env.REGEN_QA_WORK || require('node:os').tmpdir();
const profile = fs.mkdtempSync(path.join(qaWork, 'chrome-phase02n-'));
fs.mkdirSync(output, {recursive:true});
const report = path.join(output, 'browser-results.txt');
fs.writeFileSync(report,'');
const log = (...items) => fs.appendFileSync(report, items.join(' ') + '\n');

const chrome = spawn(process.env.KERJAYAKU_CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe', [
  '--headless=new', '--disable-gpu', '--disable-background-networking', '--disable-component-update',
  '--disable-default-apps', '--disable-extensions', '--disable-sync', '--no-first-run',
  '--remote-debugging-port=0', '--remote-debugging-address=127.0.0.1', '--user-data-dir='+profile, 'about:blank',
], {windowsHide:true,stdio:'ignore'});
const sleep = ms => new Promise(resolve=>setTimeout(resolve,ms));
let assertionCount = 0, commandId = 0;
const requests = new Map(), errors = [], failed = [];
const apiTraffic = new Map();
let traceReady;
let socket;
function assert(pass, explanation) {if(!pass) throw new Error(explanation); assertionCount++;}
function send(method,params={},timeoutMs=method==='Page.navigate'?25000:10000) {
  const id=++commandId;
  return new Promise((resolve,reject)=>{
  const timeout=setTimeout(()=>{requests.delete(id);reject(new Error('Chrome timed out: '+method))},timeoutMs);
    requests.set(id,{resolve,reject,timeout});
    socket.send(JSON.stringify({id,method,params}));
  });
}
async function evaluate(expression, timeoutMs) {
  const result = await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true},timeoutMs);
  if(result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description || result.exceptionDetails.text);
  return result.result.value;
}
async function wait(expression, description=expression, retries=360) {
  for(let i=0;i<retries;i++) {
    try { if(await evaluate(expression)) return; } catch {}
  await sleep(100);
  }
  throw new Error('Waiting for '+description);
}
async function size(width,height=900) {
  await send('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:width<600});
  await send('Emulation.setTouchEmulationEnabled',{enabled:width<600});
}
async function page(route,ready='document.readyState==="complete"') {
  lastRoute=route;
  log('Testing',route);
  const navigation = await send('Page.navigate',{url:base+route});
  if (navigation.errorText) { await sleep(400); await send('Page.navigate',{url:base+route}); }
  await wait('document.readyState !== "loading" && location.origin==='+JSON.stringify(base)+' && (' + ready + ')',route+' ready');
}
async function save(name, {format = 'png', clip} = {}) {
  await evaluate("document.fonts.ready.then(()=>true)");
  const shot = await send('Page.captureScreenshot', {format, ...(clip ? {clip} : {})});
  fs.writeFileSync(path.join(output, name + '.' + format), Buffer.from(shot.data,'base64'));
}
async function click(selector) {
  await wait('Boolean(document.querySelector('+JSON.stringify(selector)+')?.getClientRects().length)',selector);
  await evaluate('document.querySelector('+JSON.stringify(selector)+').click()');
}
async function submit(selector, emailId, pwId, email, password) {
  await evaluate('(()=>{document.getElementById('+JSON.stringify(emailId)+').value='+JSON.stringify(email)
    +';document.getElementById('+JSON.stringify(pwId)+').value='+JSON.stringify(password)
    +';document.querySelector('+JSON.stringify(selector)+').requestSubmit(); return true})()');
}
async function noOverflow(label) {
  const values=await evaluate('({viewport:document.documentElement.clientWidth,scroll:document.documentElement.scrollWidth,body:document.body.scrollWidth, offenders:[...document.body.querySelectorAll("*")].filter(e=>e.getBoundingClientRect().right>document.documentElement.clientWidth+1).slice(0,8).map(e=>e.tagName+"."+e.getAttribute("class"))})');
  assert(values.viewport + 1 >= Math.max(values.scroll,values.body),label+' overflows '+JSON.stringify(values));
}
async function neutralField(selector) {
  assert(await evaluate(`(()=>{
    const field=document.querySelector(${JSON.stringify(selector)}),style=getComputedStyle(field);
    const channels=style.backgroundColor.match(/[0-9]+/g)?.slice(0,3).map(Number);
    return channels?.length===3 && Math.max(...channels)-Math.min(...channels)<=1
      && parseFloat(style.fontSize)>=16 && style.borderTopLeftRadius===style.getPropertyValue("--radius-control").trim();
  })()`), 'Neutral, readable field: '+selector);
}
async function sidebarSelection(href) {
  assert(await evaluate(`(()=>{
    const rail=document.querySelector(".workspace-sidebar");
    const selected=rail.querySelector('a[aria-current="page"],a[data-current="true"]');
    const row=getComputedStyle(selected);
    return selected.getAttribute("href")===${JSON.stringify(href)} && row.boxShadow==="none"
      && row.backgroundColor!=="rgba(0, 0, 0, 0)"
      && row.color===getComputedStyle(document.body).color;
  })()`), 'The desktop sidebar marks '+href+' with a full-row fill and readable label');
}
async function auditShell(label) {
  const result = await evaluate(`(() => {
    const header = document.querySelector('.auth-header,.workspace-header,.workbench-header');
    if (!header) return {fail: 'missing header'};
    const windowColor = getComputedStyle(header).backgroundColor;
    const body = getComputedStyle(document.body);
    const sample = document.createElement('span');
    sample.style.backgroundColor = body.getPropertyValue('--ui-chrome-solid');
    document.body.append(sample);
    const expected = getComputedStyle(sample).backgroundColor;
    sample.remove();
    const visibleRails = [...document.querySelectorAll('.workspace-sidebar,.letter-layout > .letter-sidebar,#stepper-wrap')]
      .filter(rail => rail.getBoundingClientRect().width > 0);
    for (const surface of [header, ...visibleRails]) {
      const style = getComputedStyle(surface);
      if (style.backgroundColor !== expected || style.backgroundImage !== 'none' || style.backdropFilter !== 'none') {
        return {fail: 'inconsistent material', element: surface.className || surface.id, color: style.backgroundColor,
          expected, image:style.backgroundImage, filter:style.backdropFilter};
      }
    }
    const rail = visibleRails.find(element => element.matches('.workspace-sidebar'));
    if (rail && Math.abs(rail.getBoundingClientRect().right - header.getBoundingClientRect().left) > 1) {
      return {fail: 'gap at the sidebar and header join'};
    }
    const luminance = color => color.match(/[0-9.]+/g).slice(0,3).map(Number).map(value => value/255)
      .map(value => value <= .04045 ? value/12.92 : ((value + .055)/1.055)**2.4)
      .reduce((sum,value,index) => sum + value*[.2126,.7152,.0722][index],0);
    const contrast = (a,b) => (Math.max(a,b) + .05) / (Math.min(a,b) + .05);
    if (contrast(luminance(body.color), luminance(windowColor)) < 4.5) return {fail: 'header text contrast'};
    const recovery = document.querySelector('.auth-recovery-page .auth-verification-links a');
    if (recovery && !recovery.hidden && (recovery.offsetHeight < 44 ||
      contrast(luminance(getComputedStyle(recovery).color),luminance(getComputedStyle(recovery.closest('.auth-card')).backgroundColor)) < 4.5)) {
      return {fail: 'account recovery link contrast or touch size'};
    }
    for (const row of rail?.querySelectorAll('section a') || []) {
      const style = getComputedStyle(row);
      const active = row.matches('[aria-current="page"],[data-current="true"]');
      const background = luminance(active ? style.backgroundColor : windowColor);
      if (contrast(luminance(style.color),background) < 4.5) return {fail: 'sidebar label contrast', href: row.pathname};
      const icon = row.querySelector('.ui-icon');
      if (icon && contrast(luminance(getComputedStyle(icon).color),background) < 3) return {fail: 'sidebar icon contrast', href: row.pathname};
    }
    return {color: windowColor};
  })()`);
  assert(!result.fail, label+' '+JSON.stringify(result));
}

const visibleToolbarControls = `(()=>{
  const toolbar=[...document.querySelectorAll('.workspace-toolbar,.workbench-tools')].find(group=>group.offsetHeight);
  if (!toolbar) return [];
  const frame=toolbar.getBoundingClientRect();
  const radius=parseFloat(getComputedStyle(toolbar).borderTopLeftRadius);
  return [...toolbar.querySelectorAll('button,a')].filter(button=>
    !button.closest('.account-menu-panel') && button.getClientRects().length
  ).map(button=>{
    const box=button.getBoundingClientRect();
    const inset=box.top-frame.top;
    return {x:box.left+box.width/2,y:box.top+box.height/2,disabled:button.matches(':disabled,[aria-disabled=true]'),
      fits:box.width>=44 && box.height>=44 && inset===4 && frame.bottom-box.bottom===inset
        && parseFloat(getComputedStyle(button).borderTopLeftRadius)===radius-inset,
      start:box.left-frame.left===inset,end:frame.right-box.right===inset};
  });
})()`;

function toolbarContourFits(controls) {
  return controls.every(control=>control.fits) && controls[0].start && controls.at(-1).end;
}

async function auditToolbarHover(name,theme,width) {
  const controls = await evaluate(visibleToolbarControls);
  assert(controls.length && toolbarContourFits(controls),name+' controls follow the desktop toolbar rim in '+theme+' mode');
  for (const [index,control] of controls.entries()) {
    if (control.disabled) continue;
    await send('Input.dispatchMouseEvent',{type:'mouseMoved',x:control.x,y:control.y});
    assert(await evaluate(`(()=>{
      const hovered=document.elementFromPoint(${control.x},${control.y})?.closest('button,a');
      return hovered?.matches(':hover') && getComputedStyle(hovered).backgroundColor!=='rgba(0, 0, 0, 0)';
    })()`),name+' hover highlights control '+index+' in '+theme+' mode');
    if (index===0 || index===controls.length-1) await save(`${name}-hover-${theme}-${width}-${index===0?'first':'last'}`);
  }
  if (controls.at(-1).disabled) await save(`${name}-disabled-${theme}-${width}-last`);
}

async function auditViewport(name, theme) {
  await wait(`document.readyState === 'complete' &&
    [...document.styleSheets].some(sheet => sheet.href?.includes('/css/candidate-ui.css'))`,name+' styles loaded');
  assert(await evaluate('document.documentElement.dataset.theme === '+t(theme)), name+' uses '+theme+' appearance');
  for (const width of [360,390,768,1024,1440]) {
    await size(width);
    await noOverflow(name+' '+theme+' '+width);
    await auditShell(name+' '+theme+' '+width);
    if (width>=1024) {
      const controls=await evaluate(visibleToolbarControls);
      if (controls.length) assert(toolbarContourFits(controls),name+' '+theme+' '+width+' toolbar controls align with the rim');
    }
    if (width === 390 || width === 1440) await save('ui-'+name+'-'+theme+'-'+width);
  }
}

const appearance = (theme, reducedTransparency = false) => send('Emulation.setEmulatedMedia', {features:[
  {name:'prefers-color-scheme',value:theme}, {name:'prefers-reduced-motion',value:'reduce'},
  {name:'prefers-reduced-transparency',value:reducedTransparency?'reduce':'no-preference'},
]});
let lastRoute='';

const t = s => JSON.stringify(s);
async function enter(route, user) {
  await send('Network.clearBrowserCookies');
  await page(route, 'document.readyState==="complete" && !!document.querySelector("#login-form") && !!window.ReGenText');
  const other = user === 'other';
  await submit('#login-form','email','password',other?'other@qa.regen.local':'amina@qa.regen.local',other?'Qa-Other-567890':'New-Password-567890');
  await wait('location.pathname==="/dashboard" && document.querySelector("#resume-home")?.getAttribute("aria-busy")==="false"');
}
async function setField(selector, value) {
  await wait('Boolean(document.querySelector('+t(selector)+'))');
  await evaluate('(()=>{const field=document.querySelector('+t(selector)+');field.value='+t(value)+';field.dispatchEvent(new Event("input",{bubbles:true}));field.dispatchEvent(new Event("change",{bubbles:true}));return true;})()');
}
async function perform() {
  const portFile=path.join(profile,'DevToolsActivePort');
  for(let i=0;i<180&&!fs.existsSync(portFile);i++) await sleep(100);
  const port=fs.readFileSync(portFile,'utf8').split(/\r?\n/)[0];
  log('Server preflight', (await fetch(base+'/api/health')).status, 'Phase 02N');
  const targets=await fetch('http://127.0.0.1:'+port+'/json/list').then(r=>r.json());
  socket=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);
  await new Promise((resolve,reject)=>{socket.addEventListener('open',resolve,{once:true});socket.addEventListener('error',reject,{once:true});});
  socket.addEventListener('message',event=>{
  const msg=JSON.parse(event.data);
    if(msg.id && requests.has(msg.id)) {
      const pending=requests.get(msg.id);requests.delete(msg.id);clearTimeout(pending.timeout);
      if(msg.error) pending.reject(new Error(msg.error.message));else pending.resolve(msg.result);
    }
    if(msg.method==='Page.javascriptDialogOpening') { log('Browser dialog',msg.params.type); void send('Page.handleJavaScriptDialog',{accept:msg.params.type==='beforeunload'}); }
    if(msg.method==='Tracing.tracingComplete') traceReady?.(msg.params.stream);
    if(msg.method==='Runtime.exceptionThrown') errors.push(lastRoute+': '+(msg.params.exceptionDetails.exception?.description||msg.params.exceptionDetails.text));
    if(msg.method==='Runtime.consoleAPICalled' && msg.params.type==='error') errors.push(lastRoute+': '+msg.params.args.map(a=>a.description||a.value).join(' '));
    if(msg.method==='Network.responseReceived' && msg.params.response.status>=400) failed.push(lastRoute+': '+msg.params.response.status+' '+msg.params.response.url.replace(base,''));
    if(msg.method==='Network.requestWillBeSent' && msg.params.request.url.startsWith(base+'/api/')) {
      const request=msg.params.request;
      const kind=request.method+' '+new URL(request.url).pathname;
      apiTraffic.set(kind,(apiTraffic.get(kind)||0)+1);
    }
  });
  for(const name of ['Page','Runtime','Network']) await send(name+'.enable');
  await send('Network.setBlockedURLs',{urls:['https://*','wss://*']});
  await send('Page.addScriptToEvaluateOnNewDocument',{source:
    'window.regenVitals={lcp:0,cls:0};try{new PerformanceObserver(list=>{regenVitals.lcp=list.getEntries().at(-1)?.startTime||0}).observe({type:"largest-contentful-paint",buffered:true});new PerformanceObserver(list=>{for(const e of list.getEntries())if(!e.hadRecentInput)regenVitals.cls+=e.value}).observe({type:"layout-shift",buffered:true})}catch{}'});
  await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'light'},{name:'prefers-reduced-motion',value:'reduce'}]});

  if (process.env.KERJAYAKU_KPROGRESS_QA === '1') {
    await require('./check-kprogress.cjs')({assert,appearance,click,enter,evaluate,noOverflow,page,resumeId,save,send,size,wait});
    log('K-Progress and PDF assertions',assertionCount,'Page script errors',JSON.stringify(errors),'HTTP responses >=400',JSON.stringify(failed));
    assert(errors.length===0,'No browser script errors');
    return;
  }

  if (process.env.KERJAYAKU_WORKSPACE_FIXES_QA === '1') {
    await require('./check-workspace-fixes.cjs')({assert,appearance,base,click,enter,evaluate,noOverflow,page,resumeId,save,send,setField,size,wait});
    log('Workspace update browser assertions',assertionCount,'Page script errors',JSON.stringify(errors),'HTTP responses >=400',JSON.stringify(failed));
    assert(errors.length===0,'No browser script errors');
    return;
  }

  for (const [theme, locale] of [['dark','ms'],['light','en']]) {
    await appearance(theme);
    for (const [name, ready] of [
      ['login','!!document.querySelector("#login-form")'],
      ['register','!!document.querySelector("#register-form")'],
      ['verify-email','!!document.querySelector("#verification-title")'],
      ['reset-password','!!document.querySelector("#reset-password-form:not([hidden])")'],
    ]) {
      const fragment = name === 'reset-password' ? '#token='+ 'a'.repeat(43) : '';
      await page('/'+name+'?lang='+locale+fragment,ready+' && document.documentElement.lang==='+t(locale));
      await auditViewport(name,theme);
    }
  }
  await click('.auth-header [data-language-switch]');
  await wait('document.documentElement.lang==="ms" && !location.hash && !!document.querySelector("#reset-password-form:not([hidden])")');
  await neutralField('#new-password');
  assert(await evaluate('document.querySelector("#new-password").validity.valueMissing && document.querySelector("#new-password").minLength===10'),
    'Password recovery keeps the token across a language change and uses labeled required fields');
  await page('/reset-password?lang=ms','document.querySelector("#service-feedback")?.textContent.includes("tidak sah")');
  assert(await evaluate('document.querySelector("#reset-password-form").hidden && !!document.querySelector("main a[href=\'/login\']")'), 'An invalid reset link displays localized recovery instructions and a way back to sign-in');
  await size(390,844); await save('ui-reset-invalid-mobile');

  for (const screen of ['login','register']) {
    await page('/'+screen+'?lang=en','!!document.querySelector("#'+screen+'-form")');
    for (const width of [320,360,390,768,1024,1440,1920]) {await size(width);await noOverflow(screen+' '+width);}
    await size(1440,900);await save(screen+'-desktop');
    await size(390,844);await save(screen+'-mobile');
    await neutralField('.auth-input');
    assert(await evaluate('document.querySelector(".auth-input").offsetHeight>=44 && !document.activeElement.matches(".auth-input")'), 'Auth opens with readable, touch-sized fields and deliberate focus');
  }
  await size(390,844); await enter('/login?lang=en','candidate');
  assert(await evaluate('document.title === "K-Progress | Kerjayaku." && !!document.querySelector("#overview-next-action a")'), 'K-Progress has a localized browser title and a real next action');
  await wait('document.querySelector("#overview-greeting")?.textContent==="Hi, Amina"');
  const checkLetterCount = async () => {
    assert(await evaluate(`(()=>{
      const count=document.querySelector('.progress-letters-header strong');
      return count?.textContent==='0' && count.getBoundingClientRect().width>0 && Boolean(document.querySelector('.workspace-token-balance'));
    })()`), 'K-Progress shows the owned letter count and the toolbar has the Coin balance');
  };
  for (const width of [320,390,768,1440]) { await size(width,844);await checkLetterCount(); }
  assert(await evaluate(`(()=>{
    const toolbar=document.querySelector('.workspace-toolbar');
    const bell=toolbar.querySelector('.workspace-notification-bell');
    return !!toolbar.getAttribute('aria-label') && !!toolbar.previousElementSibling.matches('.workspace-token-balance')
      && getComputedStyle(toolbar,'::before').backdropFilter!=='none' && getComputedStyle(bell,'::after').content==='none';
  })()`), 'The desktop glass toolbar groups the commands with a single unread badge and the Coin balance beside it');
  const mascotFits = `(()=>{
    const viewport=visualViewport, left=viewport.offsetLeft, top=viewport.offsetTop;
    return [...document.querySelectorAll('[data-mochi-float] :is([data-mochi-pet],.mochi-float-chat)')].every(element=>{
      const rect=element.getBoundingClientRect();
      return rect.width>0 && rect.left>=left && rect.top>=top
        && rect.right<=left+viewport.width && rect.bottom<=top+viewport.height;
    });
  })()`;
  await appearance('dark');
  await wait('document.documentElement.dataset.theme==="dark" && document.querySelector(".workspace-notification-count:not([hidden])") && !document.querySelector("[data-mochi-float]").hidden');
  await save('toolbar-dark-desktop');
  for (const [theme,width] of [['dark',1440],['light',1024]]) {
    await size(width,844);
    await appearance(theme);
    await wait(`document.documentElement.dataset.theme===${t(theme)}`);
    await auditToolbarHover('workspace',theme,width);
  }
  await size(1440,844);
  await appearance('dark');
  await click('.workspace-header .account-menu-toggle');
  await wait('!document.querySelector(".account-menu-panel").classList.contains("hidden")');
  await save('toolbar-account-glass-dark');
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
  await wait('document.querySelector(".account-menu-panel").classList.contains("hidden")');
  const desktopMochi = await evaluate(`(()=>{
    const pet=document.querySelector('[data-mochi-float] [data-mochi-pet]');
    const rect=pet.getBoundingClientRect(), x=rect.left+rect.width/2, y=rect.top+rect.height/2;
    return {x,y,hit:pet.contains(document.elementFromPoint(x,y)),right:document.documentElement.clientWidth-2};
  })()`);
  assert(desktopMochi.hit,'The desktop mascot can receive a mouse press');
  const {x,y,right}=desktopMochi;
  await send('Input.dispatchMouseEvent',{type:'mouseMoved',x,y});
  await send('Input.dispatchMouseEvent',{type:'mousePressed',x,y,button:'left',buttons:1,clickCount:1});
  await send('Input.dispatchMouseEvent',{type:'mouseMoved',x:x+100,y:y-60,buttons:1});
  await wait('document.querySelector(".mochi-float.mochi-positioned")','The first desktop drag movement');
  await send('Input.dispatchMouseEvent',{type:'mouseMoved',x:right,y:2,buttons:1});
  await send('Input.dispatchMouseEvent',{type:'mouseReleased',x:right,y:2,button:'left',buttons:0,clickCount:1});
  await wait('document.querySelector(".mochi-float.mochi-positioned") && '+mascotFits,'Dragging past the desktop edge keeps both Mochi controls on screen');
  await noOverflow('Overview after dragging Mochi to the edge');
  await evaluate('window.scrollTo({top:document.documentElement.scrollHeight,behavior:"instant"})');
  await noOverflow('Overview after scrolling with Mochi repositioned');
  await evaluate('window.scrollTo({top:0,behavior:"instant"})');
  await size(390,844);
  await wait(mascotFits,'A desktop drag position stays visible after switching to phone width');
  await evaluate('document.querySelector("[data-mochi-pet]").focus({preventScroll:true})');
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
  await wait('!document.querySelector(".mochi-float.mochi-positioned")');
  await appearance('light');
  assert(await evaluate('document.querySelector(".mobile-product-nav a[aria-current=page] .ui-icon-filled") && !document.querySelector(".mobile-product-nav a:not([aria-current]) .ui-icon-filled")'), 'The active tab uses a filled symbol and other tabs use outlines');
  assert(await evaluate(`(()=>{
    const greeting=document.querySelector("#overview-greeting"), next=document.querySelector("#overview-next-action");
    return getComputedStyle(greeting).textAlign==="start" && next.getBoundingClientRect().top-greeting.getBoundingClientRect().bottom>=12
      && getComputedStyle(document.body).backgroundImage === "none";
  })()`), 'Mobile Overview uses a leading-aligned greeting and a calm neutral canvas');
  await wait('!document.querySelector("[data-mochi-float-stage]").hidden');
  assert(await evaluate('!!document.querySelector(".workspace-header [data-mochi-visibility] img") && document.querySelectorAll(".mochi-float-chat svg circle").length===3'), 'The header controls mascot visibility and the animated pet has a three-dot chat button');
  await click('.mochi-float-chat');
  await wait('!document.querySelector("#mochi-panel").hidden');
  await click('[data-mochi-close]');
  assert(await evaluate('document.activeElement.matches(".mochi-float-chat")'), 'Closing chat returns focus to the companion’s three-dot button');
  await evaluate('window.scrollTo(0,document.documentElement.scrollHeight)');
  await wait('!document.querySelector(".workspace-header .mochi-header-chat").hidden','header chat when the mobile dock scrolls out of view');
  await evaluate('window.scrollTo(0,0)');
  await wait('document.querySelector(".workspace-header .mochi-header-chat").hidden','Mochi chat returns to the mobile dock');
  assert(await evaluate('document.querySelector("#overview-resume-progress").max > 0'), 'Overview exposes saved section progress in its next-step card');
  await click('.overview-section-details summary');
  assert(await evaluate('document.querySelectorAll(".overview-milestones [data-state=done]").length===document.querySelector("#overview-resume-progress").value && [...document.querySelectorAll(".overview-milestones a")].every(link=>link.href.includes("section=")&&link.offsetHeight>=44)'), 'Visible section links and completion count agree');
  await click('.overview-section-details summary');
  await click('[data-mochi-visibility]');
  assert(await evaluate('document.querySelector("[data-mochi-float-stage]").hidden && !!document.querySelector("[data-mochi-open] svg")'), 'Hiding the floating companion leaves the distinct chat control available');
  const phoneNavigation = await evaluate(`(()=>{
    const nav=document.querySelector(".mobile-product-nav").getBoundingClientRect();
    const viewport=visualViewport;
    return {right:nav.right,bottom:nav.bottom,width:viewport.width,height:viewport.height,scale:viewport.scale,
      offsetLeft:viewport.offsetLeft,offsetTop:viewport.offsetTop,innerWidth,innerHeight,
      layoutWidth:document.documentElement.clientWidth,scrollWidth:document.documentElement.scrollWidth,
      offenders:[...document.body.querySelectorAll("*")].filter(el=>el.getBoundingClientRect().right>document.documentElement.clientWidth+1)
        .slice(0,12).map(el=>[el.tagName,el.id,el.getAttribute("class"),Math.round(el.getBoundingClientRect().right)])};
  })()`);
  log('Overview phone navigation bounds',JSON.stringify(phoneNavigation));
  assert(phoneNavigation.right<=phoneNavigation.width+1 && phoneNavigation.bottom<=phoneNavigation.height+1,'Mobile tab bar stays inside the visible viewport');
  await save('overview-returning-mobile');
  const navFilter = 'getComputedStyle(document.querySelector(".mobile-product-nav")).backdropFilter';
  assert(await evaluate(navFilter)!=='none','Supported mobile navigation uses a glass material');
  await send('Emulation.setEmulatedMedia',{features:[{name:'forced-colors',value:'active'},{name:'prefers-reduced-motion',value:'reduce'}]});
  await wait('matchMedia("(forced-colors: active)").matches && '+navFilter+'==="none"');
  assert(await evaluate('parseFloat(getComputedStyle(document.querySelector(".mobile-product-nav [aria-current]")).outlineWidth)>=2'), 'Forced colours use opaque navigation with a visible selected tab');
  await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'light'},{name:'prefers-reduced-motion',value:'reduce'}]});
  await save('navigation-bottom-mobile');
  await click('.mobile-product-nav [data-workspace-more]');
  await wait('document.querySelector("#workspace-more").open'); await save('navigation-more-mobile');
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
  await wait('!document.querySelector("#workspace-more").open && document.activeElement.matches("[data-workspace-more]")');
    assert(await evaluate('document.querySelector(".mobile-product-nav a[href=\'/builder\']").getClientRects().length > 0'),'Resume bottom link is visible');
  await click('.mobile-product-nav a[href="/builder"]');
  await wait('location.pathname==="/builder" && !!document.querySelector("#step-content h2")');
  assert(await evaluate('document.querySelector("[data-mochi-float-stage]").hidden && !!document.querySelector(".studio-mochi-chat svg")'), 'Mascot visibility persists across candidate routes');
  await click('[data-mochi-visibility]');
  await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'light'},{name:'prefers-reduced-motion',value:'no-preference'}]});
  await wait('!!document.querySelector("#p-fullname")');
  assert(await evaluate('!document.querySelector(".workspace-sidebar,.mobile-product-nav") && document.querySelector(".studio-exit").pathname === "/dashboard"'),'Resume Studio has independent navigation');
  await click('[data-mochi-float] [data-mochi-pet]');
  assert(await evaluate('!document.querySelector("[data-mochi-bubble]").hidden && /good example|guard the preview/.test(document.querySelector("[data-mochi-bubble-text]").textContent)'), 'The separate companion reacts with a Resume Studio message');
  assert(await evaluate('getComputedStyle(document.querySelector("[data-mochi-pet] img")).animationName !== "none"'), 'The workspace companion animates when motion is enabled');
  const petCenter = await evaluate('(()=>{const rect=document.querySelector("[data-mochi-pet]").getBoundingClientRect();return {x:rect.x+rect.width/2,y:rect.y+rect.height/2}})()');
  await send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[petCenter]});
  await send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{x:petCenter.x-90,y:petCenter.y-105}]});
  await send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});
  assert(await evaluate('document.querySelector("[data-mochi-float]").classList.contains("mochi-positioned")'), 'Touch dragging repositions the animated companion');
  assert(await evaluate('document.querySelector("[data-mochi-bubble]").hidden'), 'Dragging dismisses a tip that would cover the editor');
  await send('Emulation.setPageScaleFactor',{pageScaleFactor:2});
  await wait('visualViewport.scale===2 && '+mascotFits,'Mochi and chat remain in the visible area at 200% zoom');
  await save('mochi-visible-at-200-percent');
  await send('Emulation.setPageScaleFactor',{pageScaleFactor:1});
  await wait('visualViewport.scale===1 && '+mascotFits,'Mochi remains in view after zoom resets');
  await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'light'},{name:'prefers-reduced-motion',value:'reduce'}]});
  await save('resume-editor-mobile');
  await click('#studio-preview-mode');
  await wait('document.querySelector("#preview-pdf-pages").dataset.pageCount && document.querySelector("#preview-pdf-pages").getAttribute("aria-busy")==="false"');
  await save('resume-preview-mobile');
  await click('[data-studio-focus]');
  assert(await evaluate('!document.body.hasAttribute("data-studio-mode") && !!document.querySelector("#p-fullname").getClientRects().length'), 'Focus mode returns the phone’s inline preview to writing');
  await click('[data-studio-focus]');
  await click('#studio-sections-open'); await click('[data-editor-action="resume-layout-settings"]');
  await wait('!!document.querySelector(".appearance-inspector[open]")'); await save('resume-appearance-mobile');
  await neutralField('.appearance-inspector #document-font');
  assert(await evaluate('document.querySelector("#save-document-settings").offsetWidth===44 && document.querySelector("#save-document-settings").getAttribute("aria-label") && !document.querySelector(".settings-preview").getClientRects().length'), 'Mobile Appearance opens on the controls with a named icon-only save action');
  await click('#toggle-settings-preview');
  await wait('!!document.querySelector("#settings-pdf-pages canvas")');
  assert(await evaluate('!document.querySelector(".appearance-inspector .settings-body").getClientRects().length'), 'Mobile paper preview has its own full pane');
  await click('#toggle-settings-preview');
  await click('#close-document-settings');
  await size(1440,900);
  await wait('!!document.querySelector("#studio-pdf-pages .pdf-page canvas")');
  await click('[data-studio-focus]');
  assert(await evaluate('document.querySelector("[data-studio-focus]").getAttribute("aria-pressed")==="true" && !document.querySelector("#stepper-wrap").getClientRects().length && !document.querySelector("#studio-preview").getClientRects().length && !!document.querySelector("#p-fullname").getClientRects().length'), 'Resume Focus mode leaves the editor available and hides both panes');
  await click('[data-studio-focus]');
  await wait('!!document.querySelector("#studio-pdf-pages .pdf-page canvas")');
  await save('resume-editor-desktop'); await save('resume-live-desktop');
  await send('Tracing.start',{categories:'blink.user_timing,devtools.timeline',transferMode:'ReturnAsStream'});
  const trace=new Promise((resolve,reject)=>{
    const timer=setTimeout(()=>reject(new Error('Chrome did not finish the trace')),15000);
    traceReady=stream=>{clearTimeout(timer);resolve(stream);};
  });
  await evaluate('performance.mark("fixture-resume-before-input")');
  await evaluate('document.querySelector("#p-fullname").focus()');
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'a',code:'KeyA',modifiers:2,windowsVirtualKeyCode:65});
  const started=Date.now(); await send('Input.insertText',{text:'Phase N Fixture Name'});
  await wait('document.querySelector("#studio-pdf-pages .pdf-page .sr-only").textContent.includes("Phase N Fixture Name")');
  await evaluate('performance.mark("fixture-resume-working-paper")');
    log('CDP local resume update ms (wall clock)',Date.now()-started);
  assert(!apiTraffic.has('GET /api/pdf/'+resumeId+'/generate'),'Typing and working preview do not call export');
  await wait('document.querySelector("#save-indicator.is-saved")');
  await evaluate('performance.mark("fixture-resume-acknowledged")');
  await send('Tracing.end');
  const stream=await trace;
  const file=path.join(output,'resume-autosave.trace.json');
  fs.writeFileSync(file,'');
  let eof=false;
  while(!eof) {
    const chunk=await send('IO.read',{handle:stream});
    fs.appendFileSync(file,chunk.base64Encoded?Buffer.from(chunk.data,'base64'):chunk.data);
    eof=chunk.eof;
  }
  await send('IO.close',{handle:stream});
    assert(await evaluate('Api.getResume().then(r=>r.data.personal.fullName==="Phase N Fixture Name")'),'Resume persists the live edit');
  assert(await evaluate('document.querySelector("#studio-pdf-pages .pdf-page .sr-only")?.textContent.includes("Phase N Fixture Name")'), 'The resume canvas updates without using the preview command');
  await click('#studio-preview-refresh');
  await wait('document.querySelector("#preview-pdf-pages .sr-only")?.textContent.includes("Phase N Fixture Name")');
  await save('resume-pdf-desktop');
  await click('#close-preview-modal');
  await evaluate(`(() => {
    const request=window.fetch;
    window.fetch=async (input,options)=>{
      const response = await request(input,options);
      if (options?.method === "POST" && String(input).startsWith("/api/pdf/") && String(input).endsWith("/document")
        && JSON.parse(options.body).resumeData?.personal?.fullName === "Phase N Fixture Name") {
        await new Promise(resolve=>{window.releaseOldPreview=resolve;});
      }
      return response;
    };
    window.restorePreview=()=>{window.fetch=request;};
  })()`);
  await click('#preview-open-top');
  await wait('typeof window.releaseOldPreview==="function"');
  await setField('#p-fullname','Phase N Newer Preview');
  await sleep(2100);
  assert(await evaluate('!document.querySelector("#preview-pdf-pages .sr-only")'),'The automatic preview waits for its in-flight request');
  await evaluate('window.releaseOldPreview();window.restorePreview()');
  await wait('document.querySelector("#preview-pdf-pages .sr-only")?.textContent.includes("Phase N Newer Preview")');
  await click('#close-preview-modal');
  await setField('#p-postcode','75000');
  await setField('#p-fullname','Phase N Manual Save');
  assert(await evaluate(`(()=>{
    const button=document.querySelector(".studio-commands #studio-save");
    return !button.disabled && button.textContent.trim()==="Save" && !!button.querySelector("svg")
      && button.getBoundingClientRect().width>=44 && !button.querySelector(".tool-label");
  })()`),'Resume Studio exposes an icon-only Save command for pending edits');
  await click('#studio-save');
  await wait('document.querySelector("#save-indicator.is-saved")');
  assert(await evaluate('Api.getResume().then(r=>r.data.personal.fullName==="Phase N Manual Save") && !document.querySelector(".builder-left.is-final")'),
    'The Save command persists the edit in place');
  // A real paid export follows the save of a still-edited section.
  const walletBefore=await evaluate('Api.getFeaturePrices().then(r=>r.wallet.available)');
  await send('Browser.setDownloadBehavior',{behavior:'allow',downloadPath:profile});
  await setField('#p-fullname','Phase N Export Revision');
  await click('#studio-review');
  await wait('!!document.querySelector("#btn-download-pdf")');
  await wait('document.querySelector("#final-pdf-pages .sr-only")?.textContent.includes("Phase N Export Revision") && document.querySelector("#final-page-count").textContent');
  assert(await evaluate('document.activeElement.id==="resume-review-title" && document.querySelector(".final-screen").getBoundingClientRect().width > 1080'), 'Desktop review uses the studio width and moves focus to the review heading');
  await save('resume-review-desktop');
  await size(390,844);
  await noOverflow('Resume Review mobile');
  await wait('(()=>{const frame=document.querySelector(".final-preview-stage");const paper=frame.querySelector("canvas");return paper.getBoundingClientRect().width <= frame.clientWidth && frame.clientWidth < 390})()');
  await click('.review-paper-jump');
  assert(await evaluate('document.activeElement.id==="final-pdf-heading"'), 'Mobile review jumps to and focuses the PDF preview');
  await save('resume-review-mobile');
  await size(1440,900);
  assert(await evaluate('Api.getResume().then(r=>r.data.personal.fullName==="Phase N Export Revision")'),'Review & export saves the latest resume revision');
  await evaluate('window.exportFinished=false; window.addEventListener("regen:resume-downloaded",()=>window.exportFinished=true,{once:true})');
  await click('#btn-download-pdf');
  await wait('!!document.querySelector(".token-dialog[open] [data-spend]:not([disabled])")');
  await click('.token-dialog[open] [data-spend]');
  await wait('window.exportFinished');
  assert(await evaluate('Api.getFeaturePrices().then(r=>r.wallet.available)') === walletBefore-2,'One resume export debits two synthetic wallet tokens');
  const savedExperience = await evaluate('Api.getResume().then(r=>r.data.experience)');
  assert(await evaluate(`Api.saveSection('experience',Array.from({length:12}, (_,index)=>({
    jobTitle:'Fixture role '+index,company:'Fixture company',startDate:'2020-04',endDate:'2022-07',
    bullets:Array.from({length:5},(_,number)=>'Fixture example '+number+' documents a multi-step handover and validates its application records and outcomes.')
  }))).then(r=>r.success)`), 'A synthetic resume can populate a multi-page review');
  await page('/builder?id='+resumeId+'&review=1','Number(document.querySelector("#final-pdf-pages")?.dataset.pageCount)>=3 && !document.querySelector("#final-pdf-pages").matches("[aria-busy=true]")');
  assert(await evaluate('document.querySelector("#final-pdf-pages figure:last-child canvas").width===0'), 'Resume Review defers rasterizing a distant page');
  await evaluate('document.querySelector("#final-pdf-pages figure:last-child").scrollIntoView({block:"center"})');
  await wait('document.querySelector("#final-pdf-pages figure:last-child canvas").width>0 && document.querySelector("#final-pdf-pages figure:last-child .sr-only").textContent');
  assert(await evaluate(`Api.saveSection('experience',${JSON.stringify(savedExperience)}).then(r=>r.success)`),'The browser fixture restores its original experience data');
  await page('/builder?id='+resumeId+'&section=personal','!!document.querySelector("#p-fullname")');
  await wait('ReGenTokens.getPrice("resume_rename")?.cost===1');
  assert(await evaluate('!document.querySelector("#resume-rename .token-action-status")'),'Rename toolbar has a single pencil and no allowance badge');
  await click('#resume-rename');
  assert(await evaluate('document.querySelector(".studio-rename-allowance").textContent.includes("1 Coin")'),'Rename discloses its price inside the dialog');
  await setField('#resume-title-input','Fixture application resume');
  await click('#resume-rename-dialog button[type="submit"]');
  await click('.token-dialog[open] [data-spend]');
  await wait('document.querySelector("#studio-document-title").textContent==="Fixture application resume"');
  assert(await evaluate('Api.getResume().then(r=>r.title==="Fixture application resume")'),'Renamed title survives the round trip');
  await click('#resume-layout-settings');
  await wait('!!document.querySelector(".appearance-inspector[open] #settings-pdf-pages canvas")'); await save('resume-appearance-desktop');
  await evaluate('document.querySelector("#document-size").value="12";document.querySelector("#document-size").dispatchEvent(new Event("change",{bubbles:true}))');
  await click('#save-document-settings');
  await wait('!document.querySelector(".appearance-inspector[open]")');
  assert(await evaluate('Api.getResume().then(r=>Number(r.data.appearance.size)===12)'),'Supported typography saves through the existing resume settings endpoint');
  await click('.studio-mochi-chat'); await wait('!document.querySelector("#mochi-panel").hidden'); await save('resume-mochi-desktop');
  await click('[data-mochi-close]');
  await evaluate('document.querySelector("[data-mochi-pet]").focus()');
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'ArrowLeft',code:'ArrowLeft',windowsVirtualKeyCode:37});
  assert(await evaluate('document.querySelector("[data-mochi-float]").classList.contains("mochi-positioned")'), 'Keyboard movement repositions the workspace companion');
  await page('/cover-letters?new=1','document.querySelector("#letter-workspace")?.hidden===false');
  await setField('#letter-company','Syarikat Contoh'); await setField('#letter-role','Regional Operations and Customer Support Adviser');
  await setField('#letter-body','I coordinated a documented project using synthetic data.');
  await wait('document.querySelector("#letter-working-paper").textContent.includes("synthetic data")');
    assert(await evaluate('!new URL(location.href).searchParams.has("id")'),'New draft does not create a record during typing');
  await click('#save-letter'); await wait('!!new URL(location.href).searchParams.get("id")');
  const letterId=await evaluate('new URL(location.href).searchParams.get("id")');
  await save('letter-writing-desktop');
  const letterGeometry = `(() => {
    const viewport = document.querySelector('.letter-working-preview .studio-preview-scroll');
    const page = viewport.querySelector('.pdf-pages:not(.live-proof-staging) canvas');
    return page && [Math.round(page.getBoundingClientRect().width), viewport.scrollTop, viewport.scrollWidth - viewport.clientWidth];
  })()`;
  await evaluate('document.querySelector(".letter-working-preview .studio-preview-scroll").scrollTop=35');
  const beforeLetterRefresh = await evaluate(letterGeometry);
  await setField('#letter-body','I improved fixture reporting and handovers.');
  await wait('document.querySelector("#letter-working-paper").textContent.includes("fixture reporting")');
  assert(JSON.stringify(await evaluate(letterGeometry))===JSON.stringify(beforeLetterRefresh) && beforeLetterRefresh[2]===0, 'An edited letter retains its fitted PDF width and scroll position');
  await wait('document.querySelector("#letter-save-state").textContent === "All changes saved"');
    assert(await evaluate('Api.getCoverLetter('+letterId+').then(r=>r.data.body.includes("fixture reporting"))'),'Letter autosaves an existing record');
  await send('Network.emulateNetworkConditions',{offline:true,latency:0,downloadThroughput:-1,uploadThroughput:-1});
  await wait('!navigator.onLine');
  await setField('#letter-body','I preserved this letter while the fixture browser was offline.');
  await wait('document.querySelector("#letter-save-state").textContent.includes("Offline")');
  await wait('document.querySelector("#letter-working-paper .live-proof-status").textContent.includes("offline")');
  assert(await evaluate('document.querySelector("#letter-working-paper .sr-only").textContent.includes("fixture reporting")'),'The last rendered PDF stays visible during an offline edit');
  assert(await evaluate(`new Promise(resolve => {
    const fetchOriginal = window.fetch;
    let attempted = false;
    window.fetch = (input, options) => {
      const path = new URL(input.url || input, location.origin).pathname;
      if (path === '/api/cover-letters' || path === '/api/store/prices') attempted = true;
      return fetchOriginal(input, options);
    };
    window.dispatchEvent(new CustomEvent('regen:reconcile'));
    setTimeout(() => { window.fetch = fetchOriginal; resolve(!attempted); }, 300);
  })`), 'Cover Letter Studio skips background letter and price refreshes while offline');
  await send('Network.emulateNetworkConditions',{offline:false,latency:0,downloadThroughput:-1,uploadThroughput:-1});
  await wait('navigator.onLine && document.querySelector("#letter-save-state").textContent==="All changes saved"');
  assert(await evaluate('Api.getCoverLetter('+letterId+').then(r=>r.data.body.includes("fixture browser was offline"))'),'Letter autosave recovers after network reconnect');
  await setField('#letter-body','I improved fixture reporting and handovers.');
  await wait('document.querySelector("#letter-save-state").textContent === "All changes saved"');
  await click('#preview-letter');
  await wait('document.querySelector("#letter-pdf-pages .sr-only")?.textContent.includes("fixture reporting")');
  assert(await evaluate('(()=>{const stage=document.querySelector(".letter-preview-stage");return stage.scrollWidth===stage.clientWidth})()'), 'Desktop letter PDF fits without horizontal overflow');
  await save('letter-preview-desktop'); await click('#close-letter-preview');
  // Replace only these two replies for the UI interaction. No provider is contacted.
  await evaluate(`(() => {
    const realFetch=window.fetch;
    window.fetch=(input,options)=> {
      const path=new URL(typeof input==='string'?input:input.url,location.origin).pathname;
      const quota={remaining:10,costs:{cover_letter:1}};
      if(path==='/api/ai/status')return Promise.resolve(Response.json({success:true,enabled:true,quota}));
      if(path.endsWith('/ai-suggest')) {
        window.letterAIRequest=JSON.parse(options.body);
        return Promise.resolve(Response.json({success:true,suggestion:'I built an internal reporting process using fixture evidence.',quota}));
      }
      return realFetch(input,options);
    };
    window.dispatchEvent(new CustomEvent('regen:live-change',{detail:{topic:'ai'}}));
  })()`);
  await wait('!document.querySelector("#generate-letter").disabled');
  await size(390,844);
  await evaluate('document.querySelector(".letter-ai-tools").scrollIntoView({block:"center"})');
  await noOverflow('Enabled AI writer on mobile');
  assert(await evaluate('(()=>{const title=document.querySelector(".letter-workbench-header .studio-identity > span"),style=getComputedStyle(title);return title.offsetHeight<=Math.ceil(parseFloat(style.lineHeight))+1 && document.querySelector("#generate-letter").offsetHeight>=44})()'), 'Mobile studio title occupies one line and generation has a touch-sized control');
  await save('letter-ai-mobile');
  await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'dark'},{name:'prefers-reduced-motion',value:'reduce'}]});
  await wait('document.documentElement.dataset.theme==="dark"');
  await neutralField('#letter-body');
  await save('letter-ai-mobile-dark');
  await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'light'},{name:'prefers-reduced-motion',value:'reduce'}]});
  await size(1440,900);
  await click('#letter-draft-style label:last-child');
  await click('#generate-letter'); await wait('!document.querySelector("#letter-suggestion").hidden');
  assert(await evaluate('window.letterAIRequest.draftStyle==="concise"'),'The selected draft length reaches the suggestion endpoint');
  await evaluate('document.querySelector("#letter-suggestion").scrollIntoView({block:"center"})');
  await save('letter-ai-suggestion-desktop');
  await click('#discard-letter-suggestion');
  assert(await evaluate('document.querySelector("#letter-body").value.includes("fixture reporting")'),'Discarded suggestion preserves the body');
  await click('#generate-letter'); await wait('!document.querySelector("#letter-suggestion").hidden');
  await click('#apply-letter-suggestion');
  await click('dialog[open] [data-confirm]');
  await wait('document.querySelector("#letter-body").value.includes("internal reporting")');
  await wait('document.querySelector("#letter-save-state").textContent === "All changes saved"');
  await setField('#letter-body','I improved fixture reporting and handovers.');
  await wait('document.querySelector("#letter-save-state").textContent === "All changes saved"');
  await click('#letter-design-settings');
  await wait('!!document.querySelector(".appearance-inspector[open] #settings-pdf-pages canvas")');
  await evaluate('document.querySelector("#document-letterSignoff").value="regards";document.querySelector("#document-letterSignoff").dispatchEvent(new Event("change",{bubbles:true}))');
  await wait('document.querySelector("#settings-pdf-pages .sr-only")?.textContent.includes("Kind regards")');
  await save('letter-appearance-desktop');
  await click('#save-document-settings');
  await wait('!document.querySelector(".appearance-inspector[open]") && document.querySelector("#letter-working-paper .sr-only")?.textContent.includes("Kind regards")');
  assert(await evaluate('Api.getResume().then(r=>r.data.appearance.letterSignoff==="regards")'),'Letter settings persist and update the PDF immediately');
  await size(360,800);
  await wait('document.querySelector("#download-letter").getAttribute("aria-label")?.includes("2 Coin")');
  assert(await evaluate('!document.querySelector("#download-letter .token-action-status")'),'The phone download icon stays compact and has an accessible Coin price');
  await size(390,844); await evaluate('scrollTo(0,0)'); await save('letter-writing-mobile');
  await click('[data-studio-focus]');
  assert(await evaluate('document.querySelector("[data-studio-focus]").getAttribute("aria-pressed")==="true" && !!document.querySelector("#letter-body").getClientRects().length'), 'Letter Focus mode keeps the mobile writing surface available');
  await click('[data-studio-focus]');
  await wait('!!document.querySelector("[data-mochi-float].mochi-positioned")','companion position restored in Cover Letter Studio');
  await evaluate('document.querySelector("[data-mochi-pet]").focus()');
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
  assert(await evaluate('!document.querySelector("[data-mochi-float]").classList.contains("mochi-positioned")'), 'Escape returns the companion to its default position');
  assert(await evaluate('!document.querySelector(".workspace-sidebar,.mobile-product-nav") && !document.querySelector("#letter-library-dialog").open'),'Letter workspace opens with a focused mobile editor');
  assert(await evaluate('[...document.querySelectorAll("#letter-form [name]")].at(-1).id==="letter-body" && document.querySelector(".letter-body-field").contains(document.querySelector("#generate-letter"))'),'Letter body is the last input and contains the AI draft control');
  await click('#letter-library-toggle');
  await wait('document.querySelector("#letter-library-dialog").open && !!document.querySelector("#letter-list [data-id]")');
  assert(await evaluate('document.querySelector("#letter-search-field").hidden'),'Saved-letter search is collapsed by default');
  await click('#letter-search-toggle');
  await neutralField('#letter-search');
  await save('letter-search-mobile');
  await setField('#letter-search','no matching draft');
  assert(await evaluate('!document.querySelector("#letter-list [data-id]")'),'Search filters saved letters');
  await click('#letter-search-toggle');
  await click('#letter-full-titles');
  assert(await evaluate('document.querySelector("#letter-full-titles").getAttribute("aria-pressed")==="true" && getComputedStyle(document.querySelector("#letter-list strong")).whiteSpace==="normal"'), 'Long saved-letter titles can be expanded');
  assert(await evaluate('getComputedStyle(document.querySelector("#letter-list .letter-list-meta")).display==="flex" && !!document.querySelector("#letter-list time").dateTime'), 'Saved letters display separately spaced company and date metadata');
  await save('saved-letters-mobile');
  await click('[data-close-library]');
  await click('.studio-mochi-chat');
  await wait('!document.querySelector("#mochi-panel").hidden');
  await setField('#mochi-message','What can I do on this page?');
  await evaluate('document.querySelector("[data-mochi-compose]").requestSubmit()');
  await wait('document.querySelector("#mochi-panel").textContent.includes("AI draft action beside it")');
  await click('[data-mochi-close]');
  await click('#preview-letter'); await wait('!!document.querySelector("#letter-pdf-pages .sr-only")?.textContent');
  assert(await evaluate('(()=>{const stage=document.querySelector(".letter-preview-stage");return stage.scrollWidth===stage.clientWidth})()'), 'Mobile letter PDF fits without horizontal overflow');
  await click('#letter-zoom-in');
  await wait('(()=>{const stage=document.querySelector(".letter-preview-stage");return stage.scrollWidth>stage.clientWidth})()');
  await click('#letter-zoom-fit');
  await wait('(()=>{const stage=document.querySelector(".letter-preview-stage");return stage.scrollWidth===stage.clientWidth})()');
  await size(1024,900);
  await noOverflow('Cover letter dialog at 1024px');
  await size(390,844);
  await save('letter-preview-mobile'); await click('#close-letter-preview');
  await click('#letter-proof-toggle');
  await wait('document.body.classList.contains("letter-proof-mode")');
  await wait('document.querySelector("#letter-working-paper .sr-only")?.textContent.includes("fixture reporting")');
  assert(await evaluate('!!document.querySelector("#letter-working-paper canvas")'),'Mobile working mode displays the actual PDF');
  for (const width of [360,390,768,1024]) {
    await size(width,844);
    await wait('Math.abs(document.querySelector("#letter-working-preview").getBoundingClientRect().width - innerWidth)<20');
    await noOverflow('Cover Letter Studio reading at '+width+'px');
  }
  await size(390,844);
  await click('#letter-writing-mode');
  await wait('!document.body.classList.contains("letter-proof-mode")');
  await evaluate('document.querySelector("#letter-body").focus()');
  await wait('document.activeElement.id==="letter-body"');
  await send('Emulation.setDeviceMetricsOverride',{width:390,height:520,deviceScaleFactor:1,mobile:true});
  await wait('document.body.dataset.keyboardOpen==="true"');
  assert(await evaluate('getComputedStyle(document.querySelector(".workbench-header")).display==="none"'),'The editor toolbar leaves room for the software keyboard');
  await evaluate('document.activeElement.blur()');
  await size(390,844);
  const letterBalance=await evaluate('Api.getFeaturePrices().then(r=>r.wallet.available)');
  await setField('#letter-body','I confirmed that the latest cover letter draft exports.');
  await click('#download-letter');
  await wait('!!document.querySelector(".token-dialog[open] [data-spend]:not([disabled])")');
  await click('.token-dialog[open] [data-spend]');
  await wait('!document.querySelector("#download-letter").disabled');
  assert(await evaluate('Api.getFeaturePrices().then(r=>r.wallet.available)')===letterBalance-2,'A cover letter export debits one two-token use');
  assert(await evaluate('Api.getCoverLetter('+letterId+').then(r=>r.data.body.includes("latest cover letter"))'),'Cover letter PDF export saves the latest draft first');
  await setField('#letter-body','I improved fixture reporting and handovers.');
  await wait('document.querySelector("#letter-save-state").textContent === "All changes saved"');
  for (const width of [320,360,390,430,768,1024,1440,1920]) {
      await size(width); await noOverflow('Letter '+width);
    }
  for (const [name,route,ready] of [['overview','/dashboard','document.querySelector("#resume-home")?.getAttribute("aria-busy")==="false"'],['resume','/builder?id='+resumeId,'!!document.querySelector("#p-fullname")']]) {
      await page(route,ready);
      for (const width of [320,360,390,430,768,1024,1440,1920]) { await size(width); await noOverflow(name+' '+width); }
    }
  await size(1440,900);
  await page('/dashboard','document.querySelector("#resume-home")?.getAttribute("aria-busy")==="false"');
  await sidebarSelection('/dashboard');
  await save('overview-returning-desktop'); await save('navigation-expanded-desktop');
  await wait('document.querySelector("#account-menu-toggle")?.dataset.accountBound==="true"');
  await evaluate('document.querySelector("#account-menu-toggle").focus()');
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'ArrowDown'});
  await send('Input.dispatchKeyEvent',{type:'keyUp',key:'ArrowDown'});
  assert(await evaluate('document.activeElement.matches("#account-menu-panel a[href=\'/profile\']")'), 'Opening the account menu with an arrow key focuses its first item');
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'End'});
  await send('Input.dispatchKeyEvent',{type:'keyUp',key:'End'});
  assert(await evaluate('document.activeElement.id==="account-menu-logout"'), 'End moves to the last account command');
  await save('account-menu-desktop');
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape'});
  await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Escape'});
  assert(await evaluate('document.activeElement.id==="account-menu-toggle" && document.activeElement.getAttribute("aria-expanded")==="false"'), 'Escape closes the account menu and restores focus');
  await evaluate('document.activeElement.blur()');
  assert(await evaluate('document.querySelector(".progress-resume h2").textContent && document.querySelector(".progress-review h2").textContent'), 'K-Progress places the saved resume and review suggestions together');
  const announcement = await send('Page.addScriptToEvaluateOnNewDocument',{source:`{
    const real=window.fetch.bind(window), item={id:91,title:'Career workshop',body:'Bring a draft resume.',color:'blue',rewardEnabled:false};
    const reward={id:92,title:'First application week',body:'Claim bonus Coin to prepare for your next application.',color:'amber',rewardEnabled:true,active:true,rewardAmount:5,claimsReceived:0,claimsRemaining:1,canClaim:true};
    let dismissed=false;
    window.fetch=(input,options)=>{
      const pathname=new URL(input?.url||input,location.href).pathname;
      if(pathname==='/api/campaigns')return Promise.resolve(Response.json({success:true,items:dismissed?[reward]:[item,reward]}));
      if(pathname==='/api/campaigns/91')return Promise.resolve(Response.json({success:true,campaign:item}));
      if(pathname==='/api/campaigns/92/claim'){
        Object.assign(reward,{claimsReceived:1,claimsRemaining:0,canClaim:false});
        return Promise.resolve(Response.json({success:true,rewardGranted:5,bonus:{balance:5},campaign:reward}));
      }
      if(pathname==='/api/campaigns/91/dismiss'){dismissed=true;return Promise.resolve(Response.json({success:true}));}
      return real(input,options);
    };
  }`});
  await page('/dashboard','document.querySelector(".campaign-banner")?.dataset.campaignId==="91" && document.querySelector("#resume-home")?.getAttribute("aria-busy")==="false"');
  await send('Page.removeScriptToEvaluateOnNewDocument',{identifier:announcement.identifier});
  assert(await evaluate('document.querySelector(".campaign-kicker").textContent==="From Kerjayaku"'), 'Campaign banner uses the Kerjayaku name');
  const plainAnnouncement='[data-campaign-id="91"]';
  const rewardAnnouncement='[data-campaign-id="92"]';
  assert(await evaluate(`document.querySelector(".campaign-feed").nextElementSibling.matches("#progress-refresh-status")
    && document.querySelector(${t(plainAnnouncement)}).matches(".campaign-neutral")
    && document.querySelector(${t(rewardAnnouncement)}).matches(".campaign-neutral")
    && !document.querySelector(${t(plainAnnouncement+' [data-campaign-claim]')})
    && !!document.querySelector(${t(rewardAnnouncement+' [data-campaign-claim]')})`), 'Campaigns share a fixed design and only claimable rewards offer a claim button');
  await save('overview-campaign-desktop');
  for (const width of [320,390,768]) { await size(width,844);await noOverflow('Campaigns '+width); }
  await size(390,844);
  await evaluate('document.querySelector(".campaign-feed").scrollIntoView({block:"center"})');
  await save('overview-campaign-mobile');
  await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'dark'},{name:'prefers-reduced-motion',value:'reduce'}]});
  await wait('document.documentElement.dataset.theme==="dark"');
  await save('overview-campaign-dark');
  await click('[data-campaign-details]');
  await wait('document.querySelector(".campaign-dialog[open] .campaign-kicker")?.textContent==="Kerjayaku announcement"');
  assert(await evaluate('document.querySelector("#campaign-dialog-title").textContent==="Career workshop"'), 'The campaign dialog retains the announcement and has a visible accessible title');
  await click('.campaign-dialog .campaign-dismiss');
  await click(rewardAnnouncement+' [data-campaign-claim]');
  await wait(`document.querySelector(${t(rewardAnnouncement+' .campaign-state')})?.textContent.includes("Reward received")`);
  await click(plainAnnouncement+' .campaign-dismiss');
  await wait(`!document.querySelector(${t(plainAnnouncement)})`);
  await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'light'},{name:'prefers-reduced-motion',value:'reduce'}]});
  await page('/mochi','document.querySelector("[data-mochi-den]")?.hidden===false');
  for(const width of [320,360,390,430,768,1024,1440,1920]) {await size(width);await noOverflow('Mochi room '+width);}
  await size(844,390);await noOverflow('Mochi room in phone landscape');
  await size(1440,900);
  await sidebarSelection('/mochi');
  assert(await evaluate(`(()=>{
    const stage=document.querySelector(".mochi-den-stage").getBoundingClientRect();
    const controls=document.querySelector(".mochi-room-toolbar").getBoundingClientRect();
    const names=[...document.querySelectorAll(".mochi-room-icon")].every(button=>button.getAttribute("aria-label") && button.offsetWidth>=44);
    return stage.right<controls.left && Math.abs(stage.top-controls.top)<1 && names;
  })()`), 'Mochi room has equal desktop alignment and labeled, touch-sized controls');
  await save('mochi-room-desktop');
  await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'dark'},{name:'prefers-reduced-motion',value:'reduce'}]});
  await wait('document.documentElement.dataset.theme==="dark"');
  assert(await evaluate(`(()=>{
    const style=getComputedStyle(document.querySelector("[data-mochi-den-chat]"));
    const luminance=color=>color.match(/[0-9]+/g).slice(0,3).map(Number).map(value=>value/255)
      .map(value=>value<=.04045?value/12.92:((value+.055)/1.055)**2.4)
      .reduce((sum,value,index)=>sum+value*[.2126,.7152,.0722][index],0);
    const light=luminance(style.color), dark=luminance(style.backgroundColor);
    return (light+.05)/(dark+.05)>=4.5;
  })()`), 'Mochi chat button text maintains at least 4.5:1 contrast in dark mode');
  await save('mochi-room-desktop-dark');
  await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'light'},{name:'prefers-reduced-motion',value:'reduce'}]});
  await wait('document.documentElement.dataset.theme==="light"');
  await size(390,844);await save('mochi-room-mobile');
  const roomLine = await evaluate('document.querySelector("[data-mochi-den-line]").textContent');
  await click('[data-mochi-play-activity]');
  await wait('document.querySelector("[data-mochi-den-line]").textContent!=='+t(roomLine));
  await click('[data-mochi-room-support]');
  const askMochi = async message => {
    await setField('[data-mochi-compose] [name="message"]',message);
    await evaluate('document.querySelector("[data-mochi-compose]").requestSubmit()');
  };
  await askMochi('Asal x boleh download resume?');
  await wait('document.querySelector("#mochi-panel .mochi-ticket-action")?.href.includes("topic=resume") && document.querySelector("#mochi-panel").textContent.includes("check makluman akses")');
  await askMochi('Dah cuba, masih sama');
  await wait('document.querySelector("#mochi-panel").textContent.includes("Bagitahu butang")');
  await click('#mochi-panel a[href*="topic=resume"]');
  await wait('document.querySelector("#support-create [name=category]")?.value==="resume"');
  await neutralField('#support-create [name=subject]');
  await neutralField('#support-create [name=category]');
  await neutralField('#support-create [name=body]');
  assert(await evaluate('document.querySelector("#support-create [name=body]").value===""'), 'Malay PDF troubleshooting opens the appropriate blank support request');
  await save('support-mobile');
  for (const width of [320,360,768,1024,1440,1920]) {await size(width);await noOverflow('Support '+width);}
  await size(1440,900);await save('support-desktop');
  await sidebarSelection('/support');
  await size(1440,900);
  await page('/dashboard','document.querySelector("#resume-home")?.getAttribute("aria-busy")==="false"');
  await page('/resumes?lang=en','location.pathname==="/dashboard" && !!document.querySelector("#open-resume-preview")');
  assert(await evaluate('!!document.querySelector("#download-resume") && !document.querySelector("#workspace-sidebar-nav a[href=\'/resumes\']")'), 'Overview contains preview and download without a duplicate resume page');
  await click('#open-resume-preview');
  await wait('!!document.querySelector("#dashboard-pdf-pages canvas")');
  await click('#dashboard-preview-close');
  assert(await evaluate('!!document.querySelector("#overview-resume-progress") && document.querySelector(".progress-letters-header strong").textContent==="1" && document.querySelectorAll(".overview-recent-item").length===1'), 'K-Progress shows the resume, owned letter count and latest letter');
  assert(await evaluate('document.querySelectorAll(".overview-board time[datetime]").length===2 && getComputedStyle(document.querySelector("#open-resume-preview")).fontFamily===getComputedStyle(document.body).fontFamily'), 'K-Progress uses saved timestamps and shared interface typography');
  assert(await evaluate('!performance.getEntriesByType("resource").some(entry=>/\\/(fonts\\/Inter-.*\\.woff2|js\\/preview-protection\\.js)$/.test(new URL(entry.name).pathname))'), 'Overview loads no interface font or unused preview script');
  assert(await evaluate('performance.getEntriesByType("resource").some(entry=>entry.name.endsWith("/api/dashboard?view=overview")) && !performance.getEntriesByType("resource").some(entry=>entry.name.endsWith("/api/cover-letters"))'), 'Overview loads recent letters without requesting the full library');
  await page('/store','!!document.querySelector(".token-wallet") && !!document.querySelector("[data-view-package]")');
  await wait('!document.querySelector("[data-mochi-float-stage]").hidden');
  assert(await evaluate(`(() => {
    const mascot = document.querySelector('[data-mochi-float] [data-mochi-pet]');
    const bounds = mascot.getBoundingClientRect();
    const sidebar = document.querySelector('.workspace-sidebar').getBoundingClientRect();
    return bounds.right <= sidebar.right && mascot.contains(document.elementFromPoint(bounds.x + bounds.width / 2, bounds.y + bounds.height / 2));
  })()`), 'The desktop companion is visible and interactive inside the sidebar');
  assert(await evaluate('!!document.querySelector(".store-current-offer a[href^=\\\"#package-offer-\\\"]") && document.querySelector(".token-wallet h2").textContent==="Coin balance"'),'Store highlights a published discount and shows the Coin wallet');
  await click('.store-wallet-breakdown summary');
  assert(await evaluate('document.querySelector(".store-wallet-breakdown").open'),'Wallet breakdown can be expanded');
  await click('.store-benefits-more summary');
  assert(await evaluate('!!document.querySelector(".store-benefits-more[open] .token-package-benefits")'), 'K-Store expands the remaining listed package benefits');
  await click('.store-wallet-breakdown summary');
  for (const width of [360,390,768,1024,1440]) { await size(width); await noOverflow('K-Store '+width); }
  await save('k-store-desktop');
  await size(360,780); await save('k-store-mobile');
  await click('.mochi-float-chat');
  await wait('!document.querySelector("#mochi-panel").hidden');
  await setField('#mochi-message','Where is payment history?');
  await evaluate('document.querySelector("[data-mochi-compose]").requestSubmit()');
  await wait('!!document.querySelector("#mochi-panel a[href=\'/store/payments\']")');
  await click('[data-mochi-close]');
  await click('[data-view-package]');
  await wait('!!document.querySelector(".k-checkout[open] .token-package-price")');
  assert(await evaluate('document.querySelector(".k-checkout").textContent.includes("Review your order") && !document.querySelector(".k-checkout").textContent.includes("HitPay")'), 'Order review shows price and provider-neutral checkout copy');
  await save('k-store-checkout-mobile');
  await click('.k-checkout .token-close');
  const checkoutFixture = await send('Page.addScriptToEvaluateOnNewDocument',{source:`
    document.addEventListener('DOMContentLoaded', () => {
      const getStore = Api.getTokenStore;
      Api.getTokenStore = async (...args) => ({...await getStore(...args), checkoutAvailable: true});
      Api.startCheckout = input => {
        window.fixtureCheckout = input;
        return Promise.resolve({success: false, status: 503});
      };
    }, {once: true});
  `});
  await page('/store?checkoutFixture=1','location.search.includes("checkoutFixture") && !!document.querySelector("[data-view-package]")');
  await send('Page.removeScriptToEvaluateOnNewDocument',{identifier:checkoutFixture.identifier});
  await click('[data-view-package]');
  await wait('!!document.querySelector(".k-checkout [data-start-checkout]")');
  assert(await evaluate('document.querySelector(".k-checkout [data-start-checkout]").textContent === "Continue to payment"'), 'Enabled checkout has professional, provider-neutral copy');
  await click('.k-checkout [data-start-checkout]');
  await wait('window.fixtureCheckout && !document.querySelector(".k-checkout [data-start-checkout]").disabled');
  assert(await evaluate('Number.isInteger(fixtureCheckout.amountMinor) && fixtureCheckout.packageId > 0 && !!fixtureCheckout.requestKey'), 'Checkout submits the displayed package and price and recovers from a failed request');
  await click('.k-checkout .token-close');
  await page('/token-activity','location.pathname==="/store/activity" && !!document.querySelector(".token-wallet")');
  await noOverflow('Coin activity 360');
  await size(1440,900);await sidebarSelection('/store');await noOverflow('Coin activity desktop');await save('coin-activity-desktop');
  await page('/payments','location.pathname==="/store/payments" && !document.querySelector("#payment-history-view").hidden && document.querySelector("#payment-history").childElementCount > 0');
  await sidebarSelection('/store');await noOverflow('Payment history desktop');await save('payment-history-desktop');
  await size(360,780);
  await noOverflow('Payment history 360');
  await page('/notifications','!!document.querySelector("#clear-all-notifications:not([disabled])")');
  assert(await evaluate('!document.querySelector(".service-live-state")'), 'Notification inbox omits the live delivery indicator');
  for (const width of [320,390,768,1024,1440,1920]) {await size(width);await noOverflow('Inbox '+width);}
  await size(1440,900);await save('notifications-desktop');
  await noOverflow('Notifications 360');
  await click('#clear-all-notifications');
  await click('.workspace-confirm-dialog [data-cancel]');
  await wait('!document.querySelector(".workspace-confirm-dialog") && !document.querySelector("#clear-all-notifications").disabled');
  assert(await evaluate('!!document.querySelector(".service-notification")'),'Cancel keeps inbox items');
  await click('#clear-all-notifications');
  await click('.workspace-confirm-dialog [data-confirm]');
  await wait('!!document.querySelector(".service-empty") && document.querySelector("#clear-all-notifications").disabled');
  assert(await evaluate('document.querySelector("#service-feedback").textContent==="All notifications cleared."'),'Confirmed clear shows the empty inbox and disables the action');
  await page('/settings?lang=en','location.pathname==="/profile" && !!document.querySelector(".account-summary-card")');
  for (const width of [320,360,768,1024,1440,1920]) {await size(width);await noOverflow('Profile '+width);}
  await size(1440,900);await save('profile-desktop');
  await sidebarSelection('/profile');
  await size(390,844);await save('profile-mobile');
  await size(1440,900);
  await page('/dashboard','document.querySelector("#resume-home")?.getAttribute("aria-busy")==="false"');

  log('Overview paint readings', JSON.stringify(await evaluate('({vitals:regenVitals,nodes:document.getElementsByTagName("*").length})')));
  await click('[data-workspace-collapse]'); await wait('document.documentElement.hasAttribute("data-sidebar-compact")');
  await save('navigation-collapsed-desktop');
  await page('/dashboard','document.querySelector("#resume-home")?.getAttribute("aria-busy")==="false"');
    assert(await evaluate('document.documentElement.hasAttribute("data-sidebar-compact")'),'Sidebar choice survives refresh');
  await click('[data-workspace-collapse]');
  await size(844,390);
  await page('/dashboard?lang=ms','document.querySelector("#resume-home")?.getAttribute("aria-busy")==="false" && document.documentElement.lang==="ms"');
  await noOverflow('Overview Malay landscape');
  await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'dark'},{name:'prefers-reduced-motion',value:'reduce'}]});
  await size(390,844);
  await page('/builder?id='+resumeId+'&section=skills&lang=ms','document.documentElement.lang==="ms" && !!document.querySelector("#step-content h2") && document.querySelector("#stepper-track [aria-current=step]")?.dataset.idx==="6"');
  await noOverflow('Resume deep-link Malay dark');
  await save('resume-mobile-malay-dark');
  await page('/cover-letters?id='+letterId+'&lang=ms','document.documentElement.lang==="ms" && !!document.querySelector("#letter-body").value');
  await noOverflow('Cover Letter Studio Malay dark');
  await save('letter-mobile-malay-dark');
  await size(1440,900);
  const intercept=await send('Page.addScriptToEvaluateOnNewDocument',{source:`{
    const request=window.fetch;
    window.fixtureFailDashboard=true;
    window.fetch=(input,options)=>input==='/api/dashboard?view=overview' && window.fixtureFailDashboard
      ? Promise.resolve(Response.json({success:false,message:'Fixture unavailable'},{status:503}))
      : request(input,options);
  }`});
  await page('/dashboard','!!document.querySelector("#retry-load")');
  await send('Page.removeScriptToEvaluateOnNewDocument',{identifier:intercept.identifier});
  assert(await evaluate('document.querySelector("#resume-home").textContent.includes("Cuba lagi")'),'Overview shows the real failure state instead of a false empty state');
  await evaluate('window.fixtureFailDashboard=false');
  await click('#retry-load');
  await wait('!!document.querySelector("#resume-home .progress-letters")');
  const aiFixture = await send('Page.addScriptToEvaluateOnNewDocument',{source:`{
    const fetchOriginal=window.fetch.bind(window);
    window.fetch=async (...args)=>{
      const response=await fetchOriginal(...args);
      if(new URL(args[0]?.url||args[0],location.href).pathname!=='/api/ai/status'||!response.ok)return response;
      const status=await response.json();return Response.json({...status,enabled:true});
    };
  }`});
  await page('/builder.html?id='+resumeId+'&section=summary','location.pathname==="/builder" && !!document.querySelector("#step-content h2")');
  await send('Page.removeScriptToEvaluateOnNewDocument',{identifier:aiFixture.identifier});
  await wait('document.querySelector("[data-ai-section=summary] .assist-open:enabled") && document.querySelector(".ai-token-badge")?.textContent.includes("Coin")');
  await size(390,844);
  await evaluate('document.querySelector(".ai-desk-actions").scrollIntoView({block:"center"})');
  await noOverflow('Resume AI desk on a phone'); await save('resume-ai-mobile');
  await click('.assist-open');
  await wait('!!document.querySelector(".assist-dialog[open]")');
  await click('.assist-dialog[open] .assist-close');
  assert(await evaluate('document.activeElement.matches(".assist-open")'), 'Draft command opens the guided writer and regains focus on close');
  await size(1440,900); await save('resume-ai-desktop');
  const resumeSections=['personal','summary','education','experience','projects','extracurricular','skills','achievements','certifications','additional','references'];
  for (const [index,section] of resumeSections.entries()) {
    await click('#stepper-track [data-idx="'+index+'"]');
    await wait('new URL(location.href).searchParams.get("section")==='+JSON.stringify(section));
  }
  assert(await evaluate('document.querySelector("#stepper-track [aria-current=step]").dataset.idx==="10"'),'All eleven supported sections are reachable');

  const candidateScreens = [
    ['overview','/dashboard','#overview-next-action a'],
    ['resume','/builder?id='+resumeId,'#p-fullname'],
    ['resume-review','/builder?id='+resumeId+'&review=1','#resume-review-title'],
    ['letters','/cover-letters?id='+letterId,'#letter-workspace:not([hidden])'],
    ['mochi','/mochi','[data-mochi-den]:not([hidden])'],
    ['profile','/profile','.account-summary-card'],
    ['support','/support','#new-support-ticket'],
    ['notifications','/notifications','.service-empty'],
    ['feedback','/feedback','#open-feedback:not(:disabled)'],
    ['store','/store','[data-view-package]'],
    ['coin-activity','/store/activity','.token-wallet'],
    ['payments','/store/payments','#payment-history > *'],
    ['payment-result','/payments/result','#payment-return:not([hidden]) h1'],
    ['tailor','/tailor','.upcoming-state'],
    ['jobs','/jobs/saved','.upcoming-state'],
    ['applications','/applications','.upcoming-state'],
    ['interview','/interview','.upcoming-state'],
  ];
  for (const [theme, locale] of [['light','en'],['dark','ms']]) {
    await appearance(theme);
    for (const [name, route, selector] of candidateScreens) {
      const separator = route.includes('?') ? '&' : '?';
      const pathname = route.split('?')[0];
      await page(route+separator+'lang='+locale,`location.pathname === ${t(pathname)} && !!document.querySelector(${t(selector)}) && document.documentElement.lang === ${t(locale)}`);
      await auditViewport(name,theme);
      if (name === 'resume' || name === 'letters') await auditToolbarHover(name,theme,1440);
      if (name === 'feedback' && theme === 'dark') {
        await size(390,844);
        await click('#open-feedback');
        await wait('!!document.querySelector(".feedback-dialog[open]")');
        await noOverflow('Feedback dialog on mobile');
        await save('ui-feedback-dialog-dark-390');
        await click('.feedback-dialog [data-later]');
        await wait('!document.querySelector(".feedback-dialog") && document.activeElement.id==="open-feedback"');
        await size(1440,900);
      }
    }
  }
  const orderReference = 'RG-'+'1'.repeat(32);
  const paymentFixture = await send('Page.addScriptToEvaluateOnNewDocument',{source:`{
    const request = window.fetch;
    const payment = {reference:${t(orderReference)}, package:'Fixture package', amountMinor:1900, currency:'MYR',
      paidAt:'2026-11-27T01:00:00Z', refundedMinor:0, status:'paid', delivered:true};
    window.fetch = (input, options) => {
      const url = new URL(input?.url || input, location.origin);
      if (url.pathname !== '/api/store/payments') return request(input, options);
      return Promise.resolve(Response.json({success:true,items:[payment],selected:url.searchParams.has('order')?payment:null,
        page:1, pageSize:10, total:1}));
    };
  }`});
  await page('/store/payments?lang=ms','!!document.querySelector(".payment-list")');
  await send('Page.removeScriptToEvaluateOnNewDocument',{identifier:paymentFixture.identifier});
  assert(await evaluate('document.querySelector(".payment-badge").textContent === "Dibayar" && document.querySelector(".payment-pagination").textContent.includes("Halaman 1 daripada 1")'),
    'A populated payment history uses Malay status and pagination labels');
  await click('[data-payment-order]');
  await wait('document.querySelector(".payment-result h2")?.textContent==="Pembayaran berjaya"');
  await size(390,844);
  await noOverflow('Paid receipt on a phone');
  assert(await evaluate('document.querySelector(".payment-receipt").textContent.includes("Rujukan pesanan")'), 'Paid receipt shows its reference with a localized label');
  await save('ui-paid-receipt-dark-390');
  await page('/dashboard?lang=ms','document.querySelector("#resume-home")?.getAttribute("aria-busy")==="false"');
  await size(1440,900);
  await click('[data-workspace-collapse]');
  await wait('document.documentElement.hasAttribute("data-sidebar-compact")');
  await auditShell('Collapsed dark desktop sidebar');
  await save('ui-overview-dark-collapsed');
  await click('[data-workspace-collapse]');
  await appearance('dark',true);
  await click('.workspace-header .appearance-toggle');
  assert(await evaluate(`matchMedia('(prefers-reduced-transparency: reduce)').matches &&
    getComputedStyle(document.querySelector('.appearance-panel')).backdropFilter === 'none' &&
    getComputedStyle(document.body).getPropertyValue('--duration-quick').trim() === '0ms'`),
    'Appearance menu honors reduced transparency and shared motion tokens honor reduced motion');
  await save('ui-appearance-reduced-transparency');
  await click('.workspace-header .appearance-toggle');
  await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'dark'},{name:'prefers-reduced-motion',value:'no-preference'}]});
  await click('.workspace-header .appearance-toggle');
  assert(await evaluate('getComputedStyle(document.querySelector(".appearance-panel")).backdropFilter!=="none" && getComputedStyle(document.querySelector(".appearance-panel")).animationName==="candidate-menu-in"'), 'Appearance shows a layered material and short entrance when device settings allow them');
  await click('[data-appearance-effects]');
  assert(await evaluate('document.querySelector("[data-appearance-effects]").getAttribute("aria-checked")==="true" && getComputedStyle(document.querySelector(".appearance-panel")).backdropFilter==="none" && getComputedStyle(document.querySelector(".appearance-panel")).animationDuration==="0s"'), 'Reduce effects immediately removes translucency and motion');
  assert(await evaluate('localStorage.getItem("regen:reduce-effects")===null'), 'Effects choice stays in memory until preference storage is allowed');
  await click('.workspace-header .appearance-toggle');
  await evaluate('ReGenPrivacy.open()');
  await click('.privacy-dialog [name=preferences]');
  await click('.privacy-dialog [data-save-privacy]');
  await page('/dashboard?lang=ms','document.querySelector("#resume-home")?.getAttribute("aria-busy")==="false"');
  assert(await evaluate('document.documentElement.hasAttribute("data-reduce-effects") && localStorage.getItem("regen:reduce-effects")==="1"'), 'Reduce effects follows the browser preference choice across pages');
  await click('.workspace-header .appearance-toggle');
  await click('[data-appearance-effects]');
  await click('.workspace-header .appearance-toggle');
  await evaluate('ReGenPrivacy.open()');
  await click('.privacy-dialog [data-reject-privacy]');
  await appearance('dark');
  await send('Emulation.setDeviceMetricsOverride',{width:720,height:450,deviceScaleFactor:2,mobile:false});
  await noOverflow('Overview at 200% reflow equivalent');
  await auditShell('Overview at 200% reflow equivalent');
  await save('ui-overview-200-percent-reflow');
  await size(1440,900);
  await page('/cover-letters?id='+letterId,'!document.querySelector("#letter-workspace").hidden && !!document.querySelector("#letter-body").value');
  await send('Network.clearBrowserCookies');
  await evaluate('Api.getMe().then(r=>r.status)');
  await wait('!!document.querySelector("#session-recovery[open]")');
  assert(await evaluate('document.querySelector("#letter-body").value.includes("fixture reporting")'),'Expired session retains the open letter in memory');
  await enter('/login?lang=en','other'); await save('overview-new-desktop');
  assert(await evaluate('Api.getOverview().then(result => result.latestLetter === null && result.coverLetterCount === 0)'), 'Overview excludes another candidate’s letters');
  await size(390,844); await save('overview-new-mobile'); await size(1440,900);
  await click('#workspace-sidebar-nav a[href="/builder"]');
  await wait('document.querySelector("#studio-start")?.hidden===false');
    assert(await evaluate('!new URL(location.href).searchParams.has("id")'),'Empty Studio does not create a resume');
  await page('/builder?id='+resumeId,'document.querySelector("#studio-start")?.hidden===false');
    assert(await evaluate('!document.querySelector("#p-fullname")'),'Another user cannot open the owner’s resume');
  await page('/builder','document.querySelector("#studio-start")?.hidden===false');
  await click('#studio-start a[href="/templates"]');
  await wait('!!document.querySelector("#template-picker [data-design=classic]")');
  for (const width of [360,768,1024,1440]) { await size(width);await noOverflow('Templates '+width); }
  await click('.workspace-header .appearance-toggle');
  await click('[data-appearance-choice="light"]');
  await wait(`document.documentElement.dataset.theme === 'light' &&
    document.querySelector('#template-picker [data-design=classic] img')?.naturalWidth > 0 &&
    document.querySelector('#template-picker .design-detail-preview img')?.naturalWidth > 0`,
    'light template gallery and loaded sample images');
  await sidebarSelection('/builder');
  await save('templates-desktop');
  await auditViewport('templates','light');
  await click('.workspace-header .appearance-toggle');
  await click('[data-appearance-choice="dark"]');
  await auditViewport('templates','dark');
  await click('#template-picker [data-design=classic] .design-card-choice');
  await click('#template-picker [data-design-action] [data-apply-design]');
  await wait('location.pathname==="/builder" && !!document.querySelector("#p-fullname")');
  assert(await evaluate('Api.getResume().then(r=>r.success && r.data.templateId==="classic")'),'Explicit template selection creates the new candidate’s resume');
  await page('/dashboard?lang=ms','document.querySelector("#account-menu-toggle")?.dataset.accountBound==="true"');
  await click('#account-menu-toggle');
  await click('#account-menu-logout');
  await wait('!!document.querySelector(".workspace-signout-dialog[open]")');
  assert(await evaluate('document.querySelector("#workspace-signout-title").textContent==="Log keluar?" && document.activeElement.matches(".workspace-signout-dialog button[type=button]")'), 'Sign-out is localized and starts on the cancel action');
  await save('ui-signout-desktop');
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
  await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
  await wait('!document.querySelector(".workspace-signout-dialog") && document.activeElement.id==="account-menu-toggle"');
  assert(await evaluate('location.pathname==="/dashboard"'),'Cancel returns focus and preserves the signed-in workspace');
  await size(390,844);
  await click('#account-menu-toggle');
  await click('#account-menu-logout');
  await noOverflow('Sign-out on mobile');
  await save('ui-signout-mobile');
  await click('.workspace-signout-dialog button[type="submit"]');
  await wait('location.pathname==="/login" && !!document.querySelector("#login-form")');
  await save('ui-signed-out');
  await page('/dashboard','location.pathname==="/login" && !!document.querySelector("#login-form")');
  assert(await evaluate('fetch("/api/auth/me").then(response=>response.status===401)'),'Signing out ends the session and guards the candidate route');
  await size(1440,900);
  await send('Network.clearBrowserCookies');
  await page('/admin/login','!!document.querySelector("#admin-login-form")');
  await submit('#admin-login-form','admin-email','admin-password','jamie@qa.regen.local','Qa-Admin-567891');
  await wait('!!document.querySelector(".admin-workspace-controls [data-open-view=mochi]")');
  await click('.admin-topbar .appearance-toggle');
  await click('[data-appearance-choice="light"]');
  await save('admin-overview-light');
  await click('#admin-nav [data-view="ai"]');
  await wait('!!document.querySelector("#ai-policy-preview")');
  const originalLimit = await evaluate('document.querySelector("#ai-limit").value');
  await setField('#ai-limit', originalLimit === '63' ? '64' : '63');
  assert(await evaluate('!document.querySelector("#ai-revert").hidden'), 'Admin can discard an unsaved allowance change');
  await click('#ai-revert');
  await wait('document.querySelector("#ai-limit").value===' + JSON.stringify(originalLimit));
  await save('admin-ai-policy');
  await click('#admin-nav [data-view="mochi"]');
  await wait('!!document.querySelector("#mochi-settings-form")');
  assert(await evaluate('document.documentElement.dataset.theme==="light" && getComputedStyle(document.querySelector(".admin-sidebar .product-wordmark")).color==="rgb(255, 248, 243)" && getComputedStyle(document.querySelector(".admin-brand-compact")).display==="none"'), 'The full admin wordmark is readable against the dark rail in light mode');
  await save('admin-mochi-desktop');
  await click('#admin-nav-collapse');
  await wait('document.body.classList.contains("admin-nav-collapsed") && !!document.querySelector(".admin-brand-compact").getClientRects().length');
  await click('#admin-nav-collapse');
  await click('.admin-topbar .appearance-toggle');
  await click('[data-appearance-choice="dark"]');
  assert(await evaluate('document.documentElement.dataset.theme==="dark" && !!document.querySelector("#mochi-settings-form")'), 'Admin dark theme keeps the active module and navigation');
  await save('admin-mochi-dark');
  await click('.admin-topbar .appearance-toggle');
  await click('[data-appearance-choice="light"]');
  await size(390,844);
  await noOverflow('Mochi admin mobile');
  await click('#admin-menu-toggle');
  await wait('document.querySelector("#admin-sidebar").classList.contains("is-open")');
  await save('admin-sidebar-mobile');
  await click('#admin-mobile-close');
  await save('admin-mochi-mobile');
  log('API request counts',JSON.stringify(Object.fromEntries(apiTraffic)));
  log('Browser assertions',assertionCount,'Page script errors',JSON.stringify(errors),'HTTP responses >=400',JSON.stringify(failed));
  assert(errors.length===0,'No browser script errors');
}
perform().catch(async error=>{
  log('FAILED',error.message,'route',lastRoute,'assertions',assertionCount);
  log('Page script errors',JSON.stringify(errors),'HTTP responses >=400',JSON.stringify(failed));
  try{await save('qa-debug')}catch{}
  process.exitCode=1;
}).finally(()=>{socket?.close();chrome.kill();});
