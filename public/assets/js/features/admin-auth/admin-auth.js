/* Shared password visibility and form loading behavior; authentication stays server-side. */
(() => {
  const panel = document.querySelector('.admin-auth-panel');
  if (!panel) return;
  window.MiniMatesAuth.initializePasswordVisibility(panel);
  panel.querySelectorAll('[data-password-toggle]').forEach(button => { button.hidden = false; });
})();
