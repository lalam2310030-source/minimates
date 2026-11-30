/* Feature: Login. Initialize password visibility for the login form. */
(() => {
  const panel = document.querySelector('.mm-login-panel');
  if (!panel || panel.dataset.initialized) return;
  panel.dataset.initialized = 'true';
  window.MiniMatesAuth.initializePasswordVisibility(panel);
  const form = panel.querySelector('form');
  const button = form.querySelector('[type="submit"]');
  const reset = () => {
    button.disabled = false;
    button.removeAttribute('aria-busy');
    button.textContent = 'Login';
  };
  form.addEventListener('submit', () => {
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    button.textContent = 'Logging in…';
  });
  window.addEventListener('pageshow', reset);
  document.addEventListener('minimates:auth-view', reset);
})();
