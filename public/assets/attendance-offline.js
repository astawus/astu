/* IEMS offline attendance capture queue.
 * Queues one attendance register per browser account in localStorage, syncs it
 * idempotently with the server and never drops conflicted entries silently.
 */
(function () {
    'use strict';

    const form = document.querySelector('[data-attendance-form]');

    if (!form || form.getAttribute('data-locked') === '1') {
        return;
    }

    const syncUrl = form.getAttribute('data-sync-url') || '';
    const showUrlTemplate = form.getAttribute('data-session-show-url') || '';
    const queueScope = form.getAttribute('data-queue-scope') || 'default';
    const storageKey = 'iems.attendance.queue.v1.' + queueScope;
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? (csrfMeta.getAttribute('content') || '') : '';

    const connectionBadge = document.querySelector('[data-attendance-connection-badge]');
    const connectionStatus = document.querySelector('[data-attendance-connection-status]');
    const queueList = document.querySelector('[data-attendance-queue-list]');
    const queueEmpty = document.querySelector('[data-attendance-queue-empty]');
    const syncStatus = document.querySelector('[data-attendance-sync-status]');
    const conflictNotice = document.querySelector('[data-attendance-conflict-notice]');

    let queue = readQueue();
    let flushing = false;
    let submitting = false;

    function readQueue() {
        try {
            const raw = window.localStorage.getItem(storageKey);

            if (!raw) {
                return [];
            }

            const parsed = JSON.parse(raw);

            return Array.isArray(parsed) ? parsed : [];
        } catch (error) {
            return [];
        }
    }

    function persistQueue() {
        try {
            window.localStorage.setItem(storageKey, JSON.stringify(queue));

            return true;
        } catch (error) {
            announce('Browser storage is unavailable. Queued entries exist only until this page is closed.');
            showConflict('This browser could not save offline entries to local storage. Keep the page open until the connection returns.');

            return false;
        }
    }

    function announce(message) {
        if (syncStatus) {
            syncStatus.textContent = message;
        }
    }

    function showConflict(message) {
        if (!conflictNotice) {
            return;
        }

        conflictNotice.textContent = message;
        conflictNotice.classList.remove('d-none');
    }

    function hideConflict() {
        if (!conflictNotice) {
            return;
        }

        conflictNotice.textContent = '';
        conflictNotice.classList.add('d-none');
    }

    function isPending(item) {
        return item && item.status !== 'conflict' && item.status !== 'failed';
    }

    function formatSavedAt(value) {
        const date = new Date(value);

        return Number.isNaN(date.getTime()) ? 'recently' : date.toLocaleString();
    }

    function generateIdempotencyKey() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return 'att-' + window.crypto.randomUUID();
        }

        return 'att-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
    }

    function summaryLabel() {
        const summary = form.querySelector('[data-attendance-summary]');

        if (!summary) {
            return 'Attendance register';
        }

        return summary.textContent.replace(/\s+/g, ' ').trim() || 'Attendance register';
    }

    function collectPayload() {
        const sectionInput = form.querySelector('[name="section_id"]');
        const subjectInput = form.querySelector('[name="subject_id"]');
        const dateInput = form.querySelector('[name="date"]');
        const revisionInput = form.querySelector('[name="base_revision"]');
        const sessionInput = form.querySelector('[name="base_session_id"]');

        if (!sectionInput || !dateInput) {
            return null;
        }

        const statuses = {};

        form.querySelectorAll('input[type="radio"][name^="statuses["]:checked').forEach(function (input) {
            const match = input.name.match(/^statuses\[(\d+)\]$/);

            if (match) {
                statuses[match[1]] = input.value;
            }
        });

        if (Object.keys(statuses).length === 0) {
            return null;
        }

        const remarks = {};

        form.querySelectorAll('input[name^="remarks["]').forEach(function (input) {
            const match = input.name.match(/^remarks\[(\d+)\]$/);
            const value = input.value.trim();

            if (match && value !== '') {
                remarks[match[1]] = value;
            }
        });

        const subjectValue = subjectInput && subjectInput.value !== '' ? parseInt(subjectInput.value, 10) : null;
        const sessionValue = sessionInput && sessionInput.value !== '' ? parseInt(sessionInput.value, 10) : null;

        return {
            idempotency_key: generateIdempotencyKey(),
            base_revision: parseInt((revisionInput && revisionInput.value) || '0', 10) || 0,
            base_session_id: Number.isNaN(sessionValue) ? null : sessionValue,
            section_id: parseInt(sectionInput.value, 10),
            subject_id: Number.isNaN(subjectValue) ? null : subjectValue,
            date: dateInput.value,
            statuses: statuses,
            remarks: remarks,
        };
    }

    function sessionKeyFor(payload) {
        return payload.section_id + '|' + (payload.subject_id === null ? 'general' : payload.subject_id) + '|' + payload.date;
    }

    function buildItem(payload) {
        return {
            idempotency_key: payload.idempotency_key,
            sync_url: syncUrl,
            session_key: sessionKeyFor(payload),
            label: summaryLabel(),
            payload: payload,
            status: 'queued',
            message: '',
            saved_at: new Date().toISOString(),
        };
    }

    function enqueue(item) {
        queue = queue.filter(function (candidate) {
            return candidate.session_key !== item.session_key || !isPending(candidate);
        });
        queue.push(item);
        persistQueue();
        renderQueue();
    }

    function discardItem(idempotencyKey, label) {
        if (!window.confirm('Discard the offline entry for ' + label + '? This cannot be undone.')) {
            return;
        }

        queue = queue.filter(function (item) {
            return item.idempotency_key !== idempotencyKey;
        });
        persistQueue();
        renderQueue();
        announce('Discarded offline entry for ' + label + '.');
    }

    function renderQueue() {
        if (!queueList || !queueEmpty) {
            return;
        }

        queueList.replaceChildren();

        if (queue.length === 0) {
            queueEmpty.classList.remove('d-none');

            return;
        }

        queueEmpty.classList.add('d-none');

        queue.forEach(function (item) {
            const row = document.createElement('li');
            row.className = 'list-group-item px-0';

            const header = document.createElement('div');
            header.className = 'd-flex flex-wrap justify-content-between align-items-start gap-2';

            const label = document.createElement('div');
            label.className = 'fw-semibold';
            label.textContent = item.label;
            header.appendChild(label);

            const badge = document.createElement('span');
            const statusKey = item.status === 'conflict' ? 'amber' : (item.status === 'failed' ? 'red' : 'blue');
            badge.className = 'badge-soft ' + statusKey;
            badge.textContent = item.status === 'conflict' ? 'Conflict' : (item.status === 'failed' ? 'Needs review' : 'Queued');
            header.appendChild(badge);
            row.appendChild(header);

            const saved = document.createElement('div');
            saved.className = 'small text-muted';
            saved.textContent = 'Saved ' + formatSavedAt(item.saved_at) + ' on this device.';
            row.appendChild(saved);

            if (item.message) {
                const message = document.createElement('div');
                message.className = 'small mt-1';
                message.textContent = item.message;
                row.appendChild(message);
            }

            if (item.status === 'conflict' || item.status === 'failed') {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-sm btn-outline-danger mt-2';
                button.textContent = 'Discard offline entry';
                button.setAttribute('aria-label', 'Discard offline entry for ' + item.label);
                button.addEventListener('click', function () {
                    discardItem(item.idempotency_key, item.label);
                });
                row.appendChild(button);
            }

            queueList.appendChild(row);
        });
    }

    function updateConnectionStatus() {
        const online = navigator.onLine !== false;

        if (connectionBadge) {
            connectionBadge.textContent = online ? 'Online' : 'Offline';
            connectionBadge.className = 'badge-soft ' + (online ? 'green' : 'amber');
        }

        if (connectionStatus) {
            connectionStatus.textContent = online
                ? 'Connection available. Queued entries sync automatically in this browser.'
                : 'You are offline. Captures on this open page are saved in this browser on this device and sync when the connection returns.';
        }
    }

    function sendItem(item) {
        return window.fetch(item.sync_url || syncUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(item.payload),
        }).then(function (response) {
            return response.json().catch(function () {
                return {};
            }).then(function (body) {
                if (response.ok) {
                    return { outcome: 'ok', status: response.status, body: body };
                }

                if (response.status === 409) {
                    return { outcome: 'conflict', status: response.status, body: body };
                }

                if (response.status === 401 || response.status === 419) {
                    return { outcome: 'auth', status: response.status, body: body };
                }

                if (response.status >= 500) {
                    return { outcome: 'retry', status: response.status, body: body };
                }

                return { outcome: 'failed', status: response.status, body: body };
            });
        }).catch(function (error) {
            return {
                outcome: 'retry',
                status: 0,
                body: { message: error && error.message ? error.message : 'Network unavailable.' },
            };
        });
    }

    function applySyncedSession(item, session) {
        if (!session) {
            return;
        }

        const sectionInput = form.querySelector('[name="section_id"]');
        const subjectInput = form.querySelector('[name="subject_id"]');
        const dateInput = form.querySelector('[name="date"]');
        const revisionInput = form.querySelector('[name="base_revision"]');
        const sessionInput = form.querySelector('[name="base_session_id"]');
        const currentSection = sectionInput ? parseInt(sectionInput.value, 10) : null;
        const currentSubject = subjectInput && subjectInput.value !== '' ? parseInt(subjectInput.value, 10) : null;
        const currentDate = dateInput ? dateInput.value : null;

        if (item.payload.section_id === currentSection
            && item.payload.subject_id === currentSubject
            && item.payload.date === currentDate) {
            if (revisionInput && typeof session.revision === 'number') {
                revisionInput.value = String(session.revision);
            }

            if (sessionInput && session.id) {
                sessionInput.value = String(session.id);
            }
        }
    }

    function showRegisterAfterSave(session) {
        if (session && session.id && showUrlTemplate) {
            window.location.assign(showUrlTemplate.replace('__SESSION__', encodeURIComponent(String(session.id))));
        }
    }

    function flushQueue() {
        if (flushing || navigator.onLine === false || !queue.some(isPending)) {
            updateConnectionStatus();

            return Promise.resolve();
        }

        flushing = true;

        function finish() {
            flushing = false;
            updateConnectionStatus();
            renderQueue();
        }

        function next() {
            if (navigator.onLine === false) {
                finish();

                return Promise.resolve();
            }

            const item = queue.find(isPending);

            if (!item) {
                finish();

                return Promise.resolve();
            }

            return sendItem(item).then(function (result) {
                const body = result.body || {};

                if (result.outcome === 'ok') {
                    const session = body.data ? body.data.session : null;
                    queue = queue.filter(function (candidate) {
                        return candidate.idempotency_key !== item.idempotency_key;
                    });
                    persistQueue();
                    renderQueue();
                    applySyncedSession(item, session);
                    announce('Synced queued attendance for ' + item.label + (session && session.revision ? ' (revision ' + session.revision + ').' : '.'));

                    return next();
                }

                if (result.outcome === 'conflict') {
                    item.status = 'conflict';
                    item.message = body.message || 'The attendance register changed on the server. Reload the page and review your changes.';
                    persistQueue();
                    renderQueue();
                    showConflict('Conflict for ' + item.label + ': ' + item.message);

                    return next();
                }

                if (result.outcome === 'auth') {
                    item.message = 'Your sign-in session expired. Sign in again on this device to sync this entry.';
                    persistQueue();
                    renderQueue();
                    announce(item.message);
                    finish();

                    return Promise.resolve();
                }

                if (result.outcome === 'retry') {
                    item.message = 'Could not reach the server. Kept on this device for retry.';
                    persistQueue();
                    renderQueue();
                    announce(item.message);
                    finish();

                    return Promise.resolve();
                }

                item.status = 'failed';
                item.message = body.message || ('The server rejected this entry (status ' + result.status + ').');
                persistQueue();
                renderQueue();
                showConflict('Could not sync ' + item.label + ': ' + item.message);

                return next();
            });
        }

        return next();
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();

        if (submitting) {
            return;
        }

        hideConflict();

        const payload = collectPayload();

        if (!payload) {
            showConflict('Select a status for every student before saving attendance.');
            announce('Attendance was not saved.');

            return;
        }

        const item = buildItem(payload);

        if (navigator.onLine === false) {
            enqueue(item);
            announce('Saved offline on this device. It will sync when the connection returns.');

            return;
        }

        submitting = true;

        sendItem(item).then(function (result) {
            submitting = false;
            const body = result.body || {};

            if (result.outcome === 'ok') {
                const session = body.data ? body.data.session : null;
                applySyncedSession(item, session);
                announce('Attendance saved.');
                showRegisterAfterSave(session);

                return;
            }

            if (result.outcome === 'conflict') {
                showConflict(body.message || 'The attendance register changed on the server. Reload the page and review your changes.');
                announce('Attendance was not saved because of a conflict.');

                return;
            }

            if (result.outcome === 'auth') {
                item.message = 'Your sign-in session expired. Sign in again on this device to sync this entry.';
                enqueue(item);
                persistQueue();
                renderQueue();
                announce(item.message);
                showConflict(item.message);

                return;
            }

            if (result.outcome === 'retry') {
                item.message = 'The server could not be reached. Saved on this device and will retry when the connection returns.';
                enqueue(item);
                persistQueue();
                renderQueue();
                announce(item.message);

                return;
            }

            showConflict(body.message || ('Attendance could not be saved (status ' + result.status + ').'));
            announce('Attendance was not saved.');
        });
    });

    window.addEventListener('online', function () {
        updateConnectionStatus();
        flushQueue();
    });

    window.addEventListener('offline', function () {
        updateConnectionStatus();
    });

    updateConnectionStatus();
    renderQueue();

    if (navigator.onLine !== false) {
        flushQueue();
    }
})();
