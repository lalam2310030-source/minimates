/* Progressive enhancement: navigation remains visible when JavaScript is disabled. */
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('[data-management-form]').forEach((form) => {
    form.addEventListener('submit', () => {
      const button = form.querySelector('button[type="submit"]');
      if (button) {
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        button.textContent = 'Saving decision…';
      }
    });
  });
  const menu = document.querySelector('.admin-menu');
  const sidebar = document.querySelector('.admin-sidebar');
  if (!menu || !sidebar) return;
  menu.hidden = false;
  document.body.classList.add('admin-enhanced');
  const close = () => {
    menu.setAttribute('aria-expanded', 'false');
    sidebar.classList.remove('is-open');
  };
  menu.addEventListener('click', () => {
    const open = menu.getAttribute('aria-expanded') !== 'true';
    menu.setAttribute('aria-expanded', String(open));
    sidebar.classList.toggle('is-open', open);
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && menu.getAttribute('aria-expanded') === 'true') {
      close();
      menu.focus();
    }
  });
});
