(function () {
    'use strict';

    function statusLabel(value) {
        if (!value) {
            return 'Not attempted';
        }

        return value.replace(/_/g, ' ').replace(/^./, function (first) {
            return first.toUpperCase();
        });
    }

    function normalizeState(state) {
        return {
            completion_status: state.completion_status || null,
            success_status: state.success_status || null,
            score_raw: state.score_raw === undefined ? null : state.score_raw,
            score_min: state.score_min === undefined ? null : state.score_min,
            score_max: state.score_max === undefined ? null : state.score_max,
            lesson_location: state.lesson_location === undefined ? null : state.lesson_location,
            suspend_data: state.suspend_data === undefined ? null : state.suspend_data,
            session_time: state.session_time === undefined ? null : state.session_time
        };
    }

    function formatScore(raw, max) {
        if (raw === null || raw === undefined || raw === '') {
            return 'Not yet recorded';
        }

        return String(raw) + (max !== null && max !== undefined && max !== '' ? ' / ' + String(max) : '');
    }

    function init() {
        var frames = document.querySelectorAll('[data-package-player]');
        var csrfMeta = document.querySelector('meta[name="csrf-token"]');
        var csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

        Array.prototype.forEach.call(frames, function (frame) {
            var progressUrl = frame.getAttribute('data-progress-url') || '';
            var packageType = frame.getAttribute('data-package-type') || '';
            var panel = document.querySelector('[data-package-status-panel]');
            var statusEl = panel ? panel.querySelector('[data-package-status]') : null;
            var successEl = panel ? panel.querySelector('[data-package-success]') : null;
            var scoreEl = panel ? panel.querySelector('[data-package-score]') : null;
            var messageEl = panel ? panel.querySelector('[data-package-message]') : null;
            var pending = null;
            var lastPosted = '';
            var postTimer = null;

            function render(state) {
                if (statusEl && state.completion_status) {
                    statusEl.textContent = statusLabel(state.completion_status);
                }

                if (successEl && state.success_status) {
                    successEl.textContent = state.success_status === 'unknown' ? 'Not yet recorded' : statusLabel(state.success_status);
                }

                if (scoreEl) {
                    scoreEl.textContent = formatScore(state.score_raw, state.score_max);
                }
            }

            function save(immediate) {
                if (!progressUrl || !pending) {
                    return;
                }

                var payload = pending;
                var serialised = JSON.stringify(payload);

                if (serialised === lastPosted) {
                    return;
                }

                lastPosted = serialised;

                if (postTimer !== null) {
                    window.clearTimeout(postTimer);
                }

                postTimer = window.setTimeout(function () {
                    postTimer = null;

                    fetch(progressUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify(payload)
                    }).then(function (response) {
                        if (!response.ok) {
                            throw new Error('progress request failed');
                        }

                        return response.json();
                    }).then(function (data) {
                        render({
                            completion_status: data.completion_status,
                            success_status: data.success_status,
                            score_raw: data.score_raw,
                            score_max: data.score_max
                        });

                        if (messageEl) {
                            messageEl.textContent = data.completed ? 'Activity completed and saved.' : 'Progress saved.';
                        }
                    }).catch(function () {
                        lastPosted = '';

                        if (messageEl) {
                            messageEl.textContent = 'Progress could not be saved. Check your connection and try again.';
                        }
                    });
                }, immediate ? 0 : 800);
            }

            function requestState() {
                try {
                    if (frame.contentWindow) {
                        frame.contentWindow.postMessage({
                            channel: 'iems-package',
                            type: 'request-state'
                        }, '*');
                    }
                } catch (error) {
                    // Frame is not ready yet.
                }
            }

            window.addEventListener('message', function (event) {
                if (event.source !== frame.contentWindow) {
                    return;
                }

                var data = event.data;

                if (!data || data.channel !== 'iems-package' || data.kind !== packageType || !data.state) {
                    return;
                }

                pending = normalizeState(data.state);
                pending.source = packageType;
                render(pending);
                save(pending.completion_status === 'completed');
            });

            frame.addEventListener('load', requestState);
            requestState();
            window.setInterval(requestState, 10000);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
