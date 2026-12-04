/* Campaign notices are in-app records. Claim retries reuse the same reference. */
window.ReGenCampaigns = (() => {
  const tx=(key,fallback,values={})=>Object.entries(values).reduce((text,[name,value])=>text.replace('{'+name+'}',()=>value),window.ReGenText?.get('campaign.'+key,fallback)||fallback);
  const safe=value=>String(value??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  let request,host,dialog,timer=null,pending=null,signature=null,started=false,pageActive=true,updateDelay=30000;
  const claimsInProgress=new Set();
  const references=new Map();
  const copy=key=>safe(ReGenText.get(key));
  function banner(campaign, {preview=false, mark, close, arrow, actions}) {
    const heading = preview ? 'h4' : 'h2';
    const dismiss = preview ? `<span class="campaign-dismiss" aria-hidden="true">${close}</span>`
      : `<button class="campaign-dismiss" type="button" aria-label="${copy('campaign.dismiss')}" title="${copy('campaign.dismiss')}">${close}</button>`;
    const detail = preview ? `<span class="campaign-details">${copy('campaign.details')} ${arrow}</span>`
      : `<button class="campaign-details" type="button" data-campaign-details>${copy('campaign.details')} ${arrow}</button>`;
    return `<span class="campaign-mark" aria-hidden="true">${mark}</span>
      <div class="campaign-heading"><span class="campaign-kicker">${copy('campaign.from')}</span><${heading}>${safe(campaign.title)}</${heading}></div>
      ${dismiss}<p class="campaign-summary">${safe(campaign.body)}</p>
      <div class="campaign-actions">${actions}${detail}</div>
      <p class="campaign-status" data-campaign-status role="status"></p>`;
  }
  function actionControl(action, primary = false) {
    if (!action) return '';
    const label = copy('campaign.action.' + action.key);
    const variant = primary ? 'primary' : 'secondary';
    if (action.kind === 'feedback') {
      return `<button class="btn btn-${variant}" type="button" data-campaign-action aria-haspopup="dialog">${label}</button>`;
    }
    if (action.kind === 'link' && /^\/[a-z][a-z/-]*$/.test(action.href)) {
      return `<a class="btn btn-${variant}" href="${safe(action.href)}" data-campaign-action>${label}</a>`;
    }
    return '';
  }
  function bindAction(container, trigger = null) {
    const button = container.querySelector('button[data-campaign-action]');
    if (!button) return;
    button.onclick = () => {
      if (container instanceof HTMLDialogElement) container.close();
      window.ReGenFeedback?.open('general', trigger || button);
    };
  }
  const date=value=>new Date(utc(value)).toLocaleString(ReGenText.locale,{timeZone:'Asia/Kuala_Lumpur',dateStyle:'medium',timeStyle:'short'});
  // A6: a linked promotion with a code shows that code, to use at checkout.
  function promo(campaign) {
    if(!campaign.promotion?.code)return '';
    return `<p class="campaign-reward">${safe(ReGenText.get('campaign.useCode').replace('{code}',campaign.promotion.code))}</p>`;
  }
  function reward(campaign) {
    if(!campaign.rewardEnabled)return '';
    if(campaign.active&&campaign.claimsReceived>0&&campaign.claimsRemaining===0)return '<span class="campaign-state">'+safe(campaign.claimsReceived===1?tx("receivedOne","Reward received · {count} claim",{count:campaign.claimsReceived}):tx("receivedMany","Reward received · {count} claims",{count:campaign.claimsReceived}))+'</span>';
    const left={count:campaign.claimsRemaining};
    const terms=[tx("perClaim","{amount} bonus Coin per claim",{amount:campaign.rewardAmount}),campaign.claimsRemaining===1?tx("availableOne","{count} claim available to you",left):tx("availableMany","{count} claims available to you",left),campaign.endsAt?tx("ends","Ends {date}",{date:date(campaign.endsAt)}):''].filter(Boolean).join(' · ');
    const state=campaign.active?(campaign.claimsReceived>0&&campaign.claimsRemaining===0?tx("allClaimed","Your available rewards have been claimed."):tx("noReward","No reward is currently available for this account.")):tx("rewardGone","This reward is no longer available.");
    return `<p class="campaign-reward">${safe(terms)}</p>${campaign.canClaim?'<button class="btn btn-primary" type="button" data-campaign-claim>'+safe(tx("claim","Claim {amount} Coin",{amount:campaign.rewardAmount}))+'</button>':'<span class="campaign-state">'+safe(state)+'</span>'}`;
  }
  function bindClaim(container,campaign,updated) {
    container.querySelector('[data-campaign-claim]')?.addEventListener('click',async event=>{
      const button=event.currentTarget;if(button.disabled)return;claimsInProgress.add(campaign.id);button.disabled=true;button.textContent=tx("claiming","Claiming…");
      if(!references.has(campaign.id))references.set(campaign.id,crypto.randomUUID());
      const result=await request('/api/campaigns/'+campaign.id+'/claim','POST',{requestKey:references.get(campaign.id)});
      const status=container.querySelector('[data-campaign-status]');
      if(!result.success){claimsInProgress.delete(campaign.id);status.textContent=result.message;button.disabled=false;button.textContent=tx("tryAgain","Try claim again");return;}
      claimsInProgress.delete(campaign.id);references.delete(campaign.id);signature=null;updated(result.campaign);
      container.querySelector('[data-campaign-status]').textContent=tx("granted","{amount} bonus Coin received. Your bonus balance is {balance}.",{amount:result.rewardGranted,balance:result.bonus.balance});
      window.dispatchEvent(new CustomEvent('regen:bonus-updated'));window.ReGenAI?.force?.();
    });
  }
  function card(campaign) {
    const element=document.createElement('article');element.dataset.campaignId=campaign.id;
    const render=value=>{
      campaign=value;
      element.className='campaign-banner campaign-neutral';
      element.innerHTML=banner(campaign,{
        mark:ReGenIcons.icon('announcement'),close:ReGenIcons.icon('close'),arrow:ReGenIcons.icon('arrowRight'),
        actions:promo(campaign)+reward(campaign)+actionControl(campaign.action,!campaign.canClaim),
      });
      bindClaim(element,campaign,render);
      bindAction(element);
      element.querySelector('[data-campaign-details]').onclick=event=>open(campaign.id,event.currentTarget);
      element.querySelector('.campaign-dismiss').onclick=async event=>{const button=event.currentTarget;button.disabled=true;const result=await request('/api/campaigns/'+campaign.id+'/dismiss','POST',{});if(result.success){element.remove();signature=null;window.dispatchEvent(new Event('regen:campaigns-updated'));}else{element.querySelector('[data-campaign-status]').textContent=result.message;button.disabled=false;}};
    };render(campaign);return element;
  }
  async function open(id, trigger = document.activeElement) {
    const result=await request('/api/campaigns/'+id);if(!result.success){window.dispatchEvent(new CustomEvent('regen:campaign-error',{detail:{message:result.message}}));return;}
    dialog?.close();
    const modal=document.createElement('dialog');
    dialog=modal;
    modal.className='campaign-dialog';
    modal.setAttribute('aria-labelledby','campaign-dialog-title');
    document.body.append(modal);
    const render=campaign=>{
      modal.innerHTML=`<div class="campaign-detail campaign-neutral">
        <header><span class="campaign-kicker">${copy('campaign.announcement')}</span>
          <button class="campaign-dismiss" type="button" aria-label="${copy('common.close')}">${ReGenIcons.icon('close')}</button></header>
        <h2 id="campaign-dialog-title">${safe(campaign.title)}</h2><p class="campaign-body">${safe(campaign.body)}</p>
        <div class="campaign-actions">${promo(campaign)}${reward(campaign)}${actionControl(campaign.action,!campaign.canClaim)}</div><p class="campaign-status" data-campaign-status role="status"></p>
        ${campaign.rewardEnabled?'<p class="campaign-footnote">'+safe(tx("footnote","Bonus Coin remain until used. Each claim is recorded in your account history."))+'</p>':''}</div>`;
      modal.querySelector('.campaign-dismiss').onclick=()=>modal.close();
      bindClaim(modal,campaign,render);
      bindAction(modal,trigger);
    };
    render(result.campaign);
    modal.addEventListener('close',()=>modal.remove(),{once:true});
    modal.showModal();
  }
  const utc=value=>new Date(/^\d{4}-\d{2}-\d{2} /.test(value)?value.replace(' ','T')+'Z':value).getTime();
  function schedule(){clearTimeout(timer);timer=null;if(pageActive&&!document.hidden)timer=setTimeout(refresh,updateDelay);}
  async function refresh() {
    if(pending)return pending;
    if(document.hidden){schedule();return;}
    pending=(async()=>{
      const result=await request('/api/campaigns');
      if(!result.success||!Array.isArray(result.items)){updateDelay=60000;return;}
      updateDelay=30000;
      if(result.nextChangeAt&&result.serverNow){const until=utc(result.nextChangeAt)-utc(result.serverNow);if(until>0)updateDelay=Math.max(1000,Math.min(30000,until+250));}
      const next=JSON.stringify([result.items,result.hasMore]);
      if(signature===next||claimsInProgress.size)return;
      const changed=signature!==null;signature=next;
      if(host?.isConnected){
        const focused=document.activeElement;const cardId=focused?.closest('[data-campaign-id]')?.dataset.campaignId;
        const action=['data-campaign-claim','data-campaign-details','data-campaign-action'].find(attribute=>focused?.hasAttribute(attribute));
        host.replaceChildren(...result.items.map(card));
        if(result.hasMore){const link=document.createElement('a');link.href='/notifications';link.className='campaign-details';link.textContent=tx("allInNotifications","All announcements in Notifications →");host.append(link);}
        if(cardId&&action)host.querySelector('[data-campaign-id="'+cardId+'"] ['+action+']')?.focus({preventScroll:true});
      }
      if(changed)window.dispatchEvent(new Event('regen:campaigns-updated'));
    })().finally(()=>{pending=null;schedule();});
    return pending;
  }
  function startUpdates(){if(!document.hidden)refresh();}
  return {banner,start:transport=>{
    request=transport;if(started)return;started=true;
    if(location.pathname==='/dashboard'){
      host=document.querySelector('[data-campaign-feed]');
      if(!host){host=document.createElement('section');host.className='campaign-feed';host.setAttribute('aria-label',tx("announcements","Announcements"));document.querySelector('.dash-page-header')?.after(host);}
    }
    window.addEventListener('regen:live-change',event=>{if(['campaigns','features'].includes(event.detail.topic))refresh();});
    window.addEventListener('regen:reconcile',refresh);
    startUpdates();
    document.addEventListener('visibilitychange',()=>{if(document.hidden){clearTimeout(timer);timer=null;}else startUpdates();});
    window.addEventListener('focus',startUpdates);
    window.addEventListener('pagehide',()=>{pageActive=false;clearTimeout(timer);timer=null;});
    window.addEventListener('pageshow',event=>{pageActive=true;if(event.persisted)startUpdates();});
    const id=Number(new URLSearchParams(location.search).get('campaign'));if(location.pathname==='/notifications'&&id>0)open(id);
    document.addEventListener('click',event=>{const link=event.target.closest('a[href^="/notifications?campaign="]');if(!link||event.ctrlKey||event.metaKey)return;event.preventDefault();const id=Number(new URL(link.href).searchParams.get('campaign'));open(id,link);});
  }};
})();
