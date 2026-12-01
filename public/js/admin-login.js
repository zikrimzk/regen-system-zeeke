/* Administrator sign-in: password step, then the authenticator code. The server decides every outcome. */
(() => {
  const passwordForm = document.getElementById('admin-login-form');
  const codeForm = document.getElementById('admin-code-form');
  const title = document.getElementById('admin-login-title');
  const step = document.getElementById('admin-login-step');
  const welcome = document.getElementById('admin-login-welcome');
  const email = document.getElementById('admin-email');
  const password = document.getElementById('admin-password');
  const code = document.getElementById('admin-code');
  const signInTitle = title?.textContent || '';
  if (!passwordForm || !codeForm) return;

  const post = async (url, body) => {
    const response = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(body) });
    let data = {};
    try { data = await response.json(); } catch { data = {}; }
    return {ok: response.ok && data.success, data};
  };
  const finish = data => {
    try { sessionStorage.setItem('regen_admin_csrf', data.csrfToken || ''); } catch {}
    window.location.replace('/admin');
  };
  const busy = (form, on) => {
    const button = form.querySelector('.admin-submit');
    button.disabled = on;
    button.setAttribute('aria-busy', String(on));
    const label = button.querySelector('.admin-submit-label');
    if (on) { button.dataset.label = label.textContent; label.textContent = form === passwordForm ? passwordForm.dataset.signing : codeForm.dataset.verifying; }
    else if (button.dataset.label) label.textContent = button.dataset.label;
  };
  const invalid = (input, on) => input.setAttribute('aria-invalid', String(on));
  const setStep = number => { if (step) step.textContent = step.dataset.template.replace('{step}', number); };
  const showStep = which => {
    passwordForm.hidden = which !== 'password';
    codeForm.hidden = which !== 'code';
    if (welcome) welcome.hidden = which === 'code';
    title.textContent = which === 'code' ? title.dataset.codeTitle : signInTitle;
    setStep(which === 'code' ? 2 : 1);
    if (which === 'code') { codeForm.reset(); code.focus(); }
    else { password.value = ''; password.focus(); }
  };
  setStep(1);

  // Show or hide the password without losing the cursor position.
  const reveal = document.getElementById('admin-reveal');
  reveal?.addEventListener('click', () => {
    const show = password.type === 'password';
    const start = password.selectionStart, end = password.selectionEnd;
    password.type = show ? 'text' : 'password';
    reveal.setAttribute('aria-pressed', String(show));
    reveal.setAttribute('aria-label', show ? reveal.dataset.hide : reveal.dataset.show);
    password.focus();
    try { password.setSelectionRange(start, end); } catch {}
  });
  const caps = document.getElementById('admin-caps');
  const checkCaps = event => { if (event.getModifierState) caps.hidden = !event.getModifierState('CapsLock'); };
  password.addEventListener('keydown', checkCaps);
  password.addEventListener('keyup', checkCaps);
  password.addEventListener('blur', () => { caps.hidden = true; });
  [email, password, code].forEach(input => input.addEventListener('input', () => invalid(input, false)));

  passwordForm.addEventListener('submit', async event => {
    event.preventDefault();
    const error = document.getElementById('admin-login-error');
    error.textContent = '';
    if (!email.value.trim() || !email.checkValidity()) { invalid(email, true); error.textContent = passwordForm.dataset.emailRequired; email.focus(); return; }
    if (!password.value) { invalid(password, true); error.textContent = passwordForm.dataset.passwordRequired; password.focus(); return; }
    busy(passwordForm, true);
    try {
      const {ok, data} = await post('/api/admin/auth/login', { email: email.value, password: password.value });
      if (!ok) { invalid(password, true); error.textContent = data.message || passwordForm.dataset.failed; password.select(); return; }
      if (data.twoFactor === 'challenge') { showStep('code'); return; }
      finish(data);
    } catch {
      error.textContent = passwordForm.dataset.offline;
    } finally {
      busy(passwordForm, false);
    }
  });

  // Accept a pasted code with spaces; recovery codes keep their dash.
  code.addEventListener('input', () => { code.value = code.value.replace(/\s+/g, ''); });
  codeForm.addEventListener('submit', async event => {
    event.preventDefault();
    const error = document.getElementById('admin-code-error');
    if (!code.value.trim()) { invalid(code, true); code.focus(); return; }
    busy(codeForm, true);
    error.textContent = '';
    try {
      const {ok, data} = await post('/api/admin/auth/two-factor', { code: code.value });
      if (ok) return finish(data);
      // An expired sign-in needs the password again; other failures stay on the code step.
      if (data.code === 'ADMIN_SIGN_IN_EXPIRED') { showStep('password'); document.getElementById('admin-login-error').textContent = data.message; return; }
      invalid(code, true);
      error.textContent = data.message || codeForm.dataset.failed;
      code.select();
    } catch {
      error.textContent = codeForm.dataset.offline;
    } finally {
      busy(codeForm, false);
    }
  });

  document.getElementById('admin-code-back')?.addEventListener('click', () => showStep('password'));
})();
