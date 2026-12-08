export function initializeNavigation() {
  const header = document.querySelector('[data-header]');
  const button = header.querySelector('.menu-toggle');
  const menu = document.getElementById(button.getAttribute('aria-controls'));
  const mobile = matchMedia('(max-width: 767px)');
  const roleLogin = header.querySelector('.role-login');
  document.addEventListener('click', event => {
    if (roleLogin && !roleLogin.contains(event.target)) roleLogin.open = false;
  });
  document.addEventListener('focusin', event => {
    if (roleLogin && !roleLogin.contains(event.target)) roleLogin.open = false;
  });
  header.addEventListener('keydown', event => {
    if (event.key === 'Escape' && roleLogin?.open) {
      event.stopPropagation();
      roleLogin.open = false;
      roleLogin.querySelector('summary').focus();
    }
  });
  document.documentElement.classList.add('has-menu-js');
  const close = () => {
    menu.classList.remove('is-open');
    button.setAttribute('aria-expanded', 'false');
    button.textContent = 'Menu';
  };
  const resize = () => {
    close();
    button.hidden = !mobile.matches;
  };
  resize();
  mobile.addEventListener('change', resize);
  button.addEventListener('click', () => {
    const open = menu.classList.toggle('is-open');
    button.setAttribute('aria-expanded', String(open));
    button.textContent = open ? 'Close' : 'Menu';
  });
  menu.addEventListener('click', event => { if (event.target.closest('a')) close(); });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && menu.classList.contains('is-open')) { close(); button.focus(); }
  });
  document.addEventListener('click', event => { if (!header.contains(event.target)) close(); });
  document.addEventListener('focusin', event => { if (!header.contains(event.target)) close(); });
  let scheduled = false;
  const updateHeader = () => { header.classList.toggle('is-scrolled', scrollY > 40); scheduled = false; };
  window.addEventListener('scroll', () => {
    if (!scheduled) { scheduled = true; requestAnimationFrame(updateHeader); }
  }, { passive: true });
  updateHeader();
}
