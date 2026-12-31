/*
 * Feature: Shared interface interactions.
 * How it works: Handles reduced-motion reveals, confirmations, duplicate-submit protection, menus and error focus.
 */
// Shared interface. Step 1: reveal offscreen content while respecting reduced motion.

const motionPreference = matchMedia("(prefers-reduced-motion: reduce)");
const reveals = document.querySelectorAll(
  "[data-reveal], .stat-card, .dashboard-categories > a",
);
if ("IntersectionObserver" in window && !motionPreference.matches) {
  const observer = new IntersectionObserver(
    (entries) => {
      for (const entry of entries)
        if (entry.isIntersecting) {
          entry.target.classList.remove("reveal-pending");
          observer.unobserve(entry.target);
        }
    },
    { threshold: 0.08 },
  );
  reveals.forEach((element) => {
    // Only conceal offscreen content, so the first viewport stays ready to use.
    element.setAttribute("data-reveal", "");
    if (element.getBoundingClientRect().top > innerHeight) {
      element.classList.add("reveal-pending");
      const siblings = [...element.parentElement.children];
      element.style.setProperty(
        "--reveal-delay",
        `${(siblings.indexOf(element) % 3) * 65}ms`,
      );
      observer.observe(element);
    }
  });
  motionPreference.addEventListener("change", () => {
    if (motionPreference.matches) {
      reveals.forEach((element) => element.classList.remove("reveal-pending"));
      observer.disconnect();
    }
  });
}

// Step 2: restore submission controls when returning through browser history.
window.addEventListener("pageshow", () => {
  document.querySelectorAll("form[data-submitting]").forEach((form) => {
    delete form.dataset.submitting;
    form.removeAttribute("aria-busy");
    form.querySelectorAll('button[aria-busy="true"]').forEach((button) => {
      button.disabled = false;
      button.removeAttribute("aria-busy");
      if (button.dataset.originalLabel) {
        button.textContent = button.dataset.originalLabel;
        delete button.dataset.originalLabel;
      }
    });
  });
});

// Step 3: keep navigation keyboard-accessible and allow Escape to dismiss the mobile menu.
const menuToggle = document.querySelector('[data-dashboard-menu]') || document.querySelector('[data-menu-toggle]');
if (menuToggle) {
  const menu = document.getElementById(menuToggle.getAttribute('aria-controls'));
  const backdrop = document.querySelector('[data-dashboard-backdrop]');
  const closeMenu = () => {
    menu.classList.remove('is-open');
    menuToggle.setAttribute('aria-expanded', 'false');
    menuToggle.textContent = 'Menu';
    document.body.classList.remove('dashboard-nav-open');
    backdrop?.classList.remove('is-visible');
  };
  menuToggle.addEventListener('click', () => {
    const open = menu.classList.toggle('is-open');
    menuToggle.setAttribute('aria-expanded', String(open));
    menuToggle.textContent = open ? 'Close' : 'Menu';
    document.body.classList.toggle('dashboard-nav-open', open);
    backdrop?.classList.toggle('is-visible', open);
  });
  backdrop?.addEventListener('click', () => {
    closeMenu();
    menuToggle.focus();
  });
  menu.querySelectorAll('a').forEach(link => link.addEventListener('click', closeMenu));
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && menu.classList.contains('is-open')) {
      closeMenu();
      menuToggle.focus();
    }
  });
}


// Step 4: initialize submission feedback and validation announcements for rendered forms.
function initializeFormInterface(root = document) {
  root
    .querySelectorAll('form[method="POST"], form[method="post"]')
    .forEach((form) => {
      if (form.dataset.interfaceInitialized) return;
      form.dataset.interfaceInitialized = "true";
      form.addEventListener("submit", (event) => {
        if (event.defaultPrevented) return;
        const confirmField = form.dataset.confirmWhen
          ? form.elements.namedItem(form.dataset.confirmWhen) : null;
        const needsConfirmation = !form.dataset.confirmWhen || confirmField?.checked;
        if (form.dataset.confirm && needsConfirmation && !window.confirm(form.dataset.confirm)) {
          event.preventDefault();
          return;
        }
        if (form.dataset.submitting === "true") {
          event.preventDefault();
          return;
        }
        form.dataset.submitting = "true";
        form.setAttribute("aria-busy", "true");
        const button =
          event.submitter || form.querySelector('button[type="submit"]');
        if (button) {
          button.disabled = true;
          button.setAttribute("aria-busy", "true");
          button.dataset.originalLabel = button.textContent;
          button.textContent = 'Please wait...';
        }
      });
    });
  const formErrors = root.querySelector('[data-form-errors]');
  if (formErrors) {
    formErrors.querySelectorAll('[data-error-field]').forEach(error => {
      const fields = [...document.getElementsByName(error.dataset.errorField)];
      const field = fields.find(input => !input.closest('[inert]'));
      if (field) {
        field.setAttribute('aria-invalid', 'true');
        const description = field.getAttribute('aria-describedby');
        field.setAttribute('aria-describedby', [description, error.id].filter(Boolean).join(' '));
      }
    });
    formErrors.focus();
  }
}
initializeFormInterface();
document.addEventListener('minimates:auth-view', () => initializeFormInterface());
