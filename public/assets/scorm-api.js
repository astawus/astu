(function () {
    'use strict';

    var initial = window.IEMS_SCORM_STATE && typeof window.IEMS_SCORM_STATE.state === 'object'
        ? window.IEMS_SCORM_STATE.state
        : {};

    function text(value) {
        return value === null || value === undefined ? '' : String(value);
    }

    function initialStatus() {
        if (initial.completion_status === 'completed') {
            if (initial.success_status === 'passed') {
                return 'passed';
            }

            if (initial.success_status === 'failed') {
                return 'failed';
            }

            return 'completed';
        }

        if (initial.completion_status === 'incomplete') {
            return 'incomplete';
        }

        return 'not attempted';
    }

    var committed = {
        'cmi.core.student_id': text(initial.student_id),
        'cmi.core.student_name': text(initial.student_name),
        'cmi.core.lesson_location': text(initial.lesson_location),
        'cmi.suspend_data': text(initial.suspend_data),
        'cmi.core.score.raw': text(initial.score_raw),
        'cmi.core.score.min': text(initial.score_min),
        'cmi.core.score.max': text(initial.score_max),
        'cmi.core.session_time': text(initial.session_time) || '00:00:00',
        'cmi.core.lesson_status': initialStatus(),
        'cmi.core.lesson_mode': 'normal',
        'cmi.core.credit': 'credit',
        'cmi.core.entry': initial.suspend_data ? 'resume' : 'ab-initio'
    };
    var values = {};
    var key;

    for (key in committed) {
        if (Object.prototype.hasOwnProperty.call(committed, key)) {
            values[key] = committed[key];
        }
    }

    var initialized = false;
    var postTimer = null;

    function numberOrNull(value) {
        if (value === null || value === undefined || value === '') {
            return null;
        }

        var number = Number(value);

        return isFinite(number) ? number : null;
    }

    function statusFields() {
        var status = values['cmi.core.lesson_status'];

        if (status === 'passed' || status === 'failed') {
            return {
                completion_status: 'completed',
                success_status: status
            };
        }

        if (status === 'completed') {
            if (initial.success_status === 'passed' || initial.success_status === 'failed') {
                return {
                    completion_status: 'completed',
                    success_status: initial.success_status
                };
            }

            return {
                completion_status: 'completed',
                success_status: null
            };
        }

        if (status === 'incomplete' || status === 'browsed') {
            return {
                completion_status: 'incomplete',
                success_status: null
            };
        }

        return {
            completion_status: 'not_attempted',
            success_status: null
        };
    }

    function snapshot() {
        var fields = statusFields();

        return {
            completion_status: fields.completion_status,
            success_status: fields.success_status,
            score_raw: numberOrNull(values['cmi.core.score.raw']),
            score_min: numberOrNull(values['cmi.core.score.min']),
            score_max: numberOrNull(values['cmi.core.score.max']),
            lesson_location: text(values['cmi.core.lesson_location']),
            suspend_data: text(values['cmi.suspend_data']),
            session_time: text(values['cmi.core.session_time'])
        };
    }

    function postNow() {
        try {
            if (window.parent && window.parent !== window) {
                window.parent.postMessage({
                    channel: 'iems-package',
                    kind: 'scorm',
                    state: snapshot()
                }, '*');
            }
        } catch (error) {
            // Parent may already be unloading.
        }
    }

    function schedulePost() {
        if (postTimer !== null) {
            window.clearTimeout(postTimer);
        }

        postTimer = window.setTimeout(function () {
            postTimer = null;
            postNow();
        }, 250);
    }

    window.API = {
        LMSInitialize: function () {
            if (initialized) {
                return 'false';
            }

            initialized = true;

            return 'true';
        },
        LMSFinish: function () {
            if (!initialized) {
                return 'false';
            }

            postNow();
            initialized = false;

            return 'true';
        },
        LMSCommit: function () {
            if (!initialized) {
                return 'false';
            }

            postNow();

            return 'true';
        },
        LMSGetValue: function (element) {
            if (!initialized) {
                return '';
            }

            var name = text(element);

            return Object.prototype.hasOwnProperty.call(values, name) ? values[name] : '';
        },
        LMSSetValue: function (element, value) {
            if (!initialized) {
                return 'false';
            }

            var name = text(element);
            var next = text(value);

            if (name === 'cmi.core.lesson_status' && next === 'not attempted') {
                next = 'not attempted';
            }

            values[name] = next;
            schedulePost();

            return 'true';
        },
        LMSGetLastError: function () {
            return '0';
        },
        LMSGetErrorString: function () {
            return 'No error';
        },
        LMSGetDiagnostic: function () {
            return '';
        }
    };

    window.addEventListener('message', function (event) {
        if (event.source !== window.parent) {
            return;
        }

        var data = event.data;

        if (!data || data.channel !== 'iems-package' || data.type !== 'request-state') {
            return;
        }

        postNow();
    });

    window.addEventListener('pagehide', function () {
        if (initialized) {
            postNow();
        }
    });
    window.addEventListener('beforeunload', function () {
        if (initialized) {
            postNow();
        }
    });
})();
