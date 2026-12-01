(() => {
  const passwordForm = document.getElementById('admin-login-form');
  const codeForm = document.getElementById('admin-code-form');
  const title = document.getElementById('admin-login-title');
  const signInTitle = title?.textContent || '';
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
  const showStep = step => {
    passwordForm.hidden = step !== 'password';
    codeForm.hidden = step !== 'code';
    title.textContent = step === 'code' ? title.dataset.codeTitle : signInTitle;
    if (step === 'code') { codeForm.reset(); document.getElementById('admin-code').focus(); }
    else { document.getElementById('admin-password').value = ''; document.getElementById('admin-password').focus(); }
  };

  passwordForm?.addEventListener('submit', async event => {
    event.preventDefault();
    const button = passwordForm.querySelector('button[type="submit"]');
    const error = document.getElementById('admin-login-error');
    const label = button.textContent;
    button.disabled = true; button.textContent = 'Signing in'; error.textContent = '';
    try {
      const {ok, data} = await post('/api/admin/auth/login', { email: document.getElementById('admin-email').value, password: document.getElementById('admin-password').value });
      if (!ok) throw new Error(data.message || 'Sign in failed.');
      if (data.twoFactor === 'challenge') { showStep('code'); return; }
      finish(data);
    } catch (err) {
      error.textContent = err.message || 'Unable to sign in.';
    } finally {
      button.disabled = false; button.textContent = label;
    }
  });

  codeForm?.addEventListener('submit', async event => {
    event.preventDefault();
    const button = codeForm.querySelector('button[type="submit"]');
    const error = document.getElementById('admin-code-error');
    const input = document.getElementById('admin-code');
    if (!input.value.trim()) { input.focus(); return; }
    const label = button.textContent;
    button.disabled = true; error.textContent = '';
    try {
      const {ok, data} = await post('/api/admin/auth/two-factor', { code: input.value });
      if (ok) return finish(data);
      // An expired sign-in needs the password again; other failures stay on the code step.
      if (data.code === 'ADMIN_SIGN_IN_EXPIRED') { showStep('password'); document.getElementById('admin-login-error').textContent = data.message; return; }
      error.textContent = data.message || 'That code did not work.';
      input.select();
    } catch {
      error.textContent = 'The server could not be reached. Check your connection and try again.';
    } finally {
      button.disabled = false; button.textContent = label;
    }
  });

  document.getElementById('admin-code-back')?.addEventListener('click', () => showStep('password'));
})();
