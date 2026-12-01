window.ReGenAdminModules = context => {
  const {root, api, safe, status, formatDate, toast, stamp, fail, openConfirmation} = context;
  let generation = 0;
  const number = value => Number(value || 0).toLocaleString();
  const bytes = value => value == null ? 'Unavailable' : new Intl.NumberFormat('en', {maximumFractionDigits:1}).format(Number(value)/1024/1024) + ' MB';
  const field = (label, input, wide = false) => `<label class="admin-field${wide?' is-wide':''}">${label}${input}</label>`;
  const note = text => `<div class="admin-note">${text}</div>`;
  const empty = (title, text) => `<div class="control-empty"><span aria-hidden="true">◇</span><h3>${title}</h3><p>${text}</p></div>`;
  const panel = (title, description, body, actions = '') => `<section class="admin-panel"><div class="panel-title"><div><h2>${title}</h2><p>${description}</p></div>${actions}</div>${body}</section>`;
  const metric = (label, value, caption) => `<article class="metric-card"><p>${label}</p><strong>${safe(value)}</strong><span>${caption}</span></article>`;
  const table = (headers, rows, message = 'No records yet.') => `<div class="admin-table-wrap"><table class="admin-table"><thead><tr>${headers.map(h=>`<th scope="col">${h}</th>`).join('')}</tr></thead><tbody>${rows || `<tr><td colspan="${headers.length}">${message}</td></tr>`}</tbody></table></div>`;
  const checked = bool => bool ? ' checked' : '';
  const options = (items, selected) => items.map(item => `<option value="${safe(item)}"${item===selected?' selected':''}>${safe(item.replaceAll('_',' '))}</option>`).join('');
  async function load(view, url) {
    const token=++generation;
    const response=await api(url);
    if (token!==generation || context.active()!==view) return null;
    if (!response.success) { fail(response.message); return null; }
    stamp(); return response;
  }
  async function submit(form, url, method, body, success, after) {
    const button=form.querySelector('[type="submit"]');
    if (button?.disabled) return;
    const original=button?.textContent;
    const feedback=form.querySelector('[data-admin-error]');
    if (feedback) feedback.textContent='';
    if(button){button.disabled=true;button.textContent='Saving…';}
    const response=await api(url,{method,body:JSON.stringify(body)});
    if(button){button.disabled=false;button.textContent=original;}
    if(!response.success){
      if (feedback) feedback.textContent=response.message||'Try again.';
      else toast('Could not save',response.message||'Try again.','error',7000);
      return false;
    }
    toast(success,response.message||'Changes saved.');
    if(after)await after(response); return true;
  }
  let dialogId=0;
  function dialog(title, body, onSubmit, submitLabel = 'Save changes') {
    const element=document.createElement('dialog'); element.className='control-dialog';
    const headingId='admin-dialog-title-'+(++dialogId);
    const opener=document.activeElement;
    element.innerHTML=`<form method="post"><header><h2 id="${headingId}" tabindex="-1">${safe(title)}</h2><button class="dialog-close" type="button" aria-label="${safe(ReGenText.get('common.close'))}">×</button></header><div class="control-dialog-body">${body}</div><footer><p class="admin-modal-message" data-admin-error role="alert"></p><div class="admin-dialog-actions"><button type="button" class="btn btn-secondary" data-cancel>Cancel</button><button class="btn btn-primary" type="submit">${safe(submitLabel)}</button></div></footer></form>`;
    element.setAttribute('aria-labelledby',headingId); document.body.append(element);
    const form=element.querySelector('form');
    const close=()=>element.close();
    let submitting=false, lastEdited=null;
    function requestClose(){
      if (submitting) return;
      if (!lastEdited || !element.classList.contains('campaign-management-dialog')) {
        close(); return;
      }
      const warning=form.querySelector('[data-discard-warning]');
      warning.hidden=false;
      warning.querySelector('[data-keep-editing]').focus();
    }
    element.querySelector('.dialog-close').onclick=requestClose;
    element.querySelector('[data-cancel]').onclick=requestClose;
    element.addEventListener('cancel',event=>{event.preventDefault();requestClose();});
    element.addEventListener('close',()=>{
      element.remove();
      if (opener?.isConnected) opener.focus({preventScroll:true});
    },{once:true});
    form.addEventListener('input',event=>{lastEdited=event.target;});
    form.querySelector('[data-keep-editing]')?.addEventListener('click',event=>{
      event.currentTarget.closest('[data-discard-warning]').hidden=true;
      (lastEdited || form.querySelector('[data-cancel]')).focus();
    });
    form.querySelector('[data-discard-changes]')?.addEventListener('click',close);
    form.addEventListener('submit',async event=>{
      event.preventDefault();
      if (submitting || form.querySelector('[type="submit"]').hidden || !form.reportValidity()) return;
      submitting=true;
      try { await onSubmit(form,close); } finally { submitting=false; }
    });
    element.showModal();
    element.querySelector('h2').focus({preventScroll:true});
    return element;
  }

  async function analytics() {
    const data=await load('analytics','/api/admin/analytics'); if(!data)return;
    const dayMap=new Map(data.days.map(day=>[day.day,day]));
    const registrationMap=new Map(data.registrations.map(day=>[day.day,Number(day.count)]));
    const days=Array.from({length:30},(_,index)=>{const date=new Date();date.setUTCDate(date.getUTCDate()-29+index);const key=date.toISOString().slice(0,10);return {day:key,page_views:0,visitors:0,...dayMap.get(key)};});
    const max=Math.max(1,...days.map(d=>Number(d.page_views)));
    const registrations=data.registrations.reduce((sum,d)=>sum+Number(d.count),0);
    root.innerHTML=`<div class="metric-grid">${metric('Landing page views',number(data.totals.views),'Last 30 UTC calendar days')}${metric('Daily visitor estimates',number(data.totals.dailyVisitors),'Sum of each day’s distinct network and browser estimates')}${metric('Registrations',number(registrations),'New accounts in the same period')}</div>`+
      panel('Landing traffic','Daily views and estimated visitors. Focus a point to inspect its value.',window.ReGenAdminCharts.line(days,[{key:'page_views',name:'Page views'},{key:'visitors',name:'Visitor estimates'}],'Landing traffic over 30 days'))+
      note('Counts begin when this update is installed. Known bots and HEAD requests are excluded. Visitor estimates use a daily rotating keyed hash; no tracking cookie or raw network address is stored. Repeat visits across different days count again. Offline cached landing views are not counted.')+
      panel('Daily breakdown','All dates are UTC.',table(['Date','Page views','Visitor estimates','Registrations'],[...days].reverse().map(d=>`<tr><td>${safe(d.day)}</td><td>${number(d.page_views)}</td><td>${number(d.visitors)}</td><td>${number(registrationMap.get(d.day))}</td></tr>`).join('')));
  }

  async function security() {
    const data=await load('security','/api/admin/security');if(!data)return;
    root.innerHTML=`<div class="metric-grid">${metric('Recorded security events',number(data.counts.reduce((n,r)=>n+Number(r.count),0)),'Last 24 hours')}${metric('Temporary network blocks',number(data.blocks.length),'Currently active')}${metric('Monitoring scope','Application','Authentication, request guards and permissions')}</div>`+
      note('This monitor reports events detected by Kerjayaku. Infrastructure firewall events, operating-system threats, antivirus state and DDoS telemetry require your hosting provider’s monitoring. A network identity can represent several people on a shared connection.')+
      panel('Active restrictions','Temporary network blocks expire automatically.',table(['Network','Reason','Expires',''],data.blocks.map(b=>`<tr><td>${safe(b.label)}</td><td>${safe(b.reason)}</td><td>${safe(formatDate(b.expires_at))}</td><td><button class="table-action" data-unblock="${b.identity_hash}">Remove block</button></td></tr>`).join('')))+
      panel('Security events','Recent sign-in failures, rejected requests and denied administrator actions.',table(['Time','Event','Actor','Network identity',''],data.events.map(e=>`<tr><td>${safe(formatDate(e.created_at))}</td><td>${safe(e.event_type)}</td><td>${safe(e.actor_type)} ${e.actor_id?'#'+Number(e.actor_id):''}</td><td><code>${safe(e.ip_hash.slice(0,12))}</code><small>${safe(e.user_agent)}</small></td><td><button class="table-action" data-block="${e.ip_hash}">Restrict network</button></td></tr>`).join('')));
    insights.mountIncidents(data.incidents || []);
    root.querySelectorAll('[data-unblock]').forEach(button=>button.onclick=()=>openConfirmation({title:'Remove this restriction?',message:'Requests from this network will be permitted again.',submitLabel:'Remove restriction',type:'standard',onConfirm:async()=>{const result=await api('/api/admin/security/blocks/'+button.dataset.unblock,{method:'DELETE',body:'{}'});if(!result.success)throw new Error(result.message);security();}}));
    root.querySelectorAll('[data-block]').forEach(button=>button.onclick=()=>dialog('Restrict a network',note('This may affect multiple people using the same network. Your current network cannot be blocked.')+`<div class="admin-form-grid">${field('Reason','<input name="reason" maxlength="300" required>',true)}${field('Duration (hours)','<input name="hours" type="number" min="1" max="168" value="1" required>',true)}</div>`,async(form,close)=>{if(await submit(form,'/api/admin/security/blocks','POST',{identityHash:button.dataset.block,reason:form.elements.reason.value,hours:Number(form.elements.hours.value)},'Network restricted')){close();security();}},'Apply restriction'));
  }

  async function health() {
    const data=await load('health','/api/admin/operations/health');if(!data)return;const h=data.health;
    root.innerHTML=`<div class="control-health-banner"><span class="health-light"></span><div><strong>Application responding</strong><p>Live checks completed ${safe(formatDate(h.checkedAt))}</p></div><button class="btn btn-secondary" id="health-refresh">Refresh status</button></div><div class="metric-grid">${metric('Database latency',h.database.latencyMs+' ms','Measured from this application request')}${metric('Available disk space',bytes(h.storage.freeBytes),'Filesystem containing application storage')}${metric('Open support requests',number(h.counts.openTickets),'Open, in progress or waiting for the user')}</div>`+
      `<div class="admin-panel-grid">${panel('Runtime','Observed application process values.',`<dl class="control-facts"><div><dt>PHP runtime</dt><dd>${safe(h.runtime.php)}</dd></div><div><dt>Request memory</dt><dd>${bytes(h.runtime.memoryBytes)}</dd></div><div><dt>Peak request memory</dt><dd>${bytes(h.runtime.peakMemoryBytes)}</dd></div><div><dt>PHP memory limit</dt><dd>${safe(h.runtime.memoryLimit)}</dd></div><div><dt>Host load average</dt><dd>${h.runtime.loadAverage?h.runtime.loadAverage.map(v=>Number(v).toFixed(2)).join(' / '):'Not exposed by this host'}</dd></div></dl>`)}${panel('Data and delivery','Current service totals.',`<dl class="control-facts"><div><dt>Database size</dt><dd>${bytes(h.database.bytes)}</dd></div><div><dt>Storage writable</dt><dd>${h.storage.writable?'Yes':'No'}</dd></div><div><dt>Emails awaiting processing</dt><dd>${number(h.counts.pendingMail)}</dd></div><div><dt>Email exceptions</dt><dd>${number(h.counts.failedMail)}</dd></div><div><dt>Recovery points</dt><dd>${number(h.counts.recoveryPoints)}</dd></div><div><dt>Mail worker last run</dt><dd>${h.mail?safe(formatDate(h.mail.updated_at)):'No completed run'}</dd></div></dl>`)}</div>`+note('This status screen reports live application checks. CPU utilisation, historical uptime, hardware health and host-level incidents are available through the hosting provider.');
    if (h.schema && h.payments) {
      const missing = h.schema.missing.concat(h.payments.missing);
      root.insertAdjacentHTML('beforeend', panel('Schema and payments', 'Read-only checks of this installation.',
        `<dl class="control-facts"><div><dt>Application schema</dt><dd>${h.schema.ready ? 'Ready' : 'Needs attention'}</dd></div><div><dt>Payment schema</dt><dd>${h.payments.schemaReady ? 'Ready' : 'Needs attention'}</dd></div><div><dt>HitPay configuration</dt><dd>${h.payments.configured === null ? 'Managed on the candidate deployment' : h.payments.configured ? safe(h.payments.mode) : 'Unavailable'}</dd></div><div><dt>Provider and callback</dt><dd>Awaiting environment verification</dd></div></dl>` +
        (missing.length ? `<details><summary>Missing schema requirements</summary><ul>${missing.map(item => `<li>${safe(item)}</li>`).join('')}</ul></details>` : '')));
    }
    root.querySelector('#health-refresh').onclick=health;
  }

  async function recovery() {
    const data=await load('recovery','/api/admin/recovery');if(!data)return;
    root.innerHTML=note('Recovery points contain saved resumes and cover letters. A safety copy is made before restoration. Account deletion removes its recovery points. These points share the application database; configure separate hosting backups for disaster recovery.')+
      panel('History policy','Capture limits apply to new recovery points. The scheduled worker removes expired points; expired points cannot be restored.',`<form method="post" id="recovery-policy"><div class="admin-form-grid"><label class="control-check"><input name="autoEnabled" type="checkbox"${checked(data.policy.autoEnabled)}> Automatic document history</label>${field('Points per account (2–50)',`<input name="maxPoints" type="number" min="2" max="50" value="${Number(data.policy.maxPoints)}" required>`)}${field('Capture interval (minutes)',`<input name="intervalMinutes" type="number" min="5" max="1440" value="${Number(data.policy.intervalMinutes)}" required>`)}${field('Retention (days)',`<input name="retentionDays" type="number" min="1" max="365" value="${Number(data.policy.retentionDays)}" required>`)}</div><div class="settings-save"><button class="btn btn-secondary" type="submit">Save history policy</button></div></form>`)+
      panel('Create a recovery point','Use the user account ID shown in account management.',`<form method="post" id="recovery-create"><div class="admin-form-grid">${field('User ID','<input name="userId" type="number" min="1" required>')}${field('Label','<input name="label" maxlength="180" value="Before maintenance" required>')}</div><div class="settings-save"><button class="btn btn-primary" type="submit">Create recovery point</button></div></form>`)+
      panel('Document history','Review the contents before restoring. Newer cover letters are retained.',table(['Recovery point','Account','Created','Size','Last restored',''],data.items.map(s=>`<tr><td><strong>#${s.id} ${safe(s.label)}</strong></td><td>${safe(s.email)}<small>User #${s.user_id}</small></td><td>${safe(formatDate(s.created_at))}</td><td>${bytes(s.bytes)}</td><td>${s.restored_at?safe(formatDate(s.restored_at)):'Never'}</td><td><button class="table-action" data-inspect="${s.id}">Review restore</button></td></tr>`).join('')));
    root.querySelector('#recovery-create').onsubmit=event=>{event.preventDefault();const form=event.currentTarget;submit(form,'/api/admin/recovery','POST',{userId:Number(form.elements.userId.value),label:form.elements.label.value},'Recovery point created',recovery);};
    root.querySelector('#recovery-policy').onsubmit=event=>{event.preventDefault();const form=event.currentTarget;submit(form,'/api/admin/recovery/policy','PUT',{autoEnabled:form.elements.autoEnabled.checked,maxPoints:Number(form.elements.maxPoints.value),intervalMinutes:Number(form.elements.intervalMinutes.value),retentionDays:Number(form.elements.retentionDays.value)},'Recovery policy saved');};
    root.querySelectorAll('[data-inspect]').forEach(button=>button.onclick=async()=>{
      const result=await api('/api/admin/recovery/'+button.dataset.inspect);if(!result.success)return toast('Cannot inspect',result.message,'error');const s=result.item;
      const summary = note(`User #${Number(s.userId)} · ${safe(formatDate(s.createdAt))}<br>Resumes: ${safe(s.resumeTitles.join(', ') || 'None')}<br>Cover letters: ${Number(s.letterCount)}`);
      if (!context.can('recovery.manage')) {
        dialog('Recovery point #' + Number(s.id), summary, (_form, close) => close(), 'Done');
        return;
      }
      const phrase = 'RESTORE ' + Number(s.id);
      const confirmation = field('Type ' + phrase, `<input name="confirmation" pattern="${phrase}" autocomplete="off" required>`, true);
      const password = field('Administrator password', '<input type="password" name="password" autocomplete="current-password" maxlength="128" required>', true);
      dialog('Restore recovery point #' + Number(s.id), summary +
        note('Current documents will be backed up before restoration.') + `<div class="admin-form-grid">${confirmation}${password}</div>`,
        async (form, close) => {
          if (await submit(form, `/api/admin/recovery/${Number(s.id)}/restore`, 'POST', Object.fromEntries(new FormData(form)), 'Documents restored')) {
            close();
            if (context.active() === 'recovery') recovery();
          }
        }, 'Restore documents');
    });
  }

  const adminText = key => ReGenText.get('admin.'+key);
  const adminCopy = key => safe(adminText(key));

  const insights=window.ReGenAdminInsights({...context,dialog,submit,panel,table,field,note,metric});
  return {userPackages:(panel,user)=>window.ReGenAdminUserPackages({...context,api,safe,dialog,submit,field})(panel,user),views:{...window.ReGenAdminCommerce({...context,dialog,submit,panel,table,field,note}),analytics,security,health,recovery,...insights.views,...window.ReGenAdminMaintenance({...context,field,note})},permissions:insights.permissions,emailSettings:insights.emailSettings};
};
