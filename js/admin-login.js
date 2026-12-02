(() => {
  const form = document.querySelector('#admin-login-form');
  if (!form) return;
  const message = document.querySelector('#login-message');
  const button = form.querySelector('button[type="submit"]');
  const apiUrl = path => new URL(path, new URL('api/', document.baseURI));
  const setMessage = (text, success = false) => {
    message.textContent = text;
    message.classList.toggle('success', success);
    message.hidden = !text;
  };

  fetch(apiUrl('admin/session'), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    .then(response => response.ok ? response.json() : null)
    .then(session => { if (session?.authenticated) window.location.replace('admin.html'); })
    .catch(() => {});

  form.addEventListener('submit', async event => {
    event.preventDefault();
    setMessage('');
    button.disabled = true;
    button.innerHTML = 'Signing in…';
    try {
      const response = await fetch(apiUrl('admin/login'), {
        method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(Object.fromEntries(new FormData(form).entries()))
      });
      const result = await response.json().catch(() => ({}));
      if (!response.ok) throw new Error(result.error || 'Sign-in failed. Check your email and password.');
      setMessage('Signed in. Opening the staff workspace…', true);
      window.location.assign('admin.html');
    } catch (error) {
      setMessage(error.message || 'Could not reach the sign-in service.');
      form.elements.password.value = '';
      form.elements.password.focus();
    } finally {
      button.disabled = false;
      button.innerHTML = 'Sign in securely <span>→</span>';
    }
  });
})();
