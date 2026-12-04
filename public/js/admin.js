document.addEventListener('DOMContentLoaded', async () => {
  let csrf = '';
  try { csrf = sessionStorage.getItem('regen_admin_csrf') || ''; } catch {}
  let currentAdmin = null;
  let activeView = 'overview';
  let pendingInitialView = null;
  let confirmAction = null;
  let allowedModules = [];
  let capabilities = [];
  let latestAlertId = null;
  let viewGeneration = 0;
  let access = null;
  let shellUI = null;
  const pendingReads = new Map();

  const root = document.getElementById('admin-view');
  const confirmDialog = document.getElementById('admin-confirm');
  const confirmForm = document.getElementById('admin-confirm-form');
  const toastRegion = document.getElementById('admin-toast-region');
  const sidebar = document.getElementById('admin-sidebar');
  const mobileScrim = document.getElementById('admin-mobile-scrim');

  const safe = value => String(value ?? '').replace(/[&<>"']/g, character => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  }[character]));
  const formatDate = value => value
    ? new Intl.DateTimeFormat(ReGenText.locale, { timeZone:'Asia/Kuala_Lumpur', dateStyle: 'medium', timeStyle: 'short' }).format(new Date(/^\d{4}-\d{2}-\d{2} /.test(value) ? value.replace(' ', 'T') + 'Z' : value))
    : 'Not recorded';
  const iconPaths = {
    close: '<path d="m6 6 12 12M18 6 6 18"/>',
    arrowRight: '<path d="M5 12h14"/><path d="m13 6 6 6-6 6"/>',
    pricing:'<path d="m20 13-7 7L3 10V3h7l10 10Z"/><circle cx="7.5" cy="7.5" r="1"/>',
    store:'<path d="M5 12v8h14v-8M10 20v-5h4v5"/><path d="M3 9.5 5 4h14l2 5.5a3 3 0 0 1-6 0 3 3 0 0 1-6 0 3 3 0 0 1-6 0Z"/>',
    onboarding:'<path d="M5 21V4"/><path d="M5 4h12l-2 4 2 4H5"/>',
    feedback:'<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9z"/>',
    profile:'<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
    templates:'<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/>',
    campaigns:'<path d="M3 10v4a1 1 0 0 0 1 1h3l10 5V4L7 9H4a1 1 0 0 0-1 1Z"/><path d="m7 15 1.5 5.5h3L10 16.5M20.5 9.5a4 4 0 0 1 0 5"/>',
    overview: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
    users: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
    ai: '<path d="m11 4 1.9 5.1L18 11l-5.1 1.9L11 18l-1.9-5.1L4 11l5.1-1.9Z"/><path d="M18.5 3v4M16.5 5h4M18.5 17v4M16.5 19h4"/>',
    system: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.88l.06.06-2.83 2.83-.06-.06A1.7 1.7 0 0 0 15 19.4a1.7 1.7 0 0 0-1 .6 1.7 1.7 0 0 0-.4 1.1V21h-4v-.1A1.7 1.7 0 0 0 8.6 19.4a1.7 1.7 0 0 0-1.88.34l-.06.06-2.83-2.83.06-.06A1.7 1.7 0 0 0 4.6 15a1.7 1.7 0 0 0-.6-1 1.7 1.7 0 0 0-1.1-.4H3v-4h.1A1.7 1.7 0 0 0 4.6 8.6a1.7 1.7 0 0 0-.34-1.88l-.06-.06 2.83-2.83.06.06A1.7 1.7 0 0 0 9 4.6a1.7 1.7 0 0 0 1-.6 1.7 1.7 0 0 0 .4-1.1V3h4v.1A1.7 1.7 0 0 0 15.4 4.6a1.7 1.7 0 0 0 1.88-.34l.06-.06 2.83 2.83-.06.06A1.7 1.7 0 0 0 19.4 9c.14.37.36.7.65.96.29.26.66.4 1.05.4h.1v4h-.1a1.7 1.7 0 0 0-1.7.64z"/>',
    email: '<path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/><path d="m22 6-10 7L2 6"/>',
    admins: '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/>',
    operations: '<path d="M4 4v6h6"/><path d="M20 20v-6h-6"/><path d="M20 9a8 8 0 0 0-14.9-3M4 15a8 8 0 0 0 14.9 3"/>',
    audit: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h8M8 9h2"/>',
    analytics: '<path d="M3 3v18h18M7 16v-4M12 16V8M17 16V5"/>',
    support: '<path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5z"/>',
    features: '<path d="M4 7h16M4 17h16"/><circle cx="8" cy="7" r="3"/><circle cx="16" cy="17" r="3"/>',
    notifications: '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
    trash: '<path d="M3 6h18M8 6V4h8v2m3 0-1 15H6L5 6m5 5v5m4-5v5"/>',
    security: '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10zM12 8v5M12 16h.01"/>',
    health: '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
    recovery: '<path d="M3 4v6h6M3 10a9 9 0 1 1 1 8M12 7v5l3 2"/>',
    logout: '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
    mochi: '<path d="M5 9.5C5 6 8 4 12 4s7 2 7 5.5V13a6 6 0 0 1-6 6h-1.5L7 21v-2.6A6 6 0 0 1 5 13Z"/><path d="M9.5 11.5h.01M14.5 11.5h.01M10 14.5c1.2.9 2.8.9 4 0"/>',
    sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5 19 19M5 19l1.5-1.5M17.5 6.5 19 5"/>',
    moon: '<path d="M20.7 13A9 9 0 0 1 11 3.3 9 9 0 1 0 20.7 13Z"/>',
    monitor: '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>',
    language: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
    collapse: '<rect x="3.5" y="4.5" width="17" height="15" rx="2.5"/><path d="M9 4.5v15"/>',
  };
  const icon = name => `<svg viewBox="0 0 24 24" aria-hidden="true">${iconPaths[name] || iconPaths.system}</svg>`;

  document.querySelectorAll('[data-icon]').forEach(element => { element.innerHTML = icon(element.dataset.icon); });

  function api(url, options = {}) {
    const method=String(options.method || 'GET').toUpperCase();
    if(method!=='GET'||options.headers||options.body){pendingReads.clear();return request(url,options);}
    const key=viewGeneration+':'+url;
    if(pendingReads.has(key))return pendingReads.get(key);
    const promise=request(url,options).finally(()=>{if(pendingReads.get(key)===promise)pendingReads.delete(key);});
    pendingReads.set(key,promise);return promise;
  }

  async function request(url, options = {}) {
    const requestGeneration = viewGeneration;
    const method = String(options.method || 'GET').toUpperCase();
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 20000);
    const connection = document.getElementById('admin-connection');
    try {
      const response = await fetch(url, {
        ...options,
        credentials: 'same-origin',
        signal: controller.signal,
        headers: {
          ...(options.body ? { 'Content-Type': 'application/json' } : {}),
          ...(!['GET', 'HEAD'].includes(method) ? { 'X-CSRF-Token': csrf } : {}),
          ...(options.headers || {}),
        },
      });
      if (connection) connection.textContent = response.ok ? 'Connected' : 'Needs attention';
      let data = {};
      try { data = await response.json(); } catch { data = {}; }
      if (data.csrfToken) {
        csrf = data.csrfToken;
        try { sessionStorage.setItem('regen_admin_csrf', csrf); } catch {}
      }
      if (response.status === 401) {
        window.location.replace('/admin/login');
        return { success: false, message: 'Your session has ended.' };
      }
      // Consequential actions need a recent authenticator code: ask once, then retry the same request.
      if (response.status === 428 && data.code === 'ADMIN_STEP_UP_REQUIRED' && access && !options.stepUpRetried) {
        if (await access.stepUp()) return request(url, { ...options, stepUpRetried: true });
        return { success: false, cancelled: true, message: 'Not confirmed. Nothing was changed.', httpStatus: 428 };
      }
      // Background requests during two-factor setup are refused by the server; the setup screen stays in place.
      if (response.status === 428 && data.code === 'ADMIN_TWO_FACTOR_SETUP_REQUIRED') return { success: false, message: data.message, httpStatus: 428 };
      return { ...data, viewGeneration: requestGeneration, httpStatus: response.status };
    } catch {
      if (connection) connection.textContent = 'Disconnected';
      return { success: false, message: 'The server could not be reached. Check your connection and try again.' };
    } finally {
      clearTimeout(timer);
    }
  }

  function toast(title, message = '', type = 'success', duration = 5000) {
    const element = document.createElement('article');
    element.className = `k-toast is-${type}`;
    if (type === 'error') element.setAttribute('role', 'alert');
    element.innerHTML = `<span class="k-toast-mark" aria-hidden="true">${type === 'success' ? '✓' : type === 'error' ? '!' : 'i'}</span><div class="k-toast-copy"><strong>${safe(title)}</strong>${message ? `<p>${safe(message)}</p>` : ''}</div><button type="button" class="k-icon-button k-toast-close" aria-label="${safe(ReGenText.get('kit.dismiss', 'Dismiss'))}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button>`;
    const remove = () => element.remove();
    element.querySelector('.k-toast-close').addEventListener('click', remove);
    toastRegion.appendChild(element);
    if (duration > 0) window.setTimeout(remove, duration);
  }

  function setBusy(button, busy, label = 'Working') {
    if (!button) return;
    if (busy) {
      button.dataset.originalText = button.textContent;
      button.textContent = label;
      button.disabled = true;
    } else {
      button.textContent = button.dataset.originalText || button.textContent;
      button.disabled = false;
    }
  }

  const headings = {
    store: ['Sales and store', 'Revenue', 'Package sales, payment history and how the store looks.'],
    uploads: ['Support attachments', 'Settings', 'How many files people can add to support requests, and how large.'],
    maintenance:['Maintenance','Application access','Schedule downtime and keep users informed.'],
    campaigns:['Announcements', 'Communication & rewards', 'Announcements on the dashboard and in Notifications, with optional Coin rewards and linked offers.'],
    profile: ['My profile', 'Your account', 'Your name, password, notifications, sign-in protection and devices.'],
    templates: ['Resume templates', 'Collection management', 'Curate visibility, recommendations and the designs your users use.'],
    onboarding: ['Onboarding', 'People', 'Welcome questions, answers and the free package step.'],
    telegram: ['Telegram', 'Settings', 'Notifications and a daily report for your Telegram group.'],
    reports: ['Reports', 'Insights', 'Growth, revenue, usage, retention and care for any period, in Malaysia time.'],
    feedback: ['User Feedback', 'User experience', 'Listen to real experiences and keep improvement work visible.'],
    alerts: ['Notifications', 'Your inbox', 'Updates for the areas you look after.'],
    analytics: ['Traffic', 'Insights', 'Landing page visitors and how many of them create an account.'],
    features: ['Feature availability', 'Product operations', 'Control visibility, access and scheduled downtime for each feature.'],
    notifications: ['Broadcast', 'User communication', 'Manage email rules, delivery queues and audience broadcasts.'],
    support: ['Support', 'User care', 'Resolve requests with clear ownership and a complete conversation history.'],
    security: ['Security', 'Protection', 'Issues to follow up, network restrictions and recent security events.'],
    health: ['Health', 'Monitoring', 'Every check that keeps Kerjayaku running, and where to fix what fails.'],
    recovery: ['Recovery', 'Document history', 'Saved copies of resumes and cover letters, and restoring them.'],
    password: ['My password', 'Personal security', 'Keep your administrator account secure.'],
    overview: ['Overview', 'Today', 'What needs attention now, and how today compares with the last two weeks.'],
    users: ['User accounts', 'Account administration', 'Search accounts, review access state and apply user-specific controls.'],
    ai: ['AI usage', 'Usage policy', 'Set system availability, Coin allowance and renewal frequency.'],
    system: ['System settings', 'Settings', 'App name, sign-up options, device limits and shared access.'],
    mochi: ['Mochi', 'Companion controls', 'Manage how Mochi plays, coaches and appears across Kerjayaku.'],
    email: ['Mail settings', 'Email', 'The mail server Kerjayaku sends from, and a test send.'],
    emailtemplates: ['Email templates', 'Email', 'The wording of every email people receive, in English and Malay.'],
    broadcasts: ['Broadcasts', 'Email', 'Send one message to many accounts, in Notifications and by email.'],
    deliverylog: ['Delivery log', 'Email', 'What was sent, what failed, and what is waiting.'],
    admins: ['Administrators', 'Privileged access', 'Add administrators, set their role and sign-in protection, and remove access.'],
    roles: ['Roles', 'Privileged access', 'Decide what each delegated administrator can see and change.'],
    sales: ['Sales and store', 'Revenue', 'Package sales, payment history and how the store looks.'],
    packages: ['Packages', 'Revenue', 'Set what each package includes, how often limits reset and how long each feature lasts.'],
    featureprices: ['Feature prices', 'Revenue', 'Choose whether each feature needs a package, is free, or can be paid for with Coin.'],
    templateprices: ['Template prices', 'Revenue', 'Make a design free or sell it on its own for Coin.'],
    accesscheck: ['Check access', 'Revenue', 'See exactly what one person can use right now, and why.'],
    promotions: ['Promotions', 'Revenue', 'Codes people enter at checkout, and offers that apply on their own.'],
    schedules: ['Scheduled changes', 'Revenue', 'Change a price at a set time, such as the start or end of a sale.'],
    operations: ['User sessions', 'Accounts', 'Sign every user out at once, for example after a security incident.'],
    audit: ['Activity log', 'Security records', 'Review recorded administrator and user operations.'],
  };
  function setHeading(view) {
    const [defaultTitle, , description] = headings[view] || headings.overview;
    const title = adminLinks.get(view)?.label || (view === 'alerts' ? ReGenText.get('nav.notifications') : defaultTitle);
    document.getElementById('view-title').textContent = title;
    document.getElementById('view-description').textContent = ReGenText.locale === 'en-MY' ? description : '';
    document.getElementById('admin-breadcrumb-current').textContent = title;
    document.getElementById('admin-breadcrumb-section').textContent = sectionLabel(view);
    document.body.classList.toggle('is-overview', view === 'overview');
    document.title = `${title} · ${ReGenText.get('admin.brand', 'Administration')} | Kerjayaku`;
  }
  // Breadcrumb context: the section a page belongs to (for example Pricing), or its navigation group (for example People).
  function sectionLabel(view) {
    const group = groupFor(view);
    if (group) return navigation[group].label;
    const link = document.querySelector(`#k-nav [data-view="${CSS.escape(view)}"]`);
    return link?.closest('.k-nav-group')?.querySelector('.k-nav-heading')?.textContent || ReGenText.get('admin.brand', 'Administration');
  }
  function stamp() {
    const time = new Date().toLocaleTimeString(ReGenText.locale, {timeZone: 'Asia/Kuala_Lumpur', hour: '2-digit', minute: '2-digit'});
    document.getElementById('last-refresh').textContent = ReGenText.get('shell.updated', 'Updated {time}').replace('{time}', time);
  }
  function initials(first, last) {
    return `${String(first || '').charAt(0)}${String(last || '').charAt(0)}`.toUpperCase() || 'U';
  }
  function loading() {
    root.innerHTML = `<div class="k-loading" role="status"><span aria-hidden="true"></span><p>${safe(ReGenText.get('common.loading', 'Loading'))}</p></div>`;
  }
  function fail(message, reload = false) {
    root.innerHTML = `<section class="card custom-card"><div class="card-body k-empty" role="alert"><p><strong>${safe(ReGenText.get('kit.unavailable', 'This page could not load'))}</strong></p><p class="k-muted">${safe(message || ReGenText.get('kit.tryAgain', 'Refresh the page and try again.'))}</p><div class="k-actions"><button type="button" class="btn btn-secondary" id="retry-view">${safe(ReGenText.get(reload ? 'kit.reload' : 'kit.retry', reload ? 'Reload' : 'Try again'))}</button></div></div></section>`;
    document.getElementById('retry-view')?.addEventListener('click', () => reload ? window.location.reload() : show(activeView));
  }

  function openMobileNav() {
    sidebar.inert = false;
    sidebar.removeAttribute('aria-hidden');
    sidebar.setAttribute('role','dialog');
    sidebar.setAttribute('aria-modal','true');
    sidebar.classList.add('is-open');
    document.body.classList.add('k-nav-open');
    document.querySelector('.k-workspace').inert = true;
    mobileScrim.hidden = false;
    document.getElementById('admin-menu-toggle').setAttribute('aria-expanded', 'true');
    document.getElementById('admin-mobile-close').focus();
  }
  function closeMobileNav() {
    const returnFocus = sidebar.contains(document.activeElement);
    document.querySelector('.k-workspace').inert = false;
    sidebar.classList.remove('is-open');
    sidebar.removeAttribute('role');
    sidebar.removeAttribute('aria-modal');
    document.body.classList.remove('k-nav-open');
    sidebar.inert = window.matchMedia('(max-width:991.98px)').matches;
    if (sidebar.inert) sidebar.setAttribute('aria-hidden','true');
    else sidebar.removeAttribute('aria-hidden');
    mobileScrim.hidden = true;
    document.getElementById('admin-menu-toggle').setAttribute('aria-expanded', 'false');
    if (returnFocus) {
      const target = sidebar.inert ? document.getElementById('admin-menu-toggle') : sidebar.querySelector('[aria-current="page"]');
      target?.focus({preventScroll:true});
    }
  }

  function openConfirmation({ title, message, submitLabel = 'Confirm', type = 'danger', phrase = '', extra = '', onConfirm }) {
    confirmAction = onConfirm;
    document.getElementById('confirm-title').textContent = title;
    document.getElementById('confirm-message').textContent = message;
    document.getElementById('confirm-error').textContent = '';
    document.getElementById('confirm-submit').textContent = submitLabel;
    document.getElementById('confirm-submit').disabled = false;
    document.getElementById('confirm-submit').className = type === 'danger' ? 'btn btn-danger' : 'btn btn-primary';
    document.getElementById('confirm-extra').innerHTML = phrase
      ? `<div><label class="form-label" for="confirm-phrase">${safe(ReGenText.get('kit.typePhrase', 'Type {phrase} to continue').replace('{phrase}', phrase))}</label><input class="form-control" id="confirm-phrase" autocomplete="off" spellcheck="false" required data-phrase="${safe(phrase)}"></div>`
      : extra;
    confirmDialog.showModal();
    (document.getElementById('confirm-phrase') || document.getElementById('confirm-cancel')).focus();
  }
  function closeConfirmation(force = false) {
    if (force !== true && document.getElementById('confirm-submit').disabled) return;
    if (confirmDialog.open) confirmDialog.close();
    confirmAction = null;
    confirmForm.reset();
  }

  function passwordSetup(required = true, append = false) {
    headings.password = required ? ['Password setup', 'Required security step', 'Replace the temporary password before using administration features.'] : ['My password', 'Personal security', 'Use a unique password to protect your administrator account.'];
    if(!append)setHeading('password');
    document.querySelectorAll('#k-nav [data-view]').forEach(link => { if (required) link.setAttribute('aria-disabled', 'true'); else link.removeAttribute('aria-disabled'); });
    const tx = (key, fallback) => ReGenText.get('acct.' + key, fallback);
    const passwordMarkup = `<section class="card custom-card"><div class="card-header"><h2 class="card-title">${safe(tx('password', 'Password'))}</h2></div><form class="card-body k-stack" method="post" id="forced-password-form" novalidate>
      <p class="k-muted mb-0">${safe(tx('passwordHelp', 'Use a unique password with at least 10 characters.'))}</p>
      <div><label class="form-label" for="forced-current">${safe(tx('currentPassword', 'Current password'))}</label><input class="form-control" id="forced-current" type="password" autocomplete="current-password" maxlength="128" required></div>
      <div class="k-grid-2"><div><label class="form-label" for="forced-new">${safe(tx('newPassword', 'New password'))}</label><input class="form-control" id="forced-new" type="password" minlength="10" maxlength="128" autocomplete="new-password" required></div>
      <div><label class="form-label" for="forced-confirm">${safe(tx('confirmPassword', 'Confirm new password'))}</label><input class="form-control" id="forced-confirm" type="password" minlength="10" maxlength="128" autocomplete="new-password" required></div></div>
      <p class="k-error" role="alert" id="forced-error"></p>
      <div class="k-actions"><button class="btn btn-primary" id="forced-save" type="submit">${safe(tx('updatePassword', 'Update password'))}</button></div></form></section>`;
    if(append)root.insertAdjacentHTML('beforeend',passwordMarkup);else root.innerHTML=passwordMarkup;
    document.getElementById('forced-password-form').addEventListener('submit', async event => {
      event.preventDefault();
      const button = document.getElementById('forced-save');
      document.getElementById('forced-error').textContent = '';
      if (!event.currentTarget.reportValidity()) return;
      if (document.getElementById('forced-new').value !== document.getElementById('forced-confirm').value) { document.getElementById('forced-error').textContent = tx('passwordMismatch', 'The new passwords do not match.'); return; }
      setBusy(button, true, tx('updating', 'Updating…'));
      const result = await api('/api/admin/password', { method: 'PUT', body: JSON.stringify({ currentPassword: document.getElementById('forced-current').value, newPassword: document.getElementById('forced-new').value, confirmPassword: document.getElementById('forced-confirm').value }) });
      setBusy(button, false);
      if (!result.success) { document.getElementById('forced-error').textContent = result.message || tx('passwordFailed', 'Your password was not changed. Check the values and try again.'); return; }
      currentAdmin.must_change_password = 0;
      startAlertUpdates();
      window.ReGenLive?.stop();window.ReGenLive?.start();
      document.querySelectorAll('#k-nav [data-view]').forEach(link => link.removeAttribute('aria-disabled'));
      document.getElementById('admin-banner').innerHTML = '';
      toast(tx('passwordUpdated', 'Password updated'), tx('passwordUpdatedHelp', 'Use your new password next time you sign in.'));
      show(required?(allowedModules[0]||'pending'):'profile');
    });
  }

  const navigation = JSON.parse(document.getElementById('regen-admin-navigation').textContent);
  const adminLinks = new Map();
  for (const [id, item] of Object.entries(navigation)) {
    adminLinks.set(id, {label: item.label, module: item.modules[0]});
    for (const [member, details] of Object.entries(item.members)) {
      adminLinks.set(member, {...details, group: id});
    }
  }
  const ownViews = ['profile', 'alerts'];
  const groupFor = view => adminLinks.get(view)?.group;
  const hasView = view => ownViews.includes(view)
    || (view === 'admins' ? currentAdmin?.role === 'super_admin' : allowedModules.includes(adminLinks.get(view)?.module));
  const allowedMembers = group => Object.keys(navigation[group]?.members ?? {}).filter(hasView);
  // Only destinations this administrator may open are shown; the server still checks every request.
  function syncModuleNavigation() {
    document.querySelectorAll('#k-nav [data-view]').forEach(link => { link.hidden = !hasView(link.dataset.view); });
    document.querySelectorAll('#k-nav [data-parent]').forEach(item => { item.hidden = !allowedMembers(item.dataset.parent).length; });
    document.querySelectorAll('.k-nav-group').forEach(group => {
      group.hidden = !group.querySelector('.k-nav-link[data-view]:not([hidden]), [data-parent]:not([hidden])');
    });
  }
  function setSectionOpen(section, open) {
    const button = document.querySelector(`#k-nav [data-section="${CSS.escape(section)}"]`);
    if (button) button.setAttribute('aria-expanded', String(open));
  }
  function markNavigation(view) {
    const group = groupFor(view);
    document.querySelectorAll('#k-nav [data-view]').forEach(link => {
      if (link.dataset.view === view) link.setAttribute('aria-current', 'page');
      else link.removeAttribute('aria-current');
    });
    // Only the current section stays open after navigation, so the rail stays short and scannable.
    document.querySelectorAll('#k-nav [data-parent]').forEach(item => {
      item.classList.toggle('is-current', item.dataset.parent === group);
      setSectionOpen(item.dataset.parent, item.dataset.parent === group);
    });
  }
  function renderSubnav(view) {
    const group = groupFor(view);
    const nav = document.getElementById('k-subnav');
    nav.hidden = !group;
    nav.replaceChildren();
    if (!group) return;
    for (const member of allowedMembers(group)) {
      const button = document.createElement('button');
      button.type = 'button';
      button.dataset.moduleView = member;
      button.textContent = adminLinks.get(member).label;
      if (member === view) button.setAttribute('aria-current', 'page');
      button.onclick = () => show(member, true);
      nav.append(button);
    }
    // On a narrow screen the current page may sit past the edge of the strip.
    const current = nav.querySelector('[aria-current]');
    if (current) { const box = current.getBoundingClientRect(), frame = nav.getBoundingClientRect(); nav.scrollLeft += box.left - frame.left - (frame.width - box.width) / 2; }
  }
  const locationView = () => { const match = location.pathname.match(/^\/admin\/([a-z]+)(?:\/[1-9][0-9]*)?$/); return match ? match[1] : new URL(location.href).searchParams.get('view'); };
  async function show(view, remember = false) {
    if (!currentAdmin) { pendingInitialView = view; return; }
    if (Number(currentAdmin.must_change_password)) return;
    if (!currentAdmin.two_factor_enabled) { viewGeneration++; return access?.enrol(); }
    if (view === 'password') view = 'profile';
    if (view === 'notifications') view = 'broadcasts'; // A7: the old Broadcast page.
    if (view && Object.keys(navigation[view]?.members ?? {}).length) {
      view = allowedMembers(view)[0];
    }
    if (!hasView(view)) view = allowedModules.find(hasView) || 'pending';
    // Keep the address bar on the module actually shown, so reload and sharing open the same page.
    // Navigation (remember) always lands on the module's main page, even from a detail page such as a user profile.
    if (view !== 'pending') {
      const target = '/admin/' + encodeURIComponent(view);
      if (remember && location.pathname !== target) history.pushState(null, '', target);
      else if (!remember && view !== locationView()) history.replaceState(null, '', target);
    }
    viewGeneration++;
    window.scrollTo({top:0,behavior:'instant'});
    activeView = view;
    if (view === 'pending') headings.pending = ['Access pending', 'Administrator account', 'Your module permissions have not been assigned yet.'];
    setHeading(view);
    markNavigation(view);
    shellUI?.closeMenus();
    renderSubnav(view);
    if (remember && sidebar.classList.contains('is-open')) closeMobileNav();
    loading();
    const generation = viewGeneration;
    try {
    if (view === 'pending') { setHeading('pending'); root.innerHTML = `<section class="card custom-card"><div class="card-body k-empty"><p><strong>${safe(ReGenText.get('kit.pendingTitle', 'Your account is ready'))}</strong></p><p class="k-muted">${safe(ReGenText.get('kit.pendingText', 'A super administrator needs to give you access to a module. You can still change your password or sign out.'))}</p></div></section>`; return; }
    if(view==='profile'){await modules.views.profile();if(generation===viewGeneration){if(Number(currentAdmin.is_bootstrap))root.insertAdjacentHTML('beforeend',`<section class="card custom-card"><div class="card-header"><h2 class="card-title">${safe(ReGenText.get('acct.password', 'Password'))}</h2></div><div class="card-body"><p class="k-muted mb-0">${safe(ReGenText.get('acct.sharedPassword', 'The shared starter account keeps its setup password. Create a personal administrator account, then turn off shared access in System settings.'))}</p></div></section>`);else passwordSetup(false,true);if(generation===viewGeneration)await access?.security();}return;}
    const render=modules.views[view];
    if(typeof render!=='function')return fail('This administration module could not load. Reload to retrieve the current application files.',true);
    await render();
    } catch(error) {
      console.error('Administration view could not render:',view,error);
      if(generation===viewGeneration)fail('This page could not be displayed. Try again, or reload administration if the problem continues.');
    }
  }

  confirmForm.addEventListener('submit', async event => {
    event.preventDefault();
    const button = document.getElementById('confirm-submit');
    if (button.disabled) return;
    const message = document.getElementById('confirm-error');
    message.textContent = '';
    const phraseInput = document.getElementById('confirm-phrase');
    if (phraseInput && phraseInput.value !== phraseInput.dataset.phrase) {
      message.textContent = ReGenText.get('kit.phraseMismatch', 'Type the phrase exactly as shown.');
      return;
    }
    if (typeof confirmAction !== 'function') return closeConfirmation();
    const action = confirmAction;
    setBusy(button, true, ReGenText.get('kit.working', 'Working…'));
    try {
      await action();
      closeConfirmation(true);
    } catch (error) {
      setBusy(button, false);
      message.textContent = error.message || ReGenText.get('kit.tryAgain', 'Try again.');
    }
  });

  document.getElementById('confirm-close').addEventListener('click', closeConfirmation);
  document.getElementById('confirm-cancel').addEventListener('click', closeConfirmation);
  confirmDialog.addEventListener('cancel', event => { event.preventDefault(); closeConfirmation(); });
  const railToggle = document.getElementById('admin-nav-collapse');
  function setCompactRail(collapsed) {
    document.body.classList.toggle('k-rail-compact',collapsed);
    railToggle.setAttribute('aria-expanded',String(!collapsed));
    const label = ReGenText.get(collapsed?'nav.expand':'nav.collapse');
    railToggle.setAttribute('aria-label',label);
    railToggle.title = label;
  }
  // Labels for the compact rail, where only icons show.
  document.querySelectorAll('#k-nav .k-nav-link').forEach(button=>{
    const label = button.querySelector('.k-nav-label')?.textContent || '';
    button.title = label;
  });
  try { setCompactRail(sessionStorage.getItem('kerjayaku-admin-rail')==='compact'); } catch {}
  railToggle.addEventListener('click',()=>{
    const collapsed = !document.body.classList.contains('k-rail-compact');
    setCompactRail(collapsed);
    try { sessionStorage.setItem('kerjayaku-admin-rail',collapsed?'compact':'expanded'); } catch {}
  });
  document.getElementById('admin-menu-toggle').addEventListener('click', openMobileNav);
  document.getElementById('admin-mobile-close').addEventListener('click', closeMobileNav);
  mobileScrim.addEventListener('click', closeMobileNav);
  const mobileLayout = window.matchMedia('(max-width:991.98px)');
  const syncNavigation = () => {
    if (!mobileLayout.matches && sidebar.classList.contains('is-open')) {
      closeMobileNav();
    } else if (!sidebar.classList.contains('is-open')) {
      sidebar.inert=mobileLayout.matches;
      if (sidebar.inert) sidebar.setAttribute('aria-hidden','true'); else sidebar.removeAttribute('aria-hidden');
    }
  };
  mobileLayout.addEventListener('change', syncNavigation);
  syncNavigation();
  document.addEventListener('keydown', event => {
    if(!sidebar.classList.contains('is-open') || !mobileLayout.matches)return;
    if(event.key==='Escape'){closeMobileNav();document.getElementById('admin-menu-toggle').focus();return;}
    if(event.key!=='Tab')return;
    const controls=Array.from(sidebar.querySelectorAll('a,button:not([disabled])')).filter(element=>!element.hidden&&element.getClientRects().length);
    const first=controls[0],last=controls.at(-1);
    if(event.shiftKey&&(document.activeElement===first||!sidebar.contains(document.activeElement))){event.preventDefault();last?.focus();}
    else if(!event.shiftKey&&(document.activeElement===last||!sidebar.contains(document.activeElement))){event.preventDefault();first?.focus();}
  });
  document.getElementById('k-nav').addEventListener('click', event => {
    const section = event.target.closest('[data-section]');
    if (section) {
      // The compact rail has no room for page lists, so a section icon opens the section's first page.
      if (document.body.classList.contains('k-rail-compact') && !mobileLayout.matches) { show(section.dataset.section, true); return; }
      setSectionOpen(section.dataset.section, section.getAttribute('aria-expanded') !== 'true');
      return;
    }
    const link = event.target.closest('[data-view]');
    if (!link) return;
    if (link.getAttribute('aria-disabled') === 'true') { event.preventDefault(); return; }
    // Modified clicks keep native behaviour so a module can open in a new tab.
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    show(link.dataset.view, true);
  });
  document.getElementById('k-logout').addEventListener('click', () => openConfirmation({
    title:'Sign out of administration?',message:'Your administrator session will end. Save any open configuration before signing out.',submitLabel:'Sign out',type:'standard',
    onConfirm:async()=>{
      const result=await api('/api/admin/auth/logout',{method:'POST',body:'{}'});
      if(!result.success)throw new Error(result.message||'Sign-out could not complete. Please try again.');
      try { sessionStorage.removeItem('regen_admin_csrf'); } catch {}
      window.location.replace('/admin/login');
    },
  }));

  let alertPoll=null,alertChannel=null,alertRead=null;
  async function refreshAlerts() {
    if(!currentAdmin||Number(currentAdmin.must_change_password)||document.hidden)return;
    if(alertRead)return alertRead;
    alertRead=(async()=>{
      const response=await api('/api/admin/alerts');if(!response.success)return;
      for(const badge of document.querySelectorAll('#admin-alert-count,#admin-sidebar-alert-count')){badge.hidden=!response.unread;badge.textContent=response.unread>99?'99+':String(response.unread);}
      document.getElementById('admin-alerts-button')?.setAttribute('aria-label',ReGenText.get('nav.notifications','Notifications')+(response.unread?', '+ReGenText.get('shell.unread','{count} unread').replace('{count}',response.unread):''));
      const latest=response.items[0]?.id||0;
      if(latestAlertId!==null&&Number(latest)>Number(latestAlertId)){
        const item=response.items[0];
        if(response.preferences.in_app_enabled&&window.ReGenLive?.isLeader!==false&&!notePanelOpen())toast(item.title,item.body,'info',8000);
        // A new notification: the bell rings once and an open panel shows it straight away.
        const bell=document.getElementById('admin-alerts-button');bell?.classList.remove('is-ringing');void bell?.offsetWidth;bell?.classList.add('is-ringing');
        if(notePanelOpen())renderNotePanel();
        if(window.ReGenLive?.isLeader!==false&&response.preferences.browser_enabled&&'Notification'in window&&Notification.permission==='granted')new Notification('Kerjayaku administration',{body:item.title,tag:'regen-admin-'+item.id});
        if(activeView==='alerts')modules.views.alerts();
      }
      latestAlertId=latest;
    })().finally(()=>{alertRead=null;});return alertRead;
  }
  function alertChanged(){refreshAlerts();alertChannel?.postMessage({type:'changed'});}
  function startAlertUpdates(){
    if(alertPoll!==null)return;
    if('BroadcastChannel'in window)try{alertChannel=new BroadcastChannel('regen-admin-notifications');alertChannel.onmessage=event=>{if(event.data?.type==='changed')refreshAlerts();};}catch{}
    alertPoll=setInterval(()=>{if(!window.ReGenLive?.connected)refreshAlerts();},30000);refreshAlerts();
  }
  window.addEventListener('focus',refreshAlerts);
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)refreshAlerts();});
  window.addEventListener('pagehide',()=>{clearInterval(alertPoll);alertPoll=null;alertChannel?.close();alertChannel=null;});
  window.addEventListener('pageshow',event=>{if(event.persisted)startAlertUpdates();});
  root.addEventListener('click',event=>{
    if(activeView!=='recovery'||capabilities.includes('recovery.manage'))return;
    const button=event.target.closest('[data-inspect]');if(button){event.preventDefault();event.stopImmediatePropagation();toast('Read-only access','You can review history. Document restoration requires change access.','warning');}
  },true);

  const modules={views:{}};
  try {
    access = window.ReGenAdminAccess({root,api,safe,formatDate,toast,stamp,fail,openConfirmation,show,active:()=>activeView,admin:()=>currentAdmin});
    Object.assign(modules.views, access.views);
    const shared={root,api,safe,formatDate,toast,stamp,fail,openConfirmation,show,active:()=>activeView,admin:()=>currentAdmin,can:capability=>capabilities.includes(capability),sheet:access.sheet,stepUp:access.stepUp,refreshAlerts:alertChanged};
    const account = window.ReGenAdminAccount(shared);
    Object.assign(modules.views, window.ReGenAdminSettings(shared).views, account.views); modules.notePanel = account.panel;
    Object.assign(modules.views, window.ReGenAdminOnboarding(shared).views);
    Object.assign(modules.views, window.ReGenAdminTelegram(shared).views);
    const sales = window.ReGenAdminSales(shared);
    Object.assign(modules.views, sales.views); modules.userPackages = sales.userPackages;
    Object.assign(modules.views, window.ReGenAdminUsers({root,api,safe,formatDate,toast,stamp,fail,openConfirmation,show,active:()=>activeView,can:capability=>capabilities.includes(capability),admin:()=>currentAdmin,sheet:access.sheet,stepUp:access.stepUp,userPackages:modules.userPackages}).views);
    Object.assign(modules.views, window.ReGenAdminPricing({root,api,safe,formatDate,toast,stamp,fail,openConfirmation,show,active:()=>activeView,can:capability=>capabilities.includes(capability),sheet:access.sheet,stepUp:access.stepUp}).views);
    Object.assign(modules.views, window.ReGenAdminPromotions({root,api,safe,formatDate,toast,stamp,fail,openConfirmation,show,active:()=>activeView,can:capability=>capabilities.includes(capability),sheet:access.sheet,stepUp:access.stepUp}).views);
    Object.assign(modules.views, window.ReGenAdminEmail({root,api,safe,formatDate,toast,stamp,fail,openConfirmation,show,active:()=>activeView,can:capability=>capabilities.includes(capability),sheet:access.sheet,stepUp:access.stepUp}).views);
    Object.assign(modules.views, window.ReGenAdminProduct({root,api,safe,formatDate,toast,stamp,fail,openConfirmation,show,active:()=>activeView,can:capability=>capabilities.includes(capability),sheet:access.sheet,stepUp:access.stepUp}).views);
    const care = window.ReGenAdminCare({root,api,safe,formatDate,toast,stamp,fail,openConfirmation,show,active:()=>activeView,admin:()=>currentAdmin,can:capability=>capabilities.includes(capability),sheet:access.sheet,stepUp:access.stepUp});
    Object.assign(modules.views, care.views); modules.refreshSupport = care.refresh;
    Object.assign(modules.views, window.ReGenAdminActivity({root,api,safe,formatDate,toast,stamp,fail,openConfirmation,show,active:()=>activeView,can:capability=>capabilities.includes(capability),sheet:access.sheet,stepUp:access.stepUp}).views);
    Object.assign(modules.views, window.ReGenAdminReports({admin:()=>currentAdmin,root,api,safe,formatDate,toast,stamp,fail,openConfirmation,show,active:()=>activeView,can:capability=>capabilities.includes(capability),sheet:access.sheet,stepUp:access.stepUp}).views);
  } catch(error) {
    console.error('Administrator access module could not initialize:',error);
  }
  // Notification panel under the bell: the latest items, live, with a link to the full inbox.
  const bellButton = document.getElementById('admin-alerts-button');
  const notePanel = document.getElementById('k-note-panel');
  function notePanelOpen() { return notePanel && !notePanel.hidden; }
  function closeNotePanel(returnFocus = false) {
    if (!notePanelOpen()) return;
    notePanel.hidden = true;
    bellButton.setAttribute('aria-expanded', 'false');
    if (returnFocus) bellButton.focus();
  }
  async function renderNotePanel() {
    if (!modules.notePanel) return;
    if (!notePanel.firstElementChild) notePanel.innerHTML = '<div class="k-note-panel-loading" role="status"><span></span><span></span><span></span></div>';
    await modules.notePanel(notePanel, () => closeNotePanel());
  }
  bellButton?.addEventListener('click', () => {
    if (notePanelOpen()) return closeNotePanel();
    shellUI?.closeMenus();
    notePanel.hidden = false;
    bellButton.setAttribute('aria-expanded', 'true');
    renderNotePanel().then(() => notePanel.querySelector('a, button:not([hidden])')?.focus({preventScroll: true}));
  });
  notePanel?.addEventListener('keydown', event => { if (event.key === 'Escape') { event.preventDefault(); closeNotePanel(true); } });
  document.addEventListener('pointerdown', event => { if (notePanelOpen() && !notePanel.contains(event.target) && !bellButton.contains(event.target)) closeNotePanel(); });

  // Command menu entries: only pages this administrator can open, and actions the shell can really perform.
  const iconFor = view => {
    const link = document.querySelector(`#k-nav [data-view="${CSS.escape(view)}"]`);
    return (link?.querySelector('[data-icon]') || link?.closest('[data-parent]')?.querySelector('[data-icon]'))?.dataset.icon || (view === 'alerts' ? 'notifications' : 'profile');
  };
  const commandPages = () => {
    if (!currentAdmin || Number(currentAdmin.must_change_password) || !currentAdmin.two_factor_enabled) return [];
    const views = [...document.querySelectorAll('#k-nav [data-view]')].map(link => link.dataset.view).filter(hasView);
    return [...new Set([...views, 'alerts'])].map(view => ({
      label: adminLinks.get(view)?.label || (view === 'alerts' ? ReGenText.get('nav.notifications') : view),
      context: view === 'alerts' ? '' : sectionLabel(view),
      icon: iconFor(view),
      run: () => show(view, true),
    }));
  };
  const commandActions = () => {
    const tx = (key, fallback) => ReGenText.get('shell.' + key, fallback);
    const choose = value => document.querySelector(`#k-theme-menu [data-appearance-choice="${value}"]`)?.click();
    const language = document.querySelector('#k-account-menu .language-link');
    return [
      {label: tx('useLight', 'Use light appearance'), icon: 'sun', context: tx('appearance', 'Appearance'), run: () => choose('light')},
      {label: tx('useDark', 'Use dark appearance'), icon: 'moon', context: tx('appearance', 'Appearance'), run: () => choose('dark')},
      {label: tx('useSystem', 'Match system appearance'), icon: 'monitor', context: tx('appearance', 'Appearance'), run: () => choose('system')},
      ...(language ? [{label: tx('language', 'Bahasa Melayu'), icon: 'language', context: '', run: () => { location.href = language.href; }}] : []),
      ...(!mobileLayout.matches ? [{label: ReGenText.get(document.body.classList.contains('k-rail-compact') ? 'nav.expand' : 'nav.collapse'), icon: 'collapse', context: '', run: () => railToggle.click()}] : []),
      {label: ReGenText.get('common.signOut', 'Sign out'), icon: 'logout', context: '', run: () => document.getElementById('k-logout').click()},
    ];
  };
  try { shellUI = window.ReGenAdminShellUI({show, pages: commandPages, actions: commandActions, icon, safe}); }
  catch (error) { console.error('Administration menus could not initialize:', error); }
  window.addEventListener('popstate', () => {
    if (sidebar.classList.contains('is-open')) closeMobileNav();
    show(locationView());
  });
  let lastActivityPing=0;
  const recordActivity=event=>{if(!event.isTrusted||!currentAdmin||Number(currentAdmin.must_change_password)||document.hidden||Date.now()-lastActivityPing<45000)return;lastActivityPing=Date.now();api('/api/admin/session/active',{method:'POST',body:'{}'});};
  document.addEventListener('pointerdown',recordActivity,{passive:true});document.addEventListener('keydown',recordActivity);
  let liveRefreshTimer=null;
  async function refreshWorkQueues(){
    if(!currentAdmin)return;
    const response=await api('/api/admin/work-queues');if(!response.success)return;
    // Real counts of records waiting for action, scoped server-side to this administrator's modules. Zero hides the badge.
    const urgent=['support','security'];
    const label=(key,count)=>ReGenText.get('shell.badge_'+key,'{count}').replace('{count}',count);
    const paint=(badge,count,key,isUrgent)=>{badge.hidden=!count;badge.textContent=count>99?'99+':String(count);badge.classList.toggle('is-urgent',isUrgent);badge.setAttribute('aria-label',label(key,count));};
    for(const [view,count]of Object.entries(response.counts)){
      const link=document.querySelector('#k-nav [data-view="'+CSS.escape(view)+'"]');if(!link)continue;
      const badge=link.querySelector('.k-nav-badge');if(!badge)continue;
      paint(badge,count,view,urgent.includes(view));badge.dataset.count=String(count);
    }
    // A section shows the total of its pages so work stays visible when it is collapsed.
    document.querySelectorAll('#k-nav [data-parent]').forEach(item=>{
      const counts=[...item.querySelectorAll('.k-nav-sublink:not([hidden]) .k-nav-badge')].map(badge=>Number(badge.dataset.count||0));
      const total=counts.reduce((sum,value)=>sum+value,0);
      paint(item.querySelector(':scope > .k-nav-link .k-nav-badge'),total,'section',false);
    });
  }
  async function updateAccess(){
    const data=await api('/api/admin/me');if(!data.success)return;
    currentAdmin=data.admin;allowedModules=data.permissions||[];capabilities=data.capabilities||[];
    syncModuleNavigation();
    if (!hasView(activeView) && activeView !== 'pending') show(locationView());
  }
  async function applyLiveChange(event){
    if(!currentAdmin||Number(currentAdmin.must_change_password)||!currentAdmin.two_factor_enabled)return;
    const topics=event?.detail?.topics||[];const changed=names=>!topics.length||topics.some(topic=>names.includes(topic));
    if(changed(['support','feedback','security','email','pricing']))refreshWorkQueues();
    if(changed(['alerts']))refreshAlerts();
    if(changed(['profile','admins']))await updateAccess();
    const related={overview:['overview'],reports:['reports'],analytics:['analytics'],users:['users'],templates:['templates'],campaigns:['campaigns'],ai:['ai','system'],mochi:['system'],system:['system'],features:['features','system'],maintenance:['system'],email:['email'],notifications:['email'],support:['support'],feedback:['feedback'],security:['security'],health:['operations'],operations:['operations'],recovery:['recovery'],audit:['audit'],admins:['admins'],alerts:['alerts'],store:['pricing'],pricing:['pricing','store'],sales:['pricing','store'],packages:['pricing','store'],featureprices:['pricing','store'],templateprices:['pricing','templates'],accesscheck:['pricing','store'],promotions:['pricing','store'],emailtemplates:['email'],broadcasts:['email'],deliverylog:['email'],schedules:['pricing','store'],uploads:['system'],telegram:['system']};
    if(!changed(related[activeView]||[]))return;
    if(activeView==='support')return modules.refreshSupport();
    if(root.querySelector('form[data-live-dirty="true"]')){
      if(root.querySelector('.k-live-note'))return;
      const tx=(key,fallback)=>ReGenText.get('kit.'+key,fallback);
      const notice=document.createElement('div');notice.className='k-callout is-info is-page k-live-note k-row';notice.setAttribute('role','status');notice.innerHTML=`<p>${safe(tx('liveNote','New data is available. Your unsaved changes are still here.'))}</p><button class="btn btn-secondary btn-sm" type="button">${safe(tx('liveReview','Show latest data'))}</button>`;
      notice.querySelector('button').onclick=()=>openConfirmation({title:tx('liveTitle','Show the latest data?'),message:tx('liveText','Unsaved changes on this page will be replaced by the current values.'),submitLabel:tx('liveReview','Show latest data'),type:'standard',onConfirm:async()=>show(activeView)});root.prepend(notice);return;
    }
    await modules.views[activeView]?.();
  }
  // Document previews are a fixed A4 width: shrink them to the frame instead of cutting off the right side.
  document.addEventListener('load', event => {
    const frame = event.target;
    if (!frame.matches?.('.k-template-frame iframe') || !frame.contentDocument) return;
    const fit = () => { if (frame.contentDocument) frame.contentDocument.documentElement.style.zoom = Math.min(1, (frame.clientWidth - 20) / 794); };
    fit(); new ResizeObserver(fit).observe(frame);
  }, true);
  root.addEventListener('input',event=>{const form=event.target.closest('form');if(form)form.dataset.liveDirty='true';});
  root.addEventListener('change',event=>{const form=event.target.closest('form');if(form)form.dataset.liveDirty='true';});
  const pendingLiveTopics=new Set();let reconcileLive=false;
  const queueLiveChange=event=>{if(event.detail?.topic)pendingLiveTopics.add(event.detail.topic);else reconcileLive=true;clearTimeout(liveRefreshTimer);liveRefreshTimer=setTimeout(()=>{const topics=reconcileLive?[]:[...pendingLiveTopics];pendingLiveTopics.clear();reconcileLive=false;applyLiveChange({detail:{topics}}).catch(()=>{});},120);};
  window.addEventListener('regen:live-change',queueLiveChange);window.addEventListener('regen:reconcile',queueLiveChange);
  window.addEventListener('regen:live-status',event=>{const badge=document.getElementById('admin-live-state');if(badge){badge.dataset.state=event.detail.state;const state=['live','polling','paused','offline','delayed'].includes(event.detail.state)?event.detail.state:'connecting';badge.textContent=ReGenText.get('shell.'+state,state);}});
  window.addEventListener('pagehide',()=>clearTimeout(liveRefreshTimer));
  const me = await api('/api/admin/me');
  if (!me.success) return;
  currentAdmin = me.admin;
  allowedModules = me.permissions || [];
  capabilities = me.capabilities || [];
  syncModuleNavigation();
  document.getElementById('admin-name').textContent = `${currentAdmin.first_name} ${currentAdmin.last_name}`;
  document.getElementById('admin-role').textContent = ReGenText.get(currentAdmin.role === 'super_admin' ? 'admin.super' : 'admin.delegated');
  document.getElementById('k-avatar').textContent = initials(currentAdmin.first_name, currentAdmin.last_name);
  document.getElementById('k-account-name').textContent = `${currentAdmin.first_name} ${currentAdmin.last_name}`;
  document.getElementById('k-account-email').textContent = currentAdmin.email || '';
  if (Number(currentAdmin.is_bootstrap)) document.getElementById('admin-banner').innerHTML = `<p class="k-callout is-warning is-page" role="status">${safe(ReGenText.get('kit.sharedBanner', 'You are signed in with the shared setup account. Create a personal super administrator, then turn off shared access in System settings before release.'))}</p>`;
  if (Number(currentAdmin.must_change_password)) {
    document.getElementById('admin-banner').innerHTML = `<p class="k-callout is-warning is-page" role="status">${safe(ReGenText.get('kit.passwordBanner', 'Replace the temporary password to continue.'))}</p>`;
    passwordSetup();
  } else {
    await show(pendingInitialView || locationView());pendingInitialView=null;
    if (currentAdmin.two_factor_enabled) { startAlertUpdates(); refreshWorkQueues(); }
  }
  window.setInterval(() => {
      if (activeView === 'overview' && currentAdmin.two_factor_enabled && !window.ReGenLive?.connected && !Number(currentAdmin.must_change_password) && !document.hidden) modules.views.overview?.();
  }, 30000);
});
