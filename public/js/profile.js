document.addEventListener('DOMContentLoaded', async () => {
  const tx=(key,fallback,values={})=>Object.entries(values).reduce((text,[name,value])=>text.replace('{'+name+'}',()=>value),window.ReGenText?.get('profile.'+key,fallback)||fallback);
  const root = document.getElementById('settings-content');
  const toastRegion = document.getElementById('account-toast-region');
  const confirmDialog = document.getElementById('account-confirm');
  const confirmForm = document.getElementById('account-confirm-form');
  let pendingConfirmation = null;
  let sessionData = null;
  let sessionRevision = 0;
  let profileDirty=false;
  let refreshRevision=0;

  const safe = value => String(value ?? '').replace(/[&<>"']/g, character => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  }[character]));
  const label = key => ReGenText.get('profile.'+key);
  const dateTimeOptions = {timeZone:'Asia/Kuala_Lumpur',dateStyle:'medium'};
  const format = value => {
    const date = Api.parseDate(value);
    return date ? new Intl.DateTimeFormat(ReGenText.locale, {...dateTimeOptions,timeStyle:'short'}).format(date) : label('notRecorded');
  };
  const formatDate = value => {
    const date = Api.parseDate(value);
    return date ? new Intl.DateTimeFormat(ReGenText.locale, dateTimeOptions).format(date) : label('notRecorded');
  };

  function toast(title, message = '', type = 'success') {
    const element = document.createElement('article');
    element.className = `account-toast is-${type}`;
    element.innerHTML = `<span>${type === 'success' ? '✓' : '!'}</span><div><strong>${safe(title)}</strong>${message ? `<p>${safe(message)}</p>` : ''}</div><button type="button" aria-label="${tx("dismiss","Dismiss")}">×</button>`;
    const remove = () => element.remove();
    element.querySelector('button').addEventListener('click', remove);
    toastRegion.appendChild(element);
    window.setTimeout(remove, 5000);
  }

  function setBusy(button, busy, label = tx("saving","Saving")) {
    if (!button) return;
    if (busy) {
      button.dataset.label = button.textContent;
      button.textContent = label;
      button.disabled = true;
    } else {
      button.textContent = button.dataset.label || button.textContent;
      button.disabled = false;
    }
  }

  function openConfirmation({ title, message, submitLabel, onConfirm }) {
    pendingConfirmation = onConfirm;
    document.getElementById('account-confirm-title').textContent = title;
    document.getElementById('account-confirm-message').textContent = message;
    document.getElementById('account-confirm-submit').textContent = submitLabel;
    document.getElementById('account-confirm-submit').disabled = false;
    confirmDialog.showModal();
  }
  function closeConfirmation() {
    if (confirmDialog.open) confirmDialog.close();
    pendingConfirmation = null;
  }

  function feedback(id, message, error = false) {
    const element = document.getElementById(id);
    if (!element) return;
    element.textContent = message;
    element.classList.toggle('is-error', error);
  }

  const notificationSettings = document.createElement('section');
  notificationSettings.className = 'settings-card';
  notificationSettings.id = 'notification-settings';
  const notificationText = key => ReGenText.get('profile.notification' + key);
  notificationSettings.setAttribute('aria-labelledby', 'notification-title');
  notificationSettings.innerHTML = `<div class="settings-card-head"><div><h2 id="notification-title">${safe(ReGenText.get('nav.notifications'))}</h2>
    <p>${safe(notificationText('Summary'))}</p></div></div><div data-preferences-content></div>`;
  const notificationOptions = {
    in_app_enabled:'OnScreen', browser_enabled:'Browser',
    account_email:'Account', support_email:'Support',
    announcement_email:'Offers', security_email:'Security'
  };
  async function loadNotificationSettings() {
    const host = notificationSettings.querySelector('[data-preferences-content]');
    const result = await Api.getNotificationPreferences();
    if (!result.success) {
      host.innerHTML = `<p role="status">${safe(notificationText('LoadFailed'))}</p><button type="button" class="btn btn-secondary">${safe(ReGenText.get('common.retry'))}</button>`;
      host.querySelector('button').onclick = loadNotificationSettings;
      return;
    }
    host.innerHTML = `<form class="profile-notification-form" aria-describedby="notification-help">
      <div class="settings-grid">${Object.entries(notificationOptions).map(([key,label])=>`<label><input type="checkbox" name="${key}"${result.preferences[key]?' checked':''}> ${safe(notificationText(label))}</label>`).join('')}</div>
      <p id="notification-help">${safe(notificationText('BrowserHelp'))}</p>
      <div class="settings-actions"><span class="settings-feedback" role="status"></span><button type="submit" class="btn btn-primary">${safe(notificationText('Save'))}</button></div></form>`;
    const form = host.querySelector('form');
    const browser = form.elements.browser_enabled;
    const status = form.querySelector('[role=status]');
    browser.onchange = async () => {
      if (!browser.checked) return;
      if (!('Notification' in window)) {
        browser.checked = false;
        status.textContent = notificationText('Unsupported');
        return;
      }
      browser.disabled = true;
      try { browser.checked = (await Notification.requestPermission()) === 'granted'; }
      catch { browser.checked = false; }
      finally { browser.disabled = false; }
      status.textContent = browser.checked ? '' : notificationText('PermissionOff');
    };
    form.onsubmit = async event => {
      event.preventDefault();
      if (browser.disabled) return;
      const save = form.querySelector('[type=submit]');
      setBusy(save,true);
      const values = Object.fromEntries(Object.keys(notificationOptions).map(key=>[key,form.elements[key].checked]));
      const updated = await Api.saveNotificationPreferences(values);
      setBusy(save,false);
      status.textContent = notificationText(updated.success ? 'Saved' : 'SaveFailed');
      if (updated.success) window.dispatchEvent(new CustomEvent('regen:live-change',{detail:{topic:'notifications'}}));
    };
  }

  function render(data) {
    profileDirty=false;
    document.querySelector('.settings-aside a[href="#danger"]').hidden = !data.features?.selfDelete;
    const profile = data.profile || {};
    const initials = `${String(profile.first_name || '').charAt(0)}${String(profile.last_name || '').charAt(0)}`.toUpperCase() || 'U';
    root.innerHTML = `
      <section class="account-summary-card">
        <span class="account-summary-avatar" data-account-avatar>${safe(initials)}</span>
        <div class="account-summary-copy"><h2>${safe(profile.first_name)} ${safe(profile.last_name)}</h2><span>${safe(profile.email)}</span></div>
        <div class="account-summary-meta"><span class="settings-badge ${profile.email_verified_at ? 'is-success' : 'is-warning'}">${safe(label(profile.email_verified_at ? 'verified' : 'unverified'))}</span><small>${safe(label('memberSince').replace('{date}',()=>formatDate(profile.created_at)))}</small></div>
      </section>

      <section class="settings-card" id="details">
        <div class="settings-card-head"><div><h2>${safe(label('personalHeading'))}</h2><p>${safe(label('personalHint'))}</p></div></div>
        <form id="profile-form">
          <div class="settings-grid">
            <div class="settings-field"><label for="first-name">${safe(label('firstName'))}</label><input id="first-name" autocomplete="given-name" maxlength="100" value="${safe(profile.first_name)}" required></div>
            <div class="settings-field"><label for="last-name">${safe(label('lastName'))}</label><input id="last-name" autocomplete="family-name" maxlength="100" value="${safe(profile.last_name)}" required></div>
            <div class="settings-field"><label for="email">${safe(label('accountEmail'))}</label><input id="email" type="email" value="${safe(profile.email)}" aria-describedby="profile-email-hint" readonly><small id="profile-email-hint">${safe(label('accountEmailHint'))}</small></div>
            <div class="settings-field"><label for="phone">${safe(label('phoneLabel'))}</label><input id="phone" type="tel" inputmode="tel" maxlength="30" value="${safe(profile.phone)}" autocomplete="tel"></div>
            <div class="settings-field is-wide"><label for="address">${safe(label('addressLabel'))}</label><textarea id="address" autocomplete="street-address" maxlength="500">${safe(profile.address)}</textarea></div>
          </div>
          <div class="settings-actions"><span class="settings-feedback" id="profile-feedback" role="status"></span><button class="btn btn-primary" id="profile-save" type="submit">${safe(label('saveDetails'))}</button></div>
        </form>
        ${data.features?.emailChange && profile.has_password && !profile.google_linked ? `<details class="email-change"><summary>${tx("changeEmailSummary","Change account email")}</summary><p>${tx("changeEmailNote","Changing the email signs you out. The new address must be verified before the next sign-in.")}</p><form id="email-form"><div class="settings-grid"><div class="settings-field"><label for="new-email">${tx("newEmail","New email")}</label><input id="new-email" type="email" maxlength="200" autocomplete="email" required></div><div class="settings-field"><label for="email-password">${tx("currentPassword","Current password")}</label><input id="email-password" type="password" maxlength="128" autocomplete="current-password" required></div></div><div class="settings-actions"><span class="settings-feedback" id="email-feedback"></span><button class="btn btn-secondary" id="email-save" type="submit">${tx("changeEmail","Change email")}</button></div></form></details>` : ''}
      </section>

      <section class="settings-card" id="sign-in">
        <div class="settings-card-head"><h2>${safe(label('signIn'))}</h2></div>
        <div class="identity-list">
          <div class="identity-row"><span class="identity-mark" aria-hidden="true">G</span><div class="identity-copy"><strong>Google</strong><span>${profile.google_linked ? tx("googleConnected","Connected to your account") : tx("googleConnect","Connect your Google account")}</span></div>${profile.google_linked ? `<span class="settings-badge">${tx("linked","Linked")}</span>` : `<div id="google-link-slot" class="identity-action"><span class="settings-muted">${data.google?.enabled ? tx("googleLoading","Loading secure sign-in…") : tx("googleOff","Google sign-in is unavailable.")}</span></div>`}</div>
          <div class="identity-row"><span class="identity-mark">••</span><div class="identity-copy"><strong>${tx("password","Password")}</strong><span>${profile.has_password ? tx("passwordReady","Ready when you need it") : tx("passwordAddWay","Add another way to sign in")}</span></div><span class="settings-badge ${profile.has_password ? '' : 'is-warning'}">${profile.has_password ? tx("enabled","Enabled") : tx("notSet","Not set")}</span></div>
        </div>
        <details class="password-details"><summary>${profile.has_password ? tx("changePassword","Change password") : tx("addPasswordSummary","Add a password")}<span aria-hidden="true">+</span></summary><form id="password-form" class="password-settings-form">
          <div class="settings-grid">
            ${profile.has_password ? `<div class="settings-field is-wide"><label for="current-password">${tx("currentPassword","Current password")}</label><input id="current-password" type="password" maxlength="128" autocomplete="current-password" required></div>` : ''}
            <div class="settings-field"><label for="new-password">${tx("newPassword","New password")}</label><input id="new-password" type="password" minlength="10" maxlength="128" autocomplete="new-password" required><small>${tx("passwordRule","Use at least 10 characters.")}</small></div>
            <div class="settings-field"><label for="confirm-password">${tx("confirmNewPassword","Confirm new password")}</label><input id="confirm-password" type="password" minlength="10" maxlength="128" autocomplete="new-password" required></div>
          </div>
          <div class="settings-actions"><span class="settings-feedback" id="password-feedback"></span><button class="btn btn-secondary" id="password-save" type="submit">${profile.has_password ? tx("updatePassword","Update password") : tx("addPassword","Add password")}</button></div>
        </form></details>
      </section>

      <section class="settings-card" id="devices" aria-labelledby="device-history-title">
        <div class="settings-card-head"><div><h2 id="device-history-title" tabindex="-1">${safe(label('devices'))}</h2><p>${safe(label('devicesHint'))}</p></div><span class="settings-badge" id="active-session-count"></span></div>
        <div id="session-records"></div>
        <div class="session-tools"><button type="button" class="session-clear" id="clear-session-history">${tx("clearHistory","Clear history")}</button><nav class="session-pagination" id="session-pagination" aria-label="${tx("historyPages","Device history pages")}"></nav></div>
        <p class="session-feedback" id="session-feedback" role="status" aria-live="polite"></p>
      </section>
      ${data.features?.selfDelete ? `<section class="settings-card danger-card" id="danger"><div class="settings-card-head"><h2>${safe(label('delete'))}</h2></div><div class="danger-warning"><strong>${tx("dataRemoved","Data removed")}</strong><span>${tx("dataRemovedList","Profile details, resume content, uploaded photo, linked identity, AI usage records and device sessions.")}</span></div><form id="delete-form"><div class="settings-grid"><div class="settings-field"><label for="delete-confirm">${tx("typeDelete","Type DELETE")}</label><input id="delete-confirm" autocomplete="off" required></div>${profile.has_password ? `<div class="settings-field"><label for="delete-password">${tx("currentPassword","Current password")}</label><input id="delete-password" type="password" autocomplete="current-password" required></div>` : ''}</div><div class="settings-actions"><span class="settings-feedback" id="delete-feedback" role="status"></span><button class="btn btn-danger" type="submit">${safe(label('delete'))}</button></div></form></section>` : ''}`;
    root.querySelector('#devices').after(notificationSettings);
    renderSessions(data);
    bind(data);
  }

  function bind(data) {
    document.getElementById('profile-form')?.addEventListener('submit', async event => {
      event.preventDefault();
      const button = document.getElementById('profile-save');
      const revision = refreshRevision;
      setBusy(button, true);
      const result = await Api.updateProfile({ firstName: document.getElementById('first-name').value, lastName: document.getElementById('last-name').value, phone: document.getElementById('phone').value, address: document.getElementById('address').value });
      setBusy(button, false);
      feedback('profile-feedback', result.success ? label('detailsSaved') : result.message || label('detailsFailed'), !result.success);
      if (result.success && revision === refreshRevision) {
        profileDirty = false;
        const saved = result.profile;
        if (saved) root.querySelector('.account-summary-copy h2').textContent = [saved.first_name,saved.last_name].filter(Boolean).join(' ');
      }
    });

    document.getElementById('email-form')?.addEventListener('submit', async event => {
      event.preventDefault();
      const button = document.getElementById('email-save');
      setBusy(button, true, tx("sending","Sending"));
      const result = await Api.changeEmail({ email: document.getElementById('new-email').value, password: document.getElementById('email-password').value });
      setBusy(button, false);
      feedback('email-feedback', result.message || (result.success ? tx("verificationSent","Verification sent.") : tx("emailFailed","Could not change email.")), !result.success);
      if (result.signedOut) window.location.replace('/verify-email?email_changed=1');
    });

    document.getElementById('password-form')?.addEventListener('submit', async event => {
      event.preventDefault();
      const form = event.currentTarget;
      const button = document.getElementById('password-save');
      setBusy(button, true, tx("updating","Updating"));
      const result = await Api.changePassword({ currentPassword: document.getElementById('current-password')?.value || '', newPassword: document.getElementById('new-password').value, confirmPassword: document.getElementById('confirm-password').value });
      setBusy(button, false);
      feedback('password-feedback', result.success ? tx("updated","Updated") : result.message || tx("updateFailed","Could not update."), !result.success);
      if (result.success) {
        form.reset();
        toast(tx("passwordUpdated","Password updated"), tx("passwordUpdatedNote","Use the new password at your next sign-in."));
      }
    });

    document.getElementById('devices').addEventListener('click', event => {
      const pager = event.target.closest('[data-session-page]');
      if (pager && !pager.disabled) { loadSessions(Number(pager.dataset.sessionPage)); return; }
      const button = event.target.closest('.session-revoke');
      if (!button) return;
      const current = button.dataset.current === '1';
      openConfirmation({
        title: current ? tx("signOutDevice","Sign out this device?") : tx("signOutSession","Sign out this session?"),
        message: current ? tx("signOutDeviceNote","You will return to the sign-in page.") : tx("signOutSessionNote","This device will need to sign in again."),
        submitLabel: tx("signOut","Sign out"),
        onConfirm: async () => {
          const result = await Api.revokeSession(button.dataset.id);
          if (!result.success) throw new Error(result.message || tx("signOutFailed","Could not sign out this session."));
          if (result.signedOut) return window.location.replace('/login');
          await loadSessions(sessionData.pagination.page);
          toast(tx("sessionSignedOut","Session signed out"));
        },
      });
    });
    document.getElementById('clear-session-history').addEventListener('click', () => openConfirmation({
      title: tx("clearHistoryTitle","Clear device history?"),
      message: tx("clearHistoryNote","Removes signed-out and expired entries from this list. Active devices stay signed in."),
      submitLabel: tx("clearHistory","Clear history"),
      onConfirm: async () => {
        const result = await Api.clearSessionHistory();
        if (!result.success) throw new Error(result.message || tx("clearHistoryFailed","Could not clear history."));
        renderSessions(result);
        toast(tx("historyCleared","History cleared"));
      },
    }));

    document.getElementById('delete-form')?.addEventListener('submit', event => {
      event.preventDefault();
      if (document.getElementById('delete-confirm').value !== 'DELETE') {
        return feedback('delete-feedback', tx("typeDeleteExactly","Type DELETE exactly to continue."), true);
      }
      openConfirmation({
        title: tx("deleteTitle","Delete this account?"),
        message: tx("deleteNote","This permanently removes the account and its associated data. This action cannot be reversed."),
        submitLabel: label('delete'),
        onConfirm: async () => {
          const result = await Api.deleteAccount({ confirmation: document.getElementById('delete-confirm').value, password: document.getElementById('delete-password')?.value || '' });
          if (!result.success) throw new Error(result.message || tx("deleteFailed","The account could not be deleted."));
          window.location.replace('/login?deleted=1');
        },
      });
    });

    if (!data.profile.google_linked && data.google?.enabled) loadGoogle(data.google);
  }

  let googleResize = null;
  let googleAppearance = null;
  function loadGoogle(config) {
    const slot = document.getElementById('google-link-slot');
    if (!slot) return;
    const render = () => {
      if (!window.google?.accounts?.id || !slot.isConnected) return;
      const width = Math.max(200, Math.min(400, Math.floor(slot.getBoundingClientRect().width)));
      const theme = document.documentElement.dataset.theme === 'dark' ? 'outline_dark' : 'outline';
      const stamp = width + ':' + theme;
      if (slot.dataset.rendered === stamp) return;
      slot.dataset.rendered = stamp;
      slot.replaceChildren();
      google.accounts.id.renderButton(slot, {type:'standard',theme,size:'large',shape:'pill',text:'continue_with',width});
    };
    const initialize = () => {
      if (!window.google?.accounts?.id) { slot.textContent = tx("googleReload","Google sign-in is unavailable. Try reloading."); return; }
      google.accounts.id.initialize({client_id:config.clientId,login_uri:config.loginUri,ux_mode:'redirect',auto_select:false});
      googleResize?.disconnect();
      if (googleAppearance) window.removeEventListener('regen:appearance',googleAppearance);
      render();
      googleResize = new ResizeObserver(render);googleResize.observe(slot);
      googleAppearance = render;window.addEventListener('regen:appearance',render);
    };
    if (window.google?.accounts?.id) { initialize(); return; }
    const script = document.createElement('script');
    script.src = 'https://accounts.google.com/gsi/client';script.async = true;
    script.onload = initialize;
    script.onerror = () => { slot.textContent = tx("googleReload","Google sign-in is unavailable. Try reloading."); };
    document.head.appendChild(script);
  }

  function renderSessions(data) {
    sessionData = data;
    const sessions = data.sessions || [];
    const pagination = data.pagination || {page:1,pages:1,total:sessions.length};
    document.getElementById('active-session-count').textContent = tx("activeCount","{count} active",{count:data.activeSessionCount || 0});
    document.getElementById('session-records').innerHTML = sessions.length ? '<div class="device-list">' + sessions.map(session => {
      const active = session.state === 'active';
      const state = session.current ? tx("thisDevice","This device") : active ? tx("signedIn","Signed in") : session.state === 'expired' ? tx("sessionExpired","Expired") : tx("signedOut","Signed out");
      return '<article class="device-row"><span class="device-mark" aria-hidden="true">' + ReGenIcons.icon(/mobile|Android/.test(session.device_label) ? 'personal' : 'template') + '</span><div class="device-copy"><strong>' + safe(session.device_label) + '</strong><span>' + safe(session.browser_label) + '</span><time>' + safe(format(session.last_seen_at)) + '</time><span class="device-state' + (active ? ' is-active' : '') + '">' + state + '</span></div>' + (active ? '<button type="button" class="btn btn-secondary btn-small session-revoke" data-id="' + Number(session.id) + '" data-current="' + (session.current ? '1' : '0') + '">' + tx("signOut","Sign out") + '</button>' : '') + '</article>';
    }).join('') + '</div>' : `<p class="settings-muted">${tx("noHistory","No device history.")}</p>`;
    document.getElementById('clear-session-history').disabled = !data.historyCount;
    document.getElementById('session-pagination').innerHTML = '<button type="button" data-session-page="' + (pagination.page - 1) + '" aria-label="' + tx("previousPage","Previous device page") + '" ' + (pagination.page <= 1 ? 'disabled' : '') + '>‹</button><span>' + tx("pageOf","Page {page} of {pages}",{page:pagination.page,pages:pagination.pages}) + '</span><button type="button" data-session-page="' + (pagination.page + 1) + '" aria-label="' + tx("nextPage","Next device page") + '" ' + (pagination.page >= pagination.pages ? 'disabled' : '') + '>›</button>';
    document.getElementById('session-feedback').textContent = pagination.total === 1 ? tx("sessionOne","{count} recorded session",{count:pagination.total}) : tx("sessionMany","{count} recorded sessions",{count:pagination.total});
  }
  async function loadSessions(page) {
    const revision = ++sessionRevision;
    const records = document.getElementById('session-records');
    records.setAttribute('aria-busy','true');
    document.querySelectorAll('[data-session-page]').forEach(button => { button.disabled = true; });
    const result = await Api.getSessions(page);
    if (revision !== sessionRevision) return;
    records.setAttribute('aria-busy','false');
    if (!result.success) {
      renderSessions(sessionData);
      document.getElementById('session-feedback').textContent = result.message || tx("historyFailed","Could not load device history. Try again.");
      return;
    }
    renderSessions(result);
  }

  confirmForm.addEventListener('submit', async event => {
    event.preventDefault();
    if (typeof pendingConfirmation !== 'function') return closeConfirmation();
    const action = pendingConfirmation;
    const button = document.getElementById('account-confirm-submit');
    setBusy(button, true, tx("working","Working"));
    try {
      await action();
      closeConfirmation();
    } catch (error) {
      toast(tx("notCompleted","Action not completed"), error.message || tx("tryAgain","Try again."), 'error');
    } finally {
      setBusy(button, false);
    }
  });
  document.getElementById('account-confirm-close').addEventListener('click', closeConfirmation);
  document.getElementById('account-confirm-cancel').addEventListener('click', closeConfirmation);
  confirmDialog.addEventListener('cancel', event => { event.preventDefault(); closeConfirmation(); });
  confirmDialog.addEventListener('click', event => { if (event.target === confirmDialog) closeConfirmation(); });

  async function loadAccount() {
    root.setAttribute('aria-busy','true');
    const result = await Api.getProfile();
    root.setAttribute('aria-busy','false');
    if (!result.success) {
      root.innerHTML = `<section class="settings-card"><h2>${safe(label('unavailable'))}</h2><p class="settings-muted" role="status">${safe(result.message || label('retryLoad'))}</p>
        ${result.status===401 ? `<a class="btn btn-primary" href="/login">${safe(ReGenText.get('common.signIn'))}</a>`
          : `<button class="btn btn-secondary" type="button" id="profile-retry">${safe(ReGenText.get('common.retry'))}</button>`}</section>`;
      root.querySelector('#profile-retry')?.addEventListener('click',event=>{event.currentTarget.disabled=true;void loadAccount();});
      return;
    }
    render(result);
    loadNotificationSettings();
    const section = [...root.querySelectorAll('section[id]')].find(item=>location.hash==='#'+item.id);
    section?.scrollIntoView({block:'start'});
    ZeekeAccountMenu.setPhoto(result.avatarUrl || '');
  }
  const edit = () => {profileDirty=true;refreshRevision++;};
  root.addEventListener('input',edit);
  root.addEventListener('change',edit);
  window.addEventListener('regen:before-mochi-navigation',event=>{
    if (profileDirty) event.preventDefault();
  });
  let profileRefresh;
  const reviewing = () => profileDirty || confirmDialog.open || root.contains(document.activeElement);
  const liveProfile = event => {
    if ((event.detail?.topic && event.detail.topic !== 'profile') || !root.querySelector('#profile-form')) return;
    clearTimeout(profileRefresh);
    profileRefresh = setTimeout(async()=>{
      if (reviewing()) return;
      const revision = ++refreshRevision;
      const result = await Api.getProfile();
      if (result.success && revision === refreshRevision && !reviewing()) render(result);
    },180);
  };
  window.addEventListener('regen:live-change',liveProfile);window.addEventListener('regen:reconcile',liveProfile);window.addEventListener('pagehide',()=>clearTimeout(profileRefresh));
  await loadAccount();
});
