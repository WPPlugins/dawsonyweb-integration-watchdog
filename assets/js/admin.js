(() => {
    'use strict';
    // Ask before switching a webhook back on: missed deliveries are not resent.
    document.querySelectorAll('form[data-dwiw-confirm]').forEach(form => {
        form.addEventListener('submit', event => {
            if (!window.confirm(form.dataset.dwiwConfirm)) event.preventDefault();
        });
    });
    // Delivery addresses can carry keys, so only the host shows until asked.
    document.querySelectorAll('[data-dwiw-reveal]').forEach(button => {
        button.addEventListener('click', () => {
            const address = button.nextElementSibling;
            if (!address) return;
            address.hidden = false;
            button.hidden = true;
        });
    });
})();
