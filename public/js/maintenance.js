document.addEventListener('DOMContentLoaded',()=>{
  const preview=document.body.dataset.preview==='true';let timer;
  const malayPage=document.documentElement.lang.startsWith('ms');
  const date=value=>new Date(value.replace(' ','T')+'Z').toLocaleString(malayPage?'ms-MY':'en-MY',{timeZone:'Asia/Kuala_Lumpur',dateStyle:'medium',timeStyle:'short'})+(malayPage?' waktu Malaysia':' MYT');
  const render=state=>{
    // A8: Malay wording when the page is in Malay and it has been written.
    const malay=malayPage&&state.titleMs&&state.messageMs;
    document.getElementById('maintenance-title').textContent=malay?state.titleMs:state.title;
    document.getElementById('maintenance-message').textContent=malay?state.messageMs:state.message;
    const estimate=document.getElementById('maintenance-estimate');const when=state.estimatedAt||state.endsAt;estimate.hidden=!when;
    if(when)estimate.querySelector('span').textContent=(state.estimatedAt?document.body.dataset.estimated:document.body.dataset.scheduled)+' '+date(when);
    if (!state.active && !preview) {
      const destination = document.body.dataset.returnTo || '/dashboard';
      const returnPath = destination.split('?')[0];
      const currentPath = location.pathname.replace(/\/$/, '').replace(/\.html$/, '');
      // A verification link's fragment stays in the browser while the server renders maintenance.
      const emailToken = currentPath === returnPath && ['/verify-email', '/reset-password'].includes(returnPath)
        && /^#token=[A-Za-z0-9_-]{43}$/.test(location.hash) ? location.hash : '';
      location.replace(destination + emailToken);
    }
  };
  async function check(){try{const response=await fetch('/api/system/status',{cache:'no-store'});if(response.ok)render((await response.json()).maintenance);}catch{}clearTimeout(timer);if(!document.hidden)timer=setTimeout(check,10000);}
  document.querySelector('.maintenance-preview-label').hidden=!preview;
  if (preview) return;
  window.addEventListener('regen:maintenance',event=>render(event.detail));
  document.addEventListener('visibilitychange',()=>{clearTimeout(timer);if(!document.hidden)check();});
  window.addEventListener('pagehide',()=>clearTimeout(timer));check();
});
