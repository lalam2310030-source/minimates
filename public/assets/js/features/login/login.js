/* Feature: Login. Initialize password visibility for the login form. */
(() => {
  const panel = document.querySelector('.mm-login-panel');
  if (!panel || panel.dataset.initialized) return;
  panel.dataset.initialized = 'true';
  window.MiniMatesAuth.initializePasswordVisibility(panel);
})();
