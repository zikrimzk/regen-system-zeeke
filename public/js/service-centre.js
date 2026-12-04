document.addEventListener('DOMContentLoaded', async () => {
  const tx=(key,fallback,values={})=>Object.entries(values).reduce((text,[name,value])=>text.replace('{'+name+'}',()=>value),window.ReGenText?.get('support.'+key,fallback)||fallback);
  const safe=value=>String(value??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const date=value=>{const parsed=new Date(/^\d{4}-\d{2}-\d{2} /.test(value)?value.replace(' ','T')+'Z':value);return Number.isNaN(parsed.getTime())?tx("unknownDate","Unknown date"):parsed.toLocaleString(window.ReGenText?.locale||'en-MY',{dateStyle:'medium',timeStyle:'short'});};
  const named=(kind,value)=>window.ReGenText?.get('support.'+kind+'_'+value,'')||String(value??'').replaceAll('_',' ');
  const page=document.body.dataset.servicePage;
  const t=key=>ReGenText.get('notifications.'+key);
  const feedback=document.getElementById('service-feedback');
  const content=document.getElementById('service-content');
  const readAll=document.getElementById('read-all-notifications');
  const clearAll=document.getElementById('clear-all-notifications');
  let inboxUpdating=false;
  let csrf='';let requestNumber=0;let currentPage=1;
  const message=(text,error=false)=>{if(feedback){feedback.className='service-message'+(error?' is-error':'');feedback.textContent=text;feedback.scrollIntoView({block:'nearest',behavior:'smooth'});}else{const toast=document.createElement('div');toast.className='service-feature-message';toast.setAttribute('role','status');toast.textContent=text;document.body.append(toast);setTimeout(()=>toast.remove(),6000);}};
  let openTicketId=null,openTicketPage=1;const replyDrafts=new Map(),replyFiles=new Map();
  let attachmentLimits={maxFiles:4,maxFileBytes:5242880,maxTotalBytes:20971520},supportConfigReady=Promise.resolve();
  const empty=(title,text)=>`<section class="service-panel service-empty"><h2>${safe(title)}</h2><p>${safe(text)}</p></section>`;
  async function request(url,method='GET',body) {
    const controller=new AbortController();const timer=setTimeout(()=>controller.abort(),20000);
    try {
      const response=await fetch(url,{method,credentials:'same-origin',signal:controller.signal,headers:{...(body&&!(body instanceof FormData)?{'Content-Type':'application/json'}:{}),...(method!=='GET'?{'X-CSRF-Token':csrf}:{})},...(body?{body:body instanceof FormData?body:JSON.stringify(body)}:{})});
      const data=await response.json();if(data.code==='MAINTENANCE_MODE'&&document.body.classList.contains('user-workspace'))location.replace('/maintenance?returnTo='+encodeURIComponent(location.pathname+location.search));if(data.csrfToken)csrf=data.csrfToken;
      if (response.status === 401 && page && page !== 'reset') window.dispatchEvent(new Event('regen:session-expired'));
      return {...data,httpStatus:response.status,success:response.ok && data.success!==false};
    }catch{return {success:false,message:tx("noServer","We could not reach the server. Please try again.")};}finally{clearTimeout(timer);}
  }
  const featureSelectors={
    registration:'a[href="/register"],#register-form [type="submit"]',google_login:'#google-auth',
    cover_letters:'a[href="/cover-letters"]',templates:'a[href="/templates"],#change-resume-template',
    ai_assist:'.assist-launcher,.assist-open',ai_refine:'.ai-refine-row,.ai-regenerate',ai_review:'.ats-review-request',
    ai_cover_letter:'#generate-letter',pdf_download:'#download-letter,#btn-download-pdf,#download-resume',document_preview:'#preview-letter,#preview-open-top,#open-resume-preview,#studio-preview-refresh,#studio-preview-mode',
    photo_upload:'#photo-choose-btn,#photo-upload',support:'a[href="/support"]',profile_edit:'#profile-save',profile_email:'.email-change',self_delete:'#danger',
    profile_password:'.password-details',session_controls:'.session-revoke,#clear-session-history',document_settings:'#resume-layout-settings,#letter-design-settings',resume_rename:'#resume-rename',
    feedback:'.feedback-launcher',
  };
  let features={};let featureSyncQueued=false;
  const syncFeatures=()=>{
    featureSyncQueued=false;
    for(const [key,selector] of Object.entries(featureSelectors)) {
      const feature=features[key];if(!feature)continue;
      document.querySelectorAll(selector).forEach(element=>{
        if(!feature.visible)element.dataset.serviceHidden='true';
        else delete element.dataset.serviceHidden;
        if(!feature.available) {element.dataset.serviceUnavailable=key;element.setAttribute('aria-disabled','true');element.title=feature.message||feature.name+' is temporarily unavailable.';}
        else if(element.dataset.serviceUnavailable){delete element.dataset.serviceUnavailable;element.removeAttribute('aria-disabled');element.removeAttribute('title');}
      });
    }
  };
  document.addEventListener('click',event=>{
    const element=event.target.closest('[data-service-unavailable]');if(!element)return;
    event.preventDefault();event.stopImmediatePropagation();const f=features[element.dataset.serviceUnavailable];message(f?.message||f?.name+' is temporarily unavailable.');
  },true);
  const refreshFeatures=async()=>{
    const response=await request('/api/capabilities');
    if (!response.success) return;
    const previousPreview=features.document_preview?.available;
    features=response.features;
    syncFeatures();
    if (previousPreview!==features.document_preview?.available) {
      window.dispatchEvent(new CustomEvent('regen:preview-availability',{detail:{available:features.document_preview?.available===true}}));
    }
  };
  const workspacePage=!!page||(document.body.classList.contains('user-workspace')&&!document.body.classList.contains('auth-page'));
  const accountRequest=page!=='reset'&&workspacePage?Api.getMe():null;
  await refreshFeatures();
  if(!document.body?.isConnected)return;
  const featureTargets=Object.values(featureSelectors).join(',');
  const featureObserver=new MutationObserver(records=>{
    if (featureSyncQueued || !records.some(record=>Array.from(record.addedNodes).some(node=>
      node instanceof Element && (node.matches(featureTargets) || node.querySelector(featureTargets))))) return;
    featureSyncQueued=true;
    queueMicrotask(syncFeatures);
  });
  let featureTimer=null;
  const startFeatureUpdates=()=>{featureObserver.observe(document.body,{childList:true,subtree:true});if(featureTimer===null)featureTimer=window.setInterval(()=>{if(!document.hidden&&!window.ReGenLive?.connected)refreshFeatures();},60000);};
  startFeatureUpdates();
  window.addEventListener('pagehide',()=>{clearInterval(featureTimer);featureTimer=null;featureObserver.disconnect();});
  window.addEventListener('pageshow',event=>{if(event.persisted){startFeatureUpdates();refreshFeatures();}});
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)refreshFeatures();});

  if(page==='reset') {
    const token=new URLSearchParams(location.hash.slice(1)).get('token')||'';history.replaceState(null,'',location.pathname);
    const form=document.getElementById('reset-password-form');
    if(!/^[A-Za-z0-9_-]{43}$/.test(token)){message(ReGenText.get('auth.resetInvalid'),true);return;}
    form.hidden=false;
    const language = document.querySelector('[data-language-switch]');
    language?.addEventListener('click', () => {
      const target = new URL(language.href);
      target.hash = 'token=' + token;
      language.href = target.href;
    });
    form.onsubmit=async event=>{event.preventDefault();if(!form.reportValidity())return;const button=form.querySelector('[type="submit"]');if(button.disabled)return;button.disabled=true;const result=await request('/api/auth/password-reset','POST',{token,password:form.elements.password.value,confirmPassword:form.elements.confirmPassword.value});button.disabled=false;message(result.message,!result.success);if(result.success){form.reset();form.hidden=true;}};
    return;
  }
  const isWorkspace=workspacePage;
  if(!isWorkspace)return;
  const me=await accountRequest;if(me.csrfToken)csrf=me.csrfToken;if(!me.success){if(page)message(me.message||tx("signInContinue","Sign in to continue."),true);return;}
  if(me.termsAccepted===false)showTermsGate();
  function showTermsGate() {
    if(document.getElementById('terms-gate'))return;
    const text=(key,fallback)=>window.ReGenText?.get('terms.'+key,fallback)||fallback;
    const dialog=document.createElement('dialog');dialog.id='terms-gate';dialog.className='terms-gate';dialog.setAttribute('aria-labelledby','terms-gate-title');
    dialog.innerHTML='<form method="dialog" class="terms-gate-card" novalidate><h2 id="terms-gate-title"></h2><p class="terms-gate-body"></p>'
      +'<label class="terms-gate-check"><input type="checkbox" id="terms-gate-box"><span></span></label>'
      +'<p class="terms-gate-error" role="alert" hidden></p>'
      +'<div class="terms-gate-actions"><button type="button" class="terms-gate-out"></button><button type="submit" class="terms-gate-accept"></button></div></form>';
    const $=selector=>dialog.querySelector(selector);
    $('#terms-gate-title').textContent=text('gateTitle','Before you continue');
    $('.terms-gate-body').textContent=text('gateBody','Please read and accept our Terms of Use and Privacy Notice to use your account.');
    const label=$('.terms-gate-check span');
    label.append(text('agreeLead','I agree to the')+' ');
    for(const [href,key,fallback,glue] of [['/terms','linkTerms','Terms of Use',' '+text('and','and confirm that I have read the')+' '],['/privacy','linkPrivacy','Privacy Notice','.']]) {
      const link=document.createElement('a');link.href=href;link.target='_blank';link.rel='noopener';link.textContent=text(key,fallback);label.append(link,glue);
    }
    $('.terms-gate-out').textContent=text('gateSignOut','Sign out');
    const accept=$('.terms-gate-accept');accept.textContent=text('gateAccept','Accept and continue');
    const error=$('.terms-gate-error');const box=$('#terms-gate-box');
    dialog.addEventListener('cancel',event=>event.preventDefault());
    $('.terms-gate-out').addEventListener('click',async()=>{await request('/api/auth/logout','POST');location.assign('/login');});
    dialog.querySelector('form').addEventListener('submit',async event=>{
      event.preventDefault();
      if(!box.checked){error.textContent=text('required','Tick the box to continue.');error.hidden=false;box.focus();return;}
      accept.disabled=true;error.hidden=true;
      const result=await request('/api/auth/terms','POST',{acceptTerms:true});
      if(result.success){dialog.close();dialog.remove();return;}
      accept.disabled=false;error.textContent=result.message||text('gateError','We could not save your choice. Try again.');error.hidden=false;
    });
    document.body.append(dialog);dialog.showModal();box.focus();
  }
  window.ReGenFeedback?.start(request);
  window.addEventListener('regen:campaign-error',event=>message(event.detail?.message||tx("announcementFailed","This announcement could not load."),true));
  window.addEventListener('regen:campaigns-updated',()=>{notificationChanged();if(page==='notifications')notifications();});
  window.ReGenCampaigns?.start(request);
  window.ZeekeAccountMenu?.init({userName:me.userName||tx("yourAccount","Your account"),initials:window.ZeekeAccountMenu.initialsFromUser(me.user)});
  syncFeatures();
  const notificationBell=document.querySelector('.workspace-notification-bell');
  let lastNotificationId=null;
  let alertRequest=null;
  let notificationChannel=null;
  let alertTimer=null;
  let alertsNeedRefresh=false;
  function updateNotificationBell(data) {
    if(!notificationBell)return;
    const count=Math.max(0,Number(data.counts?.unread)||0);
    const badge=notificationBell.querySelector('[data-notification-count]');
    if(badge){badge.hidden=count===0;badge.textContent=count>99?'99+':String(count);}
    const label=count?tx("bellCount","Notifications, {count} unread",{count}):tx("bell","Notifications");
    notificationBell.setAttribute('aria-label',label);notificationBell.title=label;
  }
  async function checkAlerts() {
    if(alertRequest)return alertRequest;
    alertRequest=(async()=>{
      const data=await request('/api/notifications/count');
      if(!data.success){if(data.httpStatus===401)updateNotificationBell({counts:{unread:0},preferences:{}});return;}
      updateNotificationBell(data);
      const newest=Number(data.latest?.id||0);
      if(lastNotificationId!==null&&newest>lastNotificationId){
        if(page==='notifications')notifications();
        if(data.preferences.in_app_enabled&&window.ReGenLive?.isLeader!==false)window.dispatchEvent(new CustomEvent('regen:user-notification',{detail:data.latest}));
        if(window.ReGenLive?.isLeader!==false&&data.preferences.browser_enabled&&'Notification'in window&&Notification.permission==='granted')new Notification(tx("browserTitle","Kerjayaku update"),{body:data.latest.title,tag:'regen-user-'+newest});
      }
      lastNotificationId=newest;
    })().finally(()=>{alertRequest=null;if(alertsNeedRefresh){alertsNeedRefresh=false;checkAlerts();}});
    return alertRequest;
  }
  function notificationChanged() {
    if(alertRequest)alertsNeedRefresh=true;else checkAlerts();notificationChannel?.postMessage({type:'changed'});
  }
  function startNotificationUpdates() {
    if(alertTimer!==null)return;
    if('BroadcastChannel'in window){
      try{notificationChannel=new BroadcastChannel('regen-notifications');notificationChannel.onmessage=event=>{if(event.data?.type==='changed'&&!document.hidden){if(alertRequest)alertsNeedRefresh=true;else checkAlerts();}};}catch{}
    }
    alertTimer=setInterval(()=>{if(!document.hidden&&!window.ReGenLive?.connected)checkAlerts();},30000);checkAlerts();
  }
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)checkAlerts();});
  window.addEventListener('focus',()=>{if(!document.hidden)checkAlerts();});
  window.addEventListener('pagehide',()=>{clearInterval(alertTimer);alertTimer=null;notificationChannel?.close();notificationChannel=null;});
  window.addEventListener('pageshow',event=>{if(event.persisted)startNotificationUpdates();});
  startNotificationUpdates();
  if(page==='support'){
    const labels={live:tx("live","Live updates"),polling:tx("polling","Automatic updates"),paused:tx("paused","Updates paused while this tab is hidden"),offline:tx("offline","You are offline"),delayed:tx("delayed","Updates delayed · retrying automatically")};
    const indicator=document.createElement('p');indicator.className='service-live-state';indicator.textContent=labels[window.ReGenLive?.state]||tx("connecting","Connecting updates");indicator.dataset.state=window.ReGenLive?.state||'connecting';indicator.setAttribute('role','status');document.querySelector('.service-page-head>div')?.append(indicator);
    window.addEventListener('regen:live-status',event=>{indicator.dataset.state=event.detail.state;indicator.textContent=labels[event.detail.state]||tx("connecting","Connecting updates");});
  }

  let liveTimer;const liveTopics=new Set();let reconcileLive=false;
  const liveUpdate=event=>{
    if(event.detail?.topic)liveTopics.add(event.detail.topic);else reconcileLive=true;
    clearTimeout(liveTimer);liveTimer=setTimeout(()=>{
      const topics=reconcileLive?[]:[...liveTopics];liveTopics.clear();reconcileLive=false;const changed=names=>!topics.length||topics.some(topic=>names.includes(topic));
      if(changed(['notifications','support'])) {checkAlerts();if(page==='notifications')notifications();}
      if(changed(['features']))refreshFeatures();
      if(changed(['profile','ai','feedback','wallet']))window.ReGenAI?.force?.();
      if(page==='support'&&changed(['support'])){
        if(content.querySelector('#support-create'))return;
        if(content.querySelector('#support-reply [type="submit"]:disabled'))return;
        if(openTicketId)ticket(openTicketId,openTicketPage,true);else tickets();
      }
    },120);
  };
  window.addEventListener('regen:live-change',liveUpdate);window.addEventListener('regen:reconcile',liveUpdate);
  window.addEventListener('pagehide',()=>clearTimeout(liveTimer));
  if(!page)return;

  async function paginate(total,load) {
    const pages=Math.max(1,Math.ceil(Number(total)/25));
    content.insertAdjacentHTML('beforeend',`<nav class="service-pagination" aria-label="${tx("resultPages","Result pages")}"><button class="btn btn-secondary" id="service-prev" ${currentPage<=1?'disabled':''}>${tx("previous","Previous")}</button><span>${tx("pageOf","Page {page} of {pages}",{page:currentPage,pages})}</span><button class="btn btn-secondary" id="service-next" ${currentPage>=pages?'disabled':''}>${tx("next","Next")}</button></nav>`);
    content.querySelector('#service-prev').onclick=()=>{currentPage--;load();};content.querySelector('#service-next').onclick=()=>{currentPage++;load();};
  }
  function errorPanel(text,retry){content.innerHTML=empty(tx("pageFailed","Could not load this page"),text)+`<div class="service-actions"><button class="btn btn-primary" id="service-retry">${tx("tryAgain","Try again")}</button></div>`;content.querySelector('#service-retry').onclick=retry;}
  async function tickets() {
    openTicketId=null;
    const serial=++requestNumber;const response=await request('/api/support/tickets?page='+currentPage);if(serial!==requestNumber)return;
    if(!response.success){errorPanel(response.message,tickets);return;}
    content.innerHTML=response.items.length?`<div class="service-list">${response.items.map(t=>`<button class="service-ticket" data-ticket="${t.id}"><span><strong>#${t.id} ${safe(t.subject)}</strong><small>${safe(named('category',t.category))} · ${safe(tx("updatedOn","Updated {date}",{date:date(t.updated_at)}))}</small></span><span class="service-pill" data-status="${safe(t.status)}">${safe(named('status',t.status))}</span></button>`).join('')}</div>`:empty(tx("noneTitle","No requests yet"),tx("noneBody","Your support requests and replies will appear here. Use New support request if you need a hand."));
    content.querySelectorAll('[data-ticket]').forEach(button=>button.onclick=()=>ticket(Number(button.dataset.ticket)));
    if(Number(response.total)>25)paginate(response.total,tickets);
    history.replaceState(null,'','/support');
  }
  async function newTicket(topic) {
    const serial=++requestNumber;
    await supportConfigReady;
    if(serial!==requestNumber)return;
    content.innerHTML=`<section class="service-panel"><h2>${tx("howHelp","How can we help?")}</h2><p>${tx("includeSteps","Include the steps you took and what happened. Browser, device and screen details are included to help us investigate. Please leave out passwords, identity documents and payment details.")}</p><form class="service-form" id="support-create" style="margin-top:24px"><label>${tx("subject","Subject")}<input name="subject" minlength="5" maxlength="180" required placeholder="${tx("subjectHint","A short summary of the problem")}"></label><label>${tx("topic","Topic")}<select name="category"><option value="technical">${tx("topicTechnical","Technical problem")}</option><option value="account">${tx("topicAccount","Account access")}</option><option value="ai">${tx("topicAi","AI assistance")}</option><option value="resume">${tx("topicResume","Resume")}</option><option value="cover_letter">${tx("topicLetter","Cover letter")}</option><option value="billing">${tx("topicBilling","Billing")}</option><option value="other">${tx("topicOther","Something else")}</option></select></label><label>${tx("details","Details")}<textarea name="body" rows="7" minlength="10" maxlength="10000" required placeholder="${tx("detailsHint","Describe the issue and any error message you saw")}"></textarea></label><div class="service-actions"><button class="btn btn-primary" type="submit">${tx("submit","Submit request")}</button><button class="btn btn-secondary" type="button" id="cancel-ticket">${tx("cancel","Cancel")}</button></div></form></section>`;
    content.querySelector('#cancel-ticket').onclick=tickets;
    if (['technical','account','ai','resume','cover_letter','billing','other'].includes(topic)) {
      content.querySelector('[name="category"]').value=topic;
    }
    ReGenAttachments.picker(content.querySelector('#support-create'),attachmentLimits);
    content.querySelector('#support-create').onsubmit=async event=>{event.preventDefault();const form=event.currentTarget;if(!form.reportValidity())return;const button=form.querySelector('[type="submit"]');if(button.disabled)return;button.disabled=true;const clientContext={page:location.pathname,displayMode:matchMedia('(display-mode: standalone)').matches||navigator.standalone?'standalone':'browser',width:innerWidth,height:innerHeight,timezone:Intl.DateTimeFormat().resolvedOptions().timeZone};const result=await request('/api/support/tickets','POST',ReGenAttachments.payload(form,{clientContext}));button.disabled=false;if(!result.success){message(result.message,true);return;}message(tx("received","Request #{id} received. You can follow its progress here. A confirmation email has been queued if support emails are enabled.",{id:result.id}));ticket(result.id);};
    content.querySelector('[name="subject"]').focus();
  }
  if (page === 'support') window.ReGenMochiSupport = {
    async prepare(draft) {
      if (!draft || !['technical','account','ai','resume','cover_letter','billing','other'].includes(draft.category)) return false;
      let form=content.querySelector('#support-create');
      if (!form) {
        if (content.querySelector('#support-reply')) return false;
        await newTicket(draft.category);
        form=content.querySelector('#support-create');
      }
      if (!form || form.elements.subject.value || form.elements.body.value) return false;
      form.elements.subject.value=draft.subject;
      form.elements.category.value=draft.category;
      form.elements.body.value=draft.body;
      form.elements.subject.focus();
      return true;
    },
  };
  async function ticket(id, messagePage=1,live=false) {
    const same=openTicketId===id;const existing=content.querySelector('#support-reply');const focused=existing?.contains(document.activeElement);const scroll=window.scrollY;
    const serial=++requestNumber;const response=await request('/api/support/tickets/'+id+'?messagePage='+messagePage);if(serial!==requestNumber)return;
    if(!response.success){errorPanel(response.message,()=>ticket(id));return;}
    if(same&&existing?.elements.body){replyDrafts.set(id,existing.elements.body.value);replyFiles.set(id,ReGenAttachments.files(existing));}openTicketId=id;openTicketPage=messagePage;
    const t=response.ticket;
    content.innerHTML=`<div class="service-actions" style="margin:0 0 20px"><button class="btn btn-secondary" id="back-to-tickets">${tx("allRequests","← All requests")}</button></div><section class="service-panel"><p class="service-eyebrow">${tx("requestNumber","Request #{id}",{id:t.id})}</p><h2 style="margin-top:12px">${safe(t.subject)}</h2><div class="service-ticket-meta"><span class="service-pill">${safe(named('status',t.status))}</span><span>${safe(tx("openedOn","Opened {date}",{date:date(t.created_at)}))}</span></div><div class="service-thread">${response.messages.map(m=>`<article class="service-reply${m.author_type==='admin'?' is-staff':''}"><header><strong>${m.author_type==='admin'?tx("staff","Kerjayaku support"):tx("you","You")}</strong><time>${safe(date(m.created_at))}</time></header><p>${safe(m.body)}</p>${ReGenAttachments.render(m.attachments)}</article>`).join('')}</div></section>${t.status==='closed'?`<section class="service-panel service-closed"><h2>${tx("closedTitle","This request is closed")}</h2><p>${tx("closedBody","The conversation is read-only. Contact support with a new request if you need more help. Our team can reopen this request when needed.")}</p></section>`:`<section class="service-panel"><h2>${tx("addReply","Add a reply")}</h2><p>${tx("reopenNote","Replying reopens a resolved request so our support team can follow up.")}</p><form class="service-form" id="support-reply" style="margin-top:20px"><label>${tx("yourMessage","Your message")}<textarea name="body" rows="5" maxlength="10000" required></textarea></label><div class="service-actions"><button class="btn btn-primary" type="submit">${tx("sendReply","Send reply")}</button></div></form></section>`}`;
    const reply=content.querySelector('#support-reply');if(reply&&replyDrafts.has(id)){reply.elements.body.value=replyDrafts.get(id);if(live&&focused){reply.elements.body.focus({preventScroll:true});window.scrollTo({top:scroll,behavior:'instant'});}}
    if(reply){await supportConfigReady;attachmentLimits=response.attachmentLimits||attachmentLimits;ReGenAttachments.picker(reply,attachmentLimits,replyFiles.get(id)||[],true);}
    content.querySelector('#back-to-tickets').onclick=tickets;
    if(content.querySelector('#support-reply'))content.querySelector('#support-reply').onsubmit=async event=>{event.preventDefault();const form=event.currentTarget;if(!form.reportValidity())return;const button=form.querySelector('[type="submit"]');if(button.disabled)return;button.disabled=true;const result=await request('/api/support/tickets/'+id,ReGenAttachments.files(form).length?'POST':'PATCH',ReGenAttachments.files(form).length?ReGenAttachments.payload(form,{version:Number(t.version)}):{body:form.elements.body.value,version:Number(t.version)});button.disabled=false;if(!result.success){message(result.message,true);return;}message(tx("replySent","Your reply was sent."));replyDrafts.delete(id);replyFiles.delete(id);ReGenAttachments.clear(form);form.reset();ticket(id);};
    const paging=response.messagePagination;
    if(paging?.pages>1){const nav=document.createElement('nav');nav.className='service-pagination';nav.setAttribute('aria-label',tx("conversationPages","Conversation pages"));nav.innerHTML=`<button class="btn btn-secondary" data-older ${paging.page>=paging.pages?'disabled':''}>${tx("older","Older messages")}</button><span>${tx("pageOf","Page {page} of {pages}",{page:paging.page,pages:paging.pages})}</span><button class="btn btn-secondary" data-newer ${paging.page<=1?'disabled':''}>${tx("newer","Newer messages")}</button>`;content.querySelector('.service-thread').after(nav);nav.querySelector('[data-older]').onclick=()=>ticket(id,paging.page+1);nav.querySelector('[data-newer]').onclick=()=>ticket(id,paging.page-1);}
    history.replaceState(null,'','/support?ticket='+id);
  }
  function notificationAction(item) {
    if(item.category==='announcement'&&item.link==='/notifications')return '';
    const link=item.link==='/notifications'?(item.category==='support'?'/support':'/profile'):item.link;
    const label=link==='/builder'?t('openResumeStudio')
      : /^\/(?:store\/)?payments\?order=/.test(link)?t('viewPayment')
      : link.includes('campaign=')?tx("announcementDetails","Announcement details"):item.category==='support'?tx("openRequest","Open request"):tx("reviewAccount","Review account");
    return `<a href="${safe(link)}" data-notification-open="${item.id}">${safe(label)} <span aria-hidden="true">↗</span></a>`;
  }
  async function notifications() {
    const serial=++requestNumber;const response=await request('/api/notifications?page='+currentPage);if(serial!==requestNumber)return;
    if(!response.success){errorPanel(response.message,notifications);return;}updateNotificationBell(response);
    readAll.disabled=inboxUpdating||!Number(response.counts.unread);
    clearAll.disabled=inboxUpdating||!Number(response.counts.total);
    if(currentPage>1&&!response.items.length){
      currentPage=Math.max(1,Math.ceil(Number(response.counts.total)/25));
      return notifications();
    }
    const icons={security:'lock',support:'letter',account:'personal',announcement:'award'};
    const items=response.items.map(item=>`
      <article class="service-notification${item.read_at?'':' is-unread'}">
        <div class="notification-symbol" aria-hidden="true">${ReGenIcons.icon(icons[item.category]||'letter')}</div>
        <div class="notification-copy">
          <header><span>${safe(named('notice',item.category))}</span><time>${safe(date(item.created_at))}</time></header>
          <h2>${safe(item.title)}</h2><p>${safe(item.body)}</p>${notificationAction(item)}
        </div>
        <div class="notification-actions">
          ${item.read_at?'':`<button class="notification-read" data-read="${item.id}" type="button" aria-label="${safe(tx("markTitleRead","Mark {title} as read",{title:item.title}))}" title="${tx("markRead","Mark as read")}">${ReGenIcons.icon('check')}</button>`}
          <button class="notification-read notification-remove" data-remove="${item.id}" type="button" aria-label="${safe(tx("removeTitle","Remove {title}",{title:item.title}))}" title="${tx("removeNotification","Remove notification")}">${ReGenIcons.icon('trash')}</button>
        </div>
      </article>`);
    content.innerHTML=`<div class="service-list">${items.join('')||empty(t('emptyTitle'),t('empty'))}</div>`;
    const read=async id=>{const result=await request('/api/notifications/read','POST',{id});if(!result.success){message(result.message,true);return;}notificationChanged();notifications();};
    content.querySelectorAll('[data-read]').forEach(button=>button.onclick=()=>read(Number(button.dataset.read)));
    content.querySelectorAll('[data-notification-open]').forEach(link=>link.onclick=()=>{request('/api/notifications/read','POST',{id:Number(link.dataset.notificationOpen)}).then(result=>{if(result.success)notificationChanged();});});
    content.querySelectorAll('[data-remove]').forEach(button=>button.onclick=async()=>{
      button.disabled=true;
      const result=await request('/api/notifications/'+Number(button.dataset.remove),'DELETE');
      if(!result.success){button.disabled=false;message(result.message,true);return;}
      notificationChanged();
      message(tx("removed","Notification removed."));
      await notifications();
      (content.querySelector('[data-remove]')||document.getElementById('read-all-notifications'))?.focus({preventScroll:true});
    });
    if(Number(response.counts.total)>25)paginate(response.counts.total,notifications);
  }
  if (page==='support') {
    document.getElementById('new-support-ticket').onclick=()=>newTicket();
    const params=new URLSearchParams(location.search), id=Number(params.get('ticket'));
    supportConfigReady=request('/api/support/configuration').then(result=>{
      if (!result.success) return;
      attachmentLimits=result.attachments||attachmentLimits;
      const description=document.querySelector('.service-page-head p:not(.service-eyebrow)');
      if(description) description.textContent=result.message;
    });
    if (id>0) ticket(id);
    else if (params.get('new')==='1') newTicket(params.get('topic'));
    else tickets();
  }
  if(page==='notifications'){
    async function updateInbox(url, method, body) {
      inboxUpdating=true;
      readAll.disabled=clearAll.disabled=true;
      const result=await request(url,method,body);
      inboxUpdating=false;
      if(result.success){
        if(method==='DELETE'){
          currentPage=1;
          message(t('cleared'));
        }
        notificationChanged();
      } else {
        message(result.message||t('clearFailed'),true);
      }
      await notifications();
      if(result.success && method==='DELETE' && clearAll.disabled) {
        document.getElementById('main-content').focus({preventScroll:true});
      }
    }
    readAll.onclick=()=>updateInbox('/api/notifications/read','POST',{});
    clearAll.onclick=async()=>{
      if(!await ReGenDialog.confirm({title:t('clearTitle'),message:t('clearDescription'),confirmLabel:t('clear'),danger:true}))return;
      if(!inboxUpdating) await updateInbox('/api/notifications','DELETE');
    };
    notifications();
  }


});
