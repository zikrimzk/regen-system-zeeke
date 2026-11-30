window.ReGenAdminCampaigns = context => {
  const {root,api,safe,formatDate,toast,stamp,fail,dialog,submit,panel,table,field,note,icon}=context;
  let page=1, sequence=0;
  let destinations = [], destinationsAvailable = true;
  const label = key => ReGenText.get('admin.'+key);
  const copy = key => safe(label(key));
  const local=value=>value?new Date(value.replace(' ','T')+'Z').toLocaleString('sv-SE',{timeZone:'Asia/Kuala_Lumpur'}).slice(0,16).replace(' ','T'):'';
  const iso=value=>value?new Date(value+'+08:00').toISOString().replace('.000Z','Z'):null;
  const labels={draft:'Draft',scheduled:'Scheduled',live:'Live',paused:'Paused',ended:'Ended',archived:'Archived'};
  const badge=item=>`<span class="campaign-status-label" data-state="${safe(item.visibility?.state||item.status)}">${safe(labels[item.visibility?.state||item.status]||item.status)}</span>`;

  async function campaigns(){
    const token=++sequence;
    const data=await api('/api/admin/campaigns?page='+page);
    if(token!==sequence||context.active()!=='campaigns')return;
    if(!data.success)return fail(data.message);
    page=data.page;destinations=data.destinations||[];destinationsAvailable=data.destinationsAvailable!==false;
    const rows=data.items.map(item=>{
      const destination = destinations.find(action=>action.key===item.action_target);
      const actions = [
        destination?.label,
        Number(item.reward_enabled) ? `${Number(item.reward_amount)} Coin per claim` : '',
      ].filter(Boolean).map(action=>`<span>${safe(action)}</span>`).join('<br>');
      return `<tr><td><strong>${safe(item.title)}</strong><small>${Number(item.delivered_count)} inbox messages · ${Number(item.claim_count)} claims</small></td>
        <td>${item.audience==='verified'?'Verified accounts':'All accounts'}<small>${item.starts_at?safe(formatDate(item.starts_at)):'Starts when published'}${item.ends_at?' → '+safe(formatDate(item.ends_at)):''}</small></td>
        <td>${actions||copy('campaignNoAction')}</td><td>${badge(item)}</td>
        <td><button class="table-action" data-campaign="${item.id}">${context.can('campaigns.manage')?'Manage':'View'}</button></td></tr>`;
    }).join('');
    root.innerHTML=panel('Announcements','A live campaign appears on the dashboard and in Notifications. Scheduled campaigns become visible when their start time arrives.',
      table(['Announcement','Audience & schedule','Actions','Visibility',''],rows)+
      `<nav class="admin-pagination"><button class="btn btn-secondary" data-prev ${page<=1?'disabled':''}>Previous</button><span>Page ${page} of ${Math.max(1,Math.ceil(data.total/10))}</span><button class="btn btn-secondary" data-next ${page*10>=data.total?'disabled':''}>Next</button></nav>`,
      context.can('campaigns.manage')?'<button class="btn btn-primary" data-create-campaign>Create announcement</button>':'');
    root.querySelector('[data-create-campaign]')?.addEventListener('click',()=>edit());
    root.querySelectorAll('[data-campaign]').forEach(button=>button.onclick=()=>edit(data.items.find(item=>Number(item.id)===Number(button.dataset.campaign)),data.serverNow));
    root.querySelector('[data-prev]').onclick=()=>{page--;campaigns();};
    root.querySelector('[data-next]').onclick=()=>{page++;campaigns();};
    stamp();
  }

  function edit(item=null,serverNow=null){
    const c=item||{title:'',body:'',audience:'all',status:'draft',reward_amount:5,reward_limit:1,total_claim_limit:0,reward_enabled:0};
    const timezone='Malaysia time (MYT)';
    const current=serverNow?new Date(serverNow).toLocaleString('en-MY',{timeZone:'Asia/Kuala_Lumpur',dateStyle:'medium',timeStyle:'short'}):new Date().toLocaleString();
    const visibility=item?`<div class="campaign-visibility">${badge(item)}<p>${safe(item.visibility.reason)}</p><div class="campaign-delivery-stats">${[['Inbox messages',item.delivered_count],['Dismissed banners',item.dismissed_count],['People rewarded',item.recipients_rewarded]].map(([label,value])=>`<div><strong>${Number(value||0)}</strong><span>${label}</span></div>`).join('')}</div><p class="campaign-form-help">${Number(item.eligible_count)} currently eligible accounts · Checked at: ${safe(current)}</p></div>`:note('Create a draft, review the preview and publish when you are ready.');
    const body=visibility+
      `<div class="admin-form-grid">${field('Announcement title',`<input name="title" maxlength="180" minlength="3" value="${safe(c.title)}" required>`,true)}${field('Message',`<textarea name="body" rows="4" minlength="5" maxlength="5000" required>${safe(c.body)}</textarea>`,true)}${field('Audience',`<select name="audience"><option value="all">All accounts</option><option value="verified"${c.audience==='verified'?' selected':''}>Verified accounts</option></select>`)}</div>`+
      `<section class="campaign-form-section"><h3>Publication & timing</h3><p>Times use ${safe(timezone)}. A future start keeps the banner and inbox message hidden until that time.</p><div class="admin-form-grid">${item?field('Publication',`<select name="status">${(c.published_at?['active','paused','archived']:['draft','active','paused','archived']).map(value=>`<option value="${value}"${c.status===value?' selected':''}>${value==='active'?'Published':labels[value]}</option>`).join('')}</select>`):''}${field('Start',`<select name="startMode"><option value="immediate">When published</option><option value="scheduled"${c.starts_at?' selected':''}>At a scheduled time</option></select>`)}<div class="is-wide" data-start-date>${field('Start date and time',`<input name="startsAt" type="datetime-local" value="${local(c.starts_at)}">`,true)}</div>${field('End date and time (optional)',`<input name="endsAt" type="datetime-local" value="${local(c.ends_at)}"><small>Leave blank to keep the notice available.</small>`,true)}</div></section>`+
      `<section class="campaign-form-section"><h3>Optional Coin rewards</h3><p>Send a message on its own or let eligible users claim bonus Coin.</p><div class="admin-form-grid"><label class="permission-option is-wide"><input name="rewardEnabled" type="checkbox"${Number(c.reward_enabled)?' checked':''}><span><strong>Include a claim button</strong><small>Bonus Coin stays in the account until used.</small></span></label><div class="admin-form-grid is-wide" data-reward-fields>${field('Coin per claim',`<input name="rewardAmount" type="number" min="1" max="1000" value="${Number(c.reward_amount)}" required>`)}${field('Claims per account',`<input name="rewardLimit" type="number" min="1" max="100" value="${Number(c.reward_limit)}" required><small>1 means a one-time reward.</small>`)}${field('Total claim cap',`<input name="totalClaimLimit" type="number" min="0" max="1000000" value="${Number(c.total_claim_limit)}" required><small>0 means no campaign-wide cap. The cap counts claims.</small>`,true)}</div></div><p class="campaign-form-help">Updated reward values apply to later claims. Previously granted balances remain available.</p></section>`+
      `<section class="campaign-form-section"><h3>${copy('campaignDestination')}</h3><div class="admin-form-grid">${field(label('campaignAction'),`<select name="actionTarget"${destinationsAvailable?'':' disabled'}><option value="">${copy('campaignNoAction')}</option>${destinations.map(item=>`<option value="${safe(item.key)}"${c.action_target===item.key?' selected':''}>${safe(item.label)}</option>`).join('')}</select>`,true)}</div><p>${copy(destinationsAvailable?'campaignActionHelp':'campaignMigrationRequired')}</p></section>`+
      `<div class="campaign-preview" data-preview></div><label class="control-check campaign-publish-check" data-publish-review hidden><input name="confirmPublish" type="checkbox"> I reviewed the audience, timing, destination and reward limits.</label>
      <div class="admin-discard-warning" data-discard-warning hidden><p>${copy('unsavedChanges')}</p>
        <div class="admin-dialog-actions"><button type="button" class="btn btn-secondary" data-keep-editing>${copy('keepEditing')}</button>
        <button type="button" class="btn btn-danger" data-discard-changes>${copy('discardChanges')}</button></div></div>`;
    const modal=dialog(item?'Manage announcement':'Create announcement',body,async(form,close)=>{
      const data=Object.fromEntries(new FormData(form));
      data.rewardEnabled=form.elements.rewardEnabled.checked;
      for(const key of ['rewardAmount','rewardLimit','totalClaimLimit'])data[key]=Number(form.elements[key].value);
      data.startsAt=form.elements.startMode.value==='scheduled'?iso(form.elements.startsAt.value):null;
      data.actionTarget=form.elements.actionTarget.value||null;data.endsAt=iso(form.elements.endsAt.value);data.status=item?data.status:'draft';
      if(item)data.version=Number(item.version);
      if(data.status==='active'&&!form.elements.confirmPublish.checked)return toast('Review publication','Confirm the details before publishing.','warning');
      if(await submit(form,'/api/admin/campaigns'+(item?'/'+item.id:''),item?'PUT':'POST',data,item?'Announcement saved':'Draft created')){close();campaigns();}
    },item?'Save announcement':'Save draft');
    modal.classList.add('campaign-management-dialog');
    const form=modal.querySelector('form');
    function preview(){
      const reward=form.elements.rewardEnabled.checked;
      form.querySelector('[data-reward-fields]').hidden=!reward;
      form.querySelectorAll('[data-reward-fields] input').forEach(input=>input.disabled=!reward);
      const scheduled=form.elements.startMode.value==='scheduled';
      form.querySelector('[data-start-date]').hidden=!scheduled;
      form.elements.startsAt.disabled=!scheduled;form.elements.startsAt.required=scheduled;
      const publish=form.elements.status?.value==='active';
      form.querySelector('[data-publish-review]').hidden=!publish;form.elements.confirmPublish.required=publish;
      const destination = destinations.find(item=>item.key===form.elements.actionTarget.value);
      const timing = scheduled&&form.elements.startsAt.value
        ? 'Starts '+formatDate(iso(form.elements.startsAt.value))+'.' : 'Available when published.';
      const amount = Number(form.elements.rewardAmount.value);
      const rewardPreview = reward ? `<p class="campaign-reward">${amount} bonus Coin per claim</p><span class="btn btn-primary">Claim ${amount} Coin</span>` : '';
      const destinationPreview = destination ? `<span class="btn btn-${reward?'secondary':'primary'}">${safe(destination.label)}</span>` : '';
      const banner = window.ReGenCampaigns.banner({
        title:form.elements.title.value||'Your announcement title',
        body:form.elements.body.value||'Your message will appear here.',
      },{
        preview:true,mark:previewIcon('announcement','campaigns'),close:previewIcon('close','close'),
        arrow:previewIcon('arrowRight','arrowRight'),actions:rewardPreview+destinationPreview,
      });
      form.querySelector('[data-preview]').innerHTML=`<h3>Dashboard preview</h3>
        <div class="campaign-banner campaign-neutral">${banner}</div>
        <p class="campaign-form-help">${safe(timing)} Users may dismiss the banner and find the message in Notifications.</p>`;
    }
    form.addEventListener('input',preview);preview();
    if(!context.can('campaigns.manage')){modal.querySelector('[type=submit]').hidden=true;form.querySelectorAll('input,select,textarea').forEach(input=>input.disabled=true);modal.querySelector('[data-cancel]').textContent='Close';}
  }
  function previewIcon(shared, fallback) {
    return window.ReGenIcons?.icon(shared) ?? icon(fallback);
  }
  return {campaigns};
};
