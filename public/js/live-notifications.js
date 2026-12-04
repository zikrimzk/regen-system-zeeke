/* Persistent inbox delivery is always on; optional on-screen/browser alerts require consent. */
(()=>{
  let region;
  const tx=(key,fallback,values={})=>Object.entries(values).reduce((text,[name,value])=>text.replace('{'+name+'}',()=>value),window.ReGenText?.get('live.'+key,fallback)||fallback);
  function updateStatus(state){const bell=document.querySelector('.workspace-notification-bell');if(!bell)return;bell.dataset.deliveryState=state;const delivery={live:tx("live","Live updates"),polling:tx("polling","Automatic updates"),offline:tx("offline","Offline"),delayed:tx("delayed","Updates delayed"),paused:tx("paused","Updates paused")}[state]||tx("checking","Checking for updates");bell.title=(bell.getAttribute('aria-label')||tx("notifications","Notifications"))+' · '+delivery;}
  window.addEventListener('regen:live-status',event=>updateStatus(event.detail.state));
  window.addEventListener('regen:user-notification',event=>{
    const item=event.detail;if(!item||document.hidden)return;
    if(!region){region=document.createElement('div');region.className='user-notification-toasts';region.setAttribute('role','log');region.setAttribute('aria-live','polite');region.setAttribute('aria-label',tx("newNotifications","New notifications"));document.body.append(region);}
    if(region.querySelector('[data-notification-id="'+Number(item.id)+'"]'))return;
    const toast=document.createElement('article');toast.className='user-notification-toast';toast.dataset.notificationId=Number(item.id);
    const heading=document.createElement('strong');heading.textContent=item.title;
    const body=document.createElement('p');body.textContent=String(item.body||'').slice(0,160);
    const link=document.createElement('a');link.href=/^\/(?:dashboard|support|notifications|store|payments)(?:\?|$)/.test(item.link||'')?item.link:'/notifications';link.textContent=tx("view","View update →");link.onclick=async event=>{event.preventDefault();await Api.readNotification(Number(item.id));location.assign(link.href);};
    const close=document.createElement('button');close.type='button';close.setAttribute('aria-label',tx("dismiss","Dismiss notification"));close.textContent='×';close.onclick=()=>toast.remove();toast.append(heading,body,link,close);region.append(toast);
    while(region.children.length>3)region.firstElementChild.remove();setTimeout(()=>toast.remove(),12000);
  });
  document.addEventListener('DOMContentLoaded',()=>updateStatus(window.ReGenLive?.state||'connecting'));
})();
