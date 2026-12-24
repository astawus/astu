(function () {
    'use strict';

    if (!window.H5P) {
        return;
    }

    var state = {
        completion_status: 'not_attempted',
        success_status: null,
        score_raw: null,
        score_min: null,
        score_max: null,
        suspend_data: null,
        session_time: null
    };
    var lastPosted = '';

    function numeric(value) {
        if (value === null || value === undefined || value === '') {
            return null;
        }

        var number = Number(value);

        return isFinite(number) ? number : null;
    }

    function readState() {
        var instance = window.H5P.instances && window.H5P.instances[0];

        if (instance && typeof instance.getCurrentState === 'function') {
            try {
                var current = instance.getCurrentState();

                if (current !== undefined && current !== null) {
                    state.suspend_data = JSON.stringify(current);
                }
            } catch (error) {
                // Content without serialisable state continues without suspend data.
            }
        }

        return state;
    }

    function snapshot() {
        var current = readState();

        return {
            completion_status: current.completion_status,
            success_status: current.success_status,
            score_raw: numeric(current.score_raw),
            score_min: numeric(current.score_min),
            score_max: numeric(current.score_max),
            suspend_data: current.suspend_data,
            session_time: current.session_time
        };
    }

    function post(force) {
        var payload = snapshot();
        var serialised = JSON.stringify(payload);

        if (!force && serialised === lastPosted) {
            return;
        }

        lastPosted = serialised;

        try {
            if (window.parent && window.parent !== window) {
                window.parent.postMessage({
                    channel: 'iems-package',
                    kind: 'h5p',
                    state: payload
                }, '*');
            }
        } catch (error) {
            // Parent may already be unloading.
        }
    }

    function verbOf(event) {
        if (event && typeof event.getVerb === 'function') {
            var verb = event.getVerb();

            if (typeof verb === 'string' && verb !== '') {
                return verb;
            }
        }

        var statement = event && event.data && event.data.statement ? event.data.statement : {};
        var id = statement.verb && statement.verb.id ? String(statement.verb.id) : '';

        return id.indexOf('/') >= 0 ? id.split('/').pop() : id;
    }

    function onXapi(event) {
        var verb = verbOf(event);
        var statement = event && event.data && event.data.statement ? event.data.statement : {};
        var result = statement.result || {};
        var score = result.score || {};
        var raw = typeof event.getScore === 'function' ? event.getScore() : score.raw;
        var max = typeof event.getMaxScore === 'function' ? event.getMaxScore() : score.max;

        if (numeric(raw) !== null) {
            state.score_raw = numeric(raw);
        }

        if (numeric(score.min) !== null) {
            state.score_min = numeric(score.min);
        }

        if (numeric(max) !== null) {
            state.score_max = numeric(max);
        }

        if (typeof result.duration === 'string' && result.duration !== '') {
            state.session_time = result.duration;
        }

        if (verb === 'completed' || verb === 'passed' || verb === 'failed' || verb === 'mastered') {
            state.completion_status = 'completed';

            if (verb === 'passed' || verb === 'mastered') {
                state.success_status = 'passed';
            } else if (verb === 'failed') {
                state.success_status = 'failed';
            } else if (result.success === true) {
                state.success_status = 'passed';
            } else if (result.success === false) {
                state.success_status = 'failed';
            }
        } else if (verb === 'answered' || verb === 'progressed' || verb === 'interacted' || verb === 'attempted') {
            if (state.completion_status !== 'completed') {
                state.completion_status = 'incomplete';
            }
        }

        post(true);
    }

    if (window.H5P.externalDispatcher && typeof window.H5P.externalDispatcher.on === 'function') {
        window.H5P.externalDispatcher.on('xAPI', onXapi);
    }

    window.addEventListener('message', function (event) {
        if (event.source !== window.parent) {
            return;
        }

        var data = event.data;

        if (!data || data.channel !== 'iems-package' || data.type !== 'request-state') {
            return;
        }

        post(true);
    });

    window.addEventListener('pagehide', function () {
        post(true);
    });
    window.addEventListener('beforeunload', function () {
        post(true);
    });

    window.setInterval(function () {
        post(false);
    }, 5000);

    if (typeof window.H5P.init === 'function') {
        window.H5P.preventInit = false;
        window.H5P.init(document.body);
    }
})();
