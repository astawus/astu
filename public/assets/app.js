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

    function bulkSelection(form) {
        return Array.from(form.querySelectorAll('[data-bulk-select]')).filter(function (input) {
            return input instanceof HTMLInputElement && input.type === 'checkbox' && !input.disabled;
        });
    }

    function selectedBulkInputs(form) {
        return bulkSelection(form).filter(function (input) {
            return input.checked;
        });
    }

    function selectedBulkRows(form) {
        return selectedBulkInputs(form).map(function (input) {
            return input.closest('tr');
        }).filter(function (row) {
            return row !== null;
        });
    }

    function announceBulkStatus(form, message) {
        const status = form.querySelector('[data-bulk-status]');

        if (status) {
            status.textContent = message;
        }
    }

    function updateBulkFormState(form) {
        if (!form) {
            return;
        }

        const all = bulkSelection(form);
        const selected = selectedBulkInputs(form);
        const master = form.querySelector('[data-bulk-select-all]');

        if (master) {
            master.disabled = all.length === 0;
            master.checked = all.length > 0 && selected.length === all.length;
            master.indeterminate = selected.length > 0 && selected.length < all.length;
        }

        const count = form.querySelector('[data-bulk-count]');

        if (count) {
            count.textContent = selected.length + ' selected';
        }

        form.querySelectorAll('[data-bulk-action], [data-bulk-submit]').forEach(function (button) {
            button.disabled = selected.length === 0;
        });
    }

    function handleBulkAction(button) {
        const form = button.closest('[data-bulk-form]');

        if (!form) {
            return;
        }

        const kind = form.getAttribute('data-bulk-kind') || '';
        const action = button.getAttribute('data-bulk-action') || '';
        const rows = selectedBulkRows(form);

        if (rows.length === 0) {
            return;
        }

        if (kind === 'marks') {
            if (action === 'set-marks') {
                const input = form.querySelector('[data-bulk-marks-input]');
                const raw = input ? input.value.trim() : '';
                const value = Number(raw);
                const max = Number(button.getAttribute('data-bulk-max') || (input ? input.max : ''));
                const message = 'Enter a score between 0 and ' + max + '.';

                if (raw === '' || !Number.isFinite(value) || value < 0 || (Number.isFinite(max) && value > max)) {
                    if (input) {
                        input.setCustomValidity(message);
                        input.reportValidity();
                    }
                    announceBulkStatus(form, message);

                    return;
                }

                if (input) {
                    input.setCustomValidity('');
                }

                let applied = 0;

                rows.forEach(function (row) {
                    const marks = row.querySelector('[data-bulk-marks-field]');
                    const absent = row.querySelector('[data-bulk-absent-field]');

                    if (absent && !absent.disabled) {
                        absent.checked = false;
                    }
                    if (marks && !marks.disabled) {
                        marks.value = raw;
                        marks.dispatchEvent(new Event('input', { bubbles: true }));
                        marks.dispatchEvent(new Event('change', { bubbles: true }));
                        applied++;
                    }
                });

                announceBulkStatus(form, 'Score ' + raw + ' applied to ' + applied + ' selected student(s). Save marks to keep the changes.');

                return;
            }

            if (action === 'mark-absent') {
                let applied = 0;

                rows.forEach(function (row) {
                    const marks = row.querySelector('[data-bulk-marks-field]');
                    const absentField = row.querySelector('[data-bulk-absent-field]');

                    if (absentField && !absentField.disabled) {
                        absentField.checked = true;
                        absentField.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                    if (marks && !marks.disabled) {
                        marks.value = '';
                        marks.dispatchEvent(new Event('input', { bubbles: true }));
                        marks.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                    applied++;
                });

                announceBulkStatus(
                    form,
                    'Marked ' + applied + ' selected student(s) absent. Save marks to keep the changes.',
                );

                return;
            }
        }

        if (kind === 'attendance') {
            if (action === 'set-attendance-status') {
                const select = form.querySelector('[data-bulk-status-select]');
                const status = select ? select.value : '';
                let applied = 0;

                rows.forEach(function (row) {
                    const radio = Array.from(row.querySelectorAll('input[type="radio"][name^="statuses["]')).find(function (input) {
                        return input.value === status && !input.disabled;
                    });

                    if (radio) {
                        radio.checked = true;
                        radio.dispatchEvent(new Event('change', { bubbles: true }));
                        applied++;
                    }
                });

                announceBulkStatus(
                    form,
                    'Status set to ' + status.charAt(0).toUpperCase() + status.slice(1) + ' for ' + applied + ' selected student(s). Save attendance to keep the changes.',
                );

                return;
            }

            if (action === 'clear-attendance-remarks') {
                let applied = 0;

                rows.forEach(function (row) {
                    const remarks = row.querySelector('input[name^="remarks["]');

                    if (remarks && !remarks.disabled) {
                        remarks.value = '';
                        remarks.dispatchEvent(new Event('input', { bubbles: true }));
                        remarks.dispatchEvent(new Event('change', { bubbles: true }));
                        applied++;
                    }
                });

                announceBulkStatus(form, 'Remarks cleared for ' + applied + ' selected student(s). Save attendance to keep the changes.');
            }
        }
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
            const scope = markAll.closest('form') || document;

            scope.querySelectorAll('input[type="radio"][name^="statuses["]').forEach(function (input) {
                if (!input.disabled && input.value === status) {
                    input.checked = true;
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });

            return;
        }

        const bulkAction = target.closest('[data-bulk-action]');

        if (bulkAction) {
            handleBulkAction(bulkAction);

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

        if (control instanceof HTMLInputElement && control.matches('[data-bulk-select-all]')) {
            const form = control.closest('[data-bulk-form]');

            if (form) {
                bulkSelection(form).forEach(function (input) {
                    if (!input.disabled) {
                        input.checked = control.checked;
                    }
                });
                updateBulkFormState(form);
            }

            return;
        }

        if (control instanceof HTMLInputElement && control.matches('[data-bulk-select]')) {
            updateBulkFormState(control.closest('[data-bulk-form]'));

            return;
        }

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

    document.addEventListener('input', function (event) {
        const control = event.target;

        if (control instanceof HTMLInputElement && control.matches('[data-bulk-marks-input]')) {
            control.setCustomValidity('');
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
        document.querySelectorAll('[data-bulk-form]').forEach(updateBulkFormState);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initEnhancements);
    } else {
        initEnhancements();
    }
})();
