document.addEventListener('DOMContentLoaded', () => {
    const dialog = document.querySelector('[data-selection-dialog]');
    if (dialog && typeof dialog.showModal === 'function') {
        let trigger;
        document.querySelectorAll('[data-selection-open]').forEach(link => {
            link.addEventListener('click', event => {
                event.preventDefault();
                trigger = link;
                dialog.querySelector('[data-selection-provider]').textContent = link.dataset.provider;
                dialog.querySelector('[data-selection-price]').textContent = link.dataset.price;
                dialog.querySelector('form').action = link.dataset.action;
                dialog.showModal();
            });
        });
        dialog.querySelector('[data-selection-cancel]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                event.preventDefault();
                dialog.close();
            }
        });
        dialog.addEventListener('close', () => trigger?.focus());
    }
    document.querySelectorAll('[data-selection-form]').forEach(form => {
        form.addEventListener('submit', event => {
            // Shared interface.js owns duplicate-submit protection and history restoration.
            if (!event.defaultPrevented) {
                form.querySelector('[type="submit"]').textContent = 'Selecting provider…';
            }
        });
    });
});
