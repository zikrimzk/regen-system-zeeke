window.ReGenFeedback = (() => {
  let request;
  let ready = false;
  let prompted = false;
  let activeDialog = null;
  let opening = false;
  const escape = value => String(value ?? '').replace(/[&<>"']/g, value => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[value]));
  const text = (key, values = {}) => window.ReGenText.get('feedback.' + key)
    .replace(/\{([a-z]+)\}/g, (placeholder, name) => values[name] ?? placeholder);
  const local = (key, values) => escape(text(key, values));
  const format = value => Number(value).toLocaleString(window.ReGenText.locale);

  function ratingField(name, legend, optional = false) {
    return `<fieldset class="feedback-rating"><legend>${local(legend)}${optional?` <span>${local('optional')}</span>`:''}</legend><div class="feedback-stars">${[1,2,3,4,5].map(star=>`<label><input type="radio" name="${name}" value="${star}" ${optional?'':'required'}><span aria-hidden="true">★</span><span class="sr-only">${local(star===1?'star':'stars',{count:star})}</span></label>`).join('')}</div><p>${local('scale')}</p></fieldset>`;
  }

  async function open(source = 'general', returnFocus = document.activeElement) {
    if (!ready || activeDialog || opening) return;
    opening = true;
    const status = await request('/api/feedback');
    opening = false;
    if (!status.success || !status.policy.enabled) {
      const notice=document.createElement('div');notice.className='service-feature-message';notice.setAttribute('role','status');notice.textContent=status.message||text('unavailable');document.body.append(notice);setTimeout(()=>notice.remove(),6000);
      return;
    }
    const dialog = document.createElement('dialog');
    activeDialog = dialog;
    dialog.className = 'feedback-dialog';
    dialog.setAttribute('aria-labelledby','feedback-title');
    const remaining = Number(status.rewardsRemaining);
    const reward = status.rewardEligible && status.policy.reward > 0
      ? `<p class="feedback-reward">${local('reward',{count:format(status.policy.reward)})} ${local(remaining === 1 ? 'rewardLeftOne' : 'rewardLeftMany',{count:format(remaining)})}</p>` : '';
    const areas = ['overall','resume','ai','templates','downloads','cover_letters','account','support'];
    dialog.innerHTML = `<form method="post"><header><h2 id="feedback-title">${escape(ReGenText.get('nav.feedback'))}</h2><button type="button" class="feedback-close" aria-label="${escape(ReGenText.get('common.close'))}">×</button></header><div class="feedback-body">${reward}${ratingField('rating','rating')}
      <details class="feedback-extra"><summary>${local('extra')}</summary>${ratingField('functionalityRating','functionality',true)}${ratingField('easeRating','ease',true)}</details>
      <label class="feedback-field">${local('topic')}<select name="area">${areas.map(key=>`<option value="${key}"${source==='resume_download'&&key==='downloads'?' selected':''}>${local(key)}</option>`).join('')}</select></label>
      <label class="feedback-field">${local('comment')}<textarea name="comment" rows="4" minlength="10" maxlength="5000" required></textarea></label><p class="feedback-privacy">${local('privacy')} ${local('needReply')} <a href="/support">${local('contactSupport')}</a>.</p><p class="feedback-error" role="status"></p></div><footer><button type="button" class="btn btn-secondary" data-later>${local('later')}</button><button type="submit" class="btn btn-primary">${local('send')}</button></footer></form>`;
    document.body.append(dialog);
    const close = () => dialog.close();
    dialog.querySelector('.feedback-close').onclick = close;
    dialog.querySelector('[data-later]').onclick = close;
    dialog.addEventListener('close',()=>{dialog.remove();activeDialog=null;if(returnFocus?.isConnected)returnFocus.focus();},{once:true});
    dialog.addEventListener('click',event=>{if(event.target!==dialog)return;const bounds=dialog.getBoundingClientRect();if(event.clientX<bounds.left||event.clientX>bounds.right||event.clientY<bounds.top||event.clientY>bounds.bottom)close();});
    const form = dialog.querySelector('form');
    const submissionKey = crypto.randomUUID();
    form.addEventListener('submit',async event=>{
      event.preventDefault();
      if (!form.reportValidity()) return;
      const button = form.querySelector('[type="submit"]');
      if (button.disabled) return;
      button.disabled = true;
      button.textContent = text('sending');
      const values = Object.fromEntries(new FormData(form));
      const result = await request('/api/feedback','POST',{...values,source,submissionKey});
      button.disabled = false;
      button.textContent = text('send');
      if (!result.success) { form.querySelector('.feedback-error').textContent=result.message||text('failed');return; }
      prompted = true;
      window.dispatchEvent(new CustomEvent('regen:bonus-updated',{detail:result.bonus}));
      window.ReGenAI?.loadStatus({force:true});
      const bonusMessage = result.rewardGranted > 0
        ? local('rewarded',{count:format(result.rewardGranted),balance:format(result.bonus.balance)}) : local('thanks');
      dialog.classList.add('is-complete');
      form.innerHTML = `<div class="feedback-thanks"><span aria-hidden="true">✓</span><h2 id="feedback-title">${local('received')}</h2><p>${bonusMessage}</p><button class="btn btn-primary" type="button">${local('done')}</button></div>`;
      form.querySelector('button').onclick = close;
      form.querySelector('button').focus();
    });
    dialog.showModal();
    form.querySelector('input').focus();
  }

  async function afterDownload() {
    if (!ready || prompted) return;
    const status=await request('/api/feedback');
    if (!status.success || !status.policy.enabled || !status.policy.downloadPrompt) return;
    if (status.lastFeedbackAt && Date.now()-new Date(status.lastFeedbackAt.replace(' ','T')+'Z').getTime()<7*86400000) return;
    prompted=true;
    open('resume_download');
  }

  function start(client) {
    if(ready)return;
    request=client;
    ready=true;
    const launcher=document.createElement('button');
    launcher.type='button';launcher.className='feedback-launcher';launcher.setAttribute('aria-label',ReGenText.get('nav.feedback'));launcher.setAttribute('aria-haspopup','dialog');
    launcher.innerHTML=`<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 11a8 8 0 0 1-8 8H7l-4 3V6a3 3 0 0 1 3-3h12a3 3 0 0 1 3 3z"/><path d="M7 8h10M7 12h7"/></svg><span>${escape(ReGenText.get('nav.feedback'))}</span>`;
    launcher.onclick=()=>open();
    // These workspaces expose feedback in the account menu, keeping primary actions clear.
    if(!document.body.matches('.builder-page,.cover-letter-page,.template-page,.store-page,[data-workspace-view="overview"]'))document.body.append(launcher);
    document.querySelectorAll('[data-feedback-open]').forEach(button => {
      button.onclick = () => {
        const toggle = document.getElementById('account-menu-toggle');
        button.closest('.account-menu-panel')?.classList.add('hidden');
        toggle?.setAttribute('aria-expanded','false');
        toggle?.focus();
        open('general',toggle || button);
      };
    });
    if(document.body.dataset.servicePage==='feedback'){
      const trigger = document.getElementById('open-feedback');
      trigger.disabled = false;
      trigger.addEventListener('click', () => open('general',trigger));
      document.getElementById('feedback-page-status').hidden = true;
    }
  }
  window.addEventListener('regen:resume-downloaded',afterDownload);
  return {start,open};
})();
