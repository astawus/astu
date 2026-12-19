(function () {
    'use strict';

    const sidebarToggles = document.querySelectorAll('[data-sidebar-toggle]');

    function setSidebarOpen(open) {
        document.body.classList.toggle('sidebar-open', open);

        sidebarToggles.forEach(function (button) {
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }

    function confirmAction(element) {
        const message = element.getAttribute('data-confirm');

        return message ? window.confirm(message) : true;
    }

    document.addEventListener('click', function (event) {
        const target = event.target instanceof Element ? event.target : null;

        if (!target) {
            return;
        }

        const printButton = target.closest('[data-print]');

        if (printButton) {
            event.preventDefault();
            window.print();

            return;
        }

        if (target.closest('[data-sidebar-toggle]')) {
            setSidebarOpen(!document.body.classList.contains('sidebar-open'));

            return;
        }

        if (target.closest('[data-sidebar-close]')) {
            setSidebarOpen(false);

            return;
        }

        const markAll = target.closest('[data-mark-all]');

        if (markAll) {
            const status = markAll.getAttribute('data-mark-all');

            document.querySelectorAll('input[type="radio"][value="' + status + '"]').forEach(function (input) {
                if (!input.disabled) {
                    input.checked = true;
                }
            });

            return;
        }

        const confirmButton = target.closest('[data-confirm]');

        if (confirmButton && confirmButton.tagName !== 'FORM' && !confirmAction(confirmButton)) {
            event.preventDefault();
        }
    });

    document.addEventListener('submit', function (event) {
        const form = event.target;

        if (form.matches('form[data-confirm]') && !confirmAction(form)) {
            event.preventDefault();

            return;
        }

        if (form.matches('form[data-verify-search]')) {
            event.preventDefault();

            const number = form.querySelector('[name="number"]');
            const base = (form.getAttribute('data-verify-search') || '').replace(/\/$/, '');

            if (number && number.value.trim() !== '' && base !== '') {
                window.location.assign(base + '/' + encodeURIComponent(number.value.trim()));
            }
        }
    });

    document.addEventListener('change', function (event) {
        const control = event.target;

        if (!(control instanceof HTMLSelectElement)) {
            return;
        }

        if (control.matches('[data-auto-submit]') && control.form) {
            control.form.submit();
        }

        if (control.matches('[data-refund-payment]')) {
            const form = document.getElementById(control.getAttribute('data-refund-form') || 'refundForm');
            const base = (control.getAttribute('data-refund-base') || '').replace(/\/$/, '');

            if (form && base !== '' && control.value !== '') {
                form.action = base + '/' + encodeURIComponent(control.value) + '/refunds';
            }
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && document.body.classList.contains('sidebar-open')) {
            setSidebarOpen(false);

            const toggle = document.querySelector('[data-sidebar-toggle]');

            if (toggle) {
                toggle.focus();
            }
        }
    });
})();
