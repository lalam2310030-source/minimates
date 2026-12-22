document.querySelectorAll('[data-acknowledgement-form]').forEach(form => {
    form.addEventListener('submit', event => {
        // Shared interface.js owns validation feedback, repeat protection and history restoration.
        if (event.defaultPrevented) return;
        const button = form.querySelector('button[type="submit"]');
        button.textContent = 'Recording acknowledgement…';
    });
});
