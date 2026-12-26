(function () {
    'use strict';

    const sidebarToggles = document.querySelectorAll('[data-sidebar-toggle]');
    const sidebar = document.getElementById('app-sidebar');
    const sidebarFocusableSelector = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

    function sidebarFocusableElements() {
        if (!sidebar) {
            return [];
        }

        return Array.from(sidebar.querySelectorAll(sidebarFocusableSelector)).filter(function (element) {
            return !element.hasAttribute('hidden') && element.getClientRects().length > 0;
        });
    }

    function setSidebarOpen(open, restoreFocus) {
        const wasOpen = document.body.classList.contains('sidebar-open');

        document.body.classList.toggle('sidebar-open', open);

        sidebarToggles.forEach(function (button) {
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
        });

        if (sidebar) {
            if (open) {
                sidebar.setAttribute('role', 'dialog');
                sidebar.setAttribute('aria-modal', 'true');
            } else {
                sidebar.removeAttribute('role');
                sidebar.removeAttribute('aria-modal');
            }
        }

        if (open && !wasOpen) {
            const focusable = sidebarFocusableElements();

            if (focusable.length > 0) {
                focusable[0].focus();
            }
        } else if (!open && wasOpen && restoreFocus) {
            const toggle = sidebarToggles[0];

            if (toggle) {
                toggle.focus();
            }
        }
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
            const isOpen = document.body.classList.contains('sidebar-open');

            setSidebarOpen(!isOpen, isOpen);

            return;
        }

        if (target.closest('[data-sidebar-close]')) {
            setSidebarOpen(false, true);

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
            setSidebarOpen(false, true);

            return;
        }

        if (event.key !== 'Tab' || !document.body.classList.contains('sidebar-open') || !sidebar) {
            return;
        }

        const focusable = sidebarFocusableElements();

        if (focusable.length === 0) {
            event.preventDefault();

            return;
        }

        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        const active = document.activeElement;

        if (!sidebar.contains(active)) {
            event.preventDefault();
            first.focus();
        } else if (event.shiftKey && active === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && active === last) {
            event.preventDefault();
            first.focus();
        }
    });

    function normalizeLabel(element) {
        return (element.textContent || '').replace(/\s+/g, ' ').trim();
    }

    function tableHeaderLabels(table) {
        const headerRow = table.querySelector('thead tr');

        if (!headerRow) {
            return [];
        }

        return Array.from(headerRow.children)
            .filter(function (cell) {
                return cell.matches('th, td');
            })
            .map(normalizeLabel);
    }

    function applyResponsiveTableLabels(table) {
        const labels = tableHeaderLabels(table);

        if (labels.length < 2 || labels.every(function (label) { return label === ''; })) {
            return;
        }

        table.classList.add('iems-mobile-table');

        Array.from(table.querySelectorAll('tbody tr, tfoot tr')).filter(function (row) {
            return row.closest('table') === table;
        }).forEach(function (row) {
            const cells = Array.from(row.children).filter(function (cell) {
                return cell.matches('td, th');
            });

            if (cells.length === 1 && cells[0].hasAttribute('colspan')) {
                cells[0].classList.add('iems-mobile-empty');

                return;
            }

            cells.forEach(function (cell, index) {
                if (cell.hasAttribute('colspan') || !labels[index] || cell.hasAttribute('data-label')) {
                    return;
                }

                cell.setAttribute('data-label', labels[index]);
            });
        });
    }

    function scrollRegionLabel(wrapper) {
        const table = wrapper.querySelector('table');
        const caption = table ? table.querySelector('caption') : null;

        if (caption && normalizeLabel(caption) !== '') {
            return normalizeLabel(caption);
        }

        if (table && table.getAttribute('aria-label')) {
            return table.getAttribute('aria-label');
        }

        const card = wrapper.closest('.card');
        const header = card ? card.querySelector('.card-header') : null;

        if (header && normalizeLabel(header) !== '') {
            return normalizeLabel(header) + ' (scrollable)';
        }

        return 'Scrollable content';
    }

    function syncScrollableRegions() {
        document.querySelectorAll('.table-responsive').forEach(function (wrapper) {
            const overflowing = wrapper.scrollWidth > wrapper.clientWidth + 1;

            if (overflowing) {
                if (!wrapper.hasAttribute('tabindex')) {
                    wrapper.setAttribute('tabindex', '0');
                    wrapper.setAttribute('data-iems-scroll-region', 'true');
                }

                if (!wrapper.hasAttribute('role')) {
                    wrapper.setAttribute('role', 'region');
                }

                if (!wrapper.hasAttribute('aria-label') && !wrapper.hasAttribute('aria-labelledby')) {
                    wrapper.setAttribute('aria-label', scrollRegionLabel(wrapper));
                }
            } else if (wrapper.getAttribute('data-iems-scroll-region') === 'true') {
                wrapper.removeAttribute('tabindex');
                wrapper.removeAttribute('role');
                wrapper.removeAttribute('aria-label');
                wrapper.removeAttribute('data-iems-scroll-region');
            }
        });
    }

    function enhanceResponsiveTables() {
        document.querySelectorAll('.table-responsive').forEach(function (wrapper) {
            const table = wrapper.querySelector('table.table');

            if (table && !table.hasAttribute('data-no-mobile-table')) {
                applyResponsiveTableLabels(table);
            }
        });

        syncScrollableRegions();
    }

    function registerServiceWorker() {
        const manifestLink = document.querySelector('link[rel="manifest"]');

        if (!manifestLink || !('serviceWorker' in navigator)) {
            return;
        }

        const serviceWorkerUrl = new URL('sw.js', manifestLink.href).href;
        const scopeUrl = new URL('./', manifestLink.href).href;

        navigator.serviceWorker.register(serviceWorkerUrl, { scope: scopeUrl }).catch(function () {
            // Offline support is an enhancement; normal browsing continues if registration fails.
        });
    }

    let scrollRegionTimer = null;

    window.addEventListener('resize', function () {
        window.clearTimeout(scrollRegionTimer);
        scrollRegionTimer = window.setTimeout(syncScrollableRegions, 150);
    });

    function initEnhancements() {
        registerServiceWorker();
        enhanceResponsiveTables();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initEnhancements);
    } else {
        initEnhancements();
    }
})();
