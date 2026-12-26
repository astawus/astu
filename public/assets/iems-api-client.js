/* IEMS API v1 client SDK (browser and modern JavaScript runtimes).
 * Zero dependencies. Every operation in /api/v1/openapi.json is available as a
 * named method and through api.operation(operationId, options).
 */
(function (root, factory) {
    'use strict';

    const sdk = factory();

    if (typeof module === 'object' && module.exports) {
        module.exports = sdk;
    } else {
        root.IemsApi = sdk;
    }
})(typeof globalThis !== 'undefined' ? globalThis : this, function () {
    'use strict';

    const SDK_VERSION = '1.0.0';

    const OPERATIONS = Object.freeze({
        academicGradeLevels: { method: 'GET', path: '/academic/grade-levels' },
        academicSubjects: { method: 'GET', path: '/academic/subjects' },
        academicYears: { method: 'GET', path: '/academic/years' },
        analyticsOverview: { method: 'GET', path: '/analytics/overview' },
        attendanceSessionsShow: { method: 'GET', path: '/attendance/sessions/{session}' },
        attendanceStudentsShow: { method: 'GET', path: '/attendance/students/{student}' },
        attendanceSync: { method: 'POST', path: '/attendance/sync' },
        authLogin: { method: 'POST', path: '/auth/login' },
        authLogout: { method: 'POST', path: '/auth/logout' },
        authLogoutAll: { method: 'POST', path: '/auth/logout-all' },
        authMe: { method: 'GET', path: '/auth/me' },
        authTokensDestroy: { method: 'DELETE', path: '/auth/tokens/{token}' },
        authTokensIndex: { method: 'GET', path: '/auth/tokens' },
        examsIndex: { method: 'GET', path: '/exams' },
        examsShow: { method: 'GET', path: '/exams/{exam}' },
        financeInvoicesIndex: { method: 'GET', path: '/finance/invoices' },
        financeInvoicesShow: { method: 'GET', path: '/finance/invoices/{invoice}' },
        financePaymentsIndex: { method: 'GET', path: '/finance/payments' },
        financePaymentsReject: { method: 'POST', path: '/finance/payments/{payment}/reject' },
        financePaymentsReleaseReference: { method: 'POST', path: '/finance/payments/{payment}/release-reference' },
        financePaymentsStore: { method: 'POST', path: '/finance/invoices/{invoice}/payments' },
        financePaymentsVerify: { method: 'POST', path: '/finance/payments/{payment}/verify' },
        health: { method: 'GET', path: '/health' },
        libraryLoansIndex: { method: 'GET', path: '/library/loans' },
        libraryLoansShow: { method: 'GET', path: '/library/loans/{loan}' },
        libraryTitlesIndex: { method: 'GET', path: '/library/titles' },
        libraryTitlesShow: { method: 'GET', path: '/library/titles/{title}' },
        lmsCoursesIndex: { method: 'GET', path: '/lms/courses' },
        lmsCoursesShow: { method: 'GET', path: '/lms/courses/{course}' },
        openapi: { method: 'GET', path: '/openapi.json' },
        portalParentAttendance: { method: 'GET', path: '/portal/parent/children/{student}/attendance' },
        portalParentChildren: { method: 'GET', path: '/portal/parent/children' },
        portalParentInvoicesIndex: { method: 'GET', path: '/portal/parent/children/{student}/invoices' },
        portalParentInvoicesInitiate: { method: 'POST', path: '/portal/parent/children/{student}/invoices/{invoice}/payments/initiate' },
        portalParentInvoicesPay: { method: 'POST', path: '/portal/parent/children/{student}/invoices/{invoice}/payments' },
        portalParentLibraryLoans: { method: 'GET', path: '/portal/parent/children/{student}/library-loans' },
        portalParentResults: { method: 'GET', path: '/portal/parent/children/{student}/results' },
        portalStudentAttendance: { method: 'GET', path: '/portal/student/attendance' },
        portalStudentCourses: { method: 'GET', path: '/portal/student/courses' },
        portalStudentInvoicesIndex: { method: 'GET', path: '/portal/student/invoices' },
        portalStudentInvoicesInitiate: { method: 'POST', path: '/portal/student/invoices/{invoice}/payments/initiate' },
        portalStudentInvoicesPay: { method: 'POST', path: '/portal/student/invoices/{invoice}/payments' },
        portalStudentInvoicesShow: { method: 'GET', path: '/portal/student/invoices/{invoice}' },
        portalStudentLibraryLoans: { method: 'GET', path: '/portal/student/library-loans' },
        portalStudentProfile: { method: 'GET', path: '/portal/student/profile' },
        portalStudentResults: { method: 'GET', path: '/portal/student/results' },
        schoolShow: { method: 'GET', path: '/school' },
        smsLogsIndex: { method: 'GET', path: '/sms/logs' },
        smsOutboxIndex: { method: 'GET', path: '/sms/outbox' },
        smsOutboxShow: { method: 'GET', path: '/sms/outbox/{outbox}' },
        staffIndex: { method: 'GET', path: '/staff' },
        studentsIndex: { method: 'GET', path: '/students' },
        studentsResults: { method: 'GET', path: '/students/{student}/results' },
        studentsShow: { method: 'GET', path: '/students/{student}' },
        teachersIndex: { method: 'GET', path: '/teachers' },
    });

    function IemsApiError(message, status, body, response) {
        this.name = 'IemsApiError';
        this.message = message || 'IEMS API request failed';
        this.status = typeof status === 'number' ? status : 0;
        this.body = body === undefined ? null : body;
        this.response = response || null;

        if (Error.captureStackTrace) {
            Error.captureStackTrace(this, IemsApiError);
        }
    }

    IemsApiError.prototype = Object.create(Error.prototype);
    IemsApiError.prototype.constructor = IemsApiError;

    function defaultBaseUrl() {
        if (typeof document !== 'undefined') {
            const manifestLink = document.querySelector('link[rel="manifest"]');

            if (manifestLink && manifestLink.href) {
                return new URL('api/v1/', new URL('./', manifestLink.href)).href;
            }
        }

        return '/api/v1';
    }

    function hasHeader(headers, name) {
        return Object.keys(headers).some(function (key) {
            return key.toLowerCase() === name.toLowerCase();
        });
    }

    function setHeaderIfMissing(headers, name, value) {
        if (value !== undefined && value !== null && value !== '' && !hasHeader(headers, name)) {
            headers[name] = String(value);
        }
    }

    function appendQuery(url, query) {
        if (!query || typeof query !== 'object') {
            return url;
        }

        const search = new URLSearchParams();

        Object.keys(query).sort().forEach(function (key) {
            const value = query[key];

            if (value === undefined || value === null) {
                return;
            }

            if (Array.isArray(value)) {
                value.forEach(function (item) {
                    if (item !== undefined && item !== null) {
                        search.append(key, String(item));
                    }
                });

                return;
            }

            search.append(key, String(value));
        });

        const serialized = search.toString();

        if (serialized === '') {
            return url;
        }

        return url + (url.indexOf('?') === -1 ? '?' : '&') + serialized;
    }

    function resolvePath(path, params) {
        params = params || {};

        const resolved = path.replace(/\{([A-Za-z0-9_]+)\}/g, function (match, name) {
            if (params[name] === undefined || params[name] === null || params[name] === '') {
                throw new IemsApiError('Missing required path parameter: ' + name, 0, null);
            }

            return encodeURIComponent(String(params[name]));
        });

        if (/\{[A-Za-z0-9_]+\}/.test(resolved)) {
            throw new IemsApiError('Unresolved path parameter in ' + path, 0, null);
        }

        return resolved;
    }

    function parseResponseBody(text, contentType) {
        if (!text) {
            return null;
        }

        if (contentType.indexOf('json') !== -1) {
            try {
                return JSON.parse(text);
            } catch (error) {
                return text;
            }
        }

        try {
            return JSON.parse(text);
        } catch (error) {
            return text;
        }
    }

    function IemsApi(options) {
        if (!(this instanceof IemsApi)) {
            return new IemsApi(options);
        }

        options = options || {};

        this.baseUrl = String(options.baseUrl || defaultBaseUrl()).replace(/\/+$/, '');
        this.token = options.token || null;
        this.schoolId = options.schoolId === undefined || options.schoolId === null ? null : String(options.schoolId);
        this.headers = options.headers ? Object.assign({}, options.headers) : {};
        this.timeout = typeof options.timeout === 'number' && options.timeout > 0 ? options.timeout : 0;
        this.fetch = options.fetch || (typeof fetch === 'function' ? fetch.bind(globalThis) : null);
    }

    IemsApi.prototype.setToken = function (token) {
        this.token = token || null;

        return this;
    };

    IemsApi.prototype.setSchoolId = function (schoolId) {
        this.schoolId = schoolId === undefined || schoolId === null ? null : String(schoolId);

        return this;
    };

    IemsApi.prototype.getToken = function () {
        return this.token;
    };

    IemsApi.prototype.request = function (method, path, options) {
        options = options || {};

        if (!this.fetch) {
            return Promise.reject(new IemsApiError('No fetch implementation is available.', 0, null));
        }

        let resolvedPath;

        try {
            resolvedPath = resolvePath(path.charAt(0) === '/' ? path : '/' + path, options.params);
        } catch (error) {
            return Promise.reject(error);
        }

        const url = appendQuery(this.baseUrl + resolvedPath, options.query);
        const headers = Object.assign({}, this.headers, options.headers || {});
        const token = options.token !== undefined ? options.token : this.token;
        const schoolId = options.schoolId !== undefined ? options.schoolId : this.schoolId;
        const hasBody = options.body !== undefined;

        setHeaderIfMissing(headers, 'Accept', 'application/json');
        setHeaderIfMissing(headers, 'Content-Type', hasBody ? 'application/json' : null);
        setHeaderIfMissing(headers, 'Authorization', token ? 'Bearer ' + token : null);
        setHeaderIfMissing(headers, 'X-School-Id', schoolId);

        const requestOptions = {
            method: String(method || 'GET').toUpperCase(),
            headers: headers,
            credentials: options.credentials || 'same-origin',
        };

        if (hasBody) {
            requestOptions.body = JSON.stringify(options.body);
        }

        let timeoutId = null;
        let timedOut = false;

        if (this.timeout > 0 && typeof AbortController !== 'undefined') {
            const controller = new AbortController();
            requestOptions.signal = controller.signal;
            timeoutId = setTimeout(function () {
                timedOut = true;
                controller.abort();
            }, this.timeout);
        }

        return this.fetch(url, requestOptions)
            .catch(function (error) {
                if (error instanceof IemsApiError) {
                    throw error;
                }

                if (timedOut) {
                    throw new IemsApiError('Request timed out after ' + this.timeout + ' ms.', 0, null);
                }

                throw new IemsApiError(error && error.message ? error.message : 'Network request failed.', 0, null);
            }.bind(this))
            .then(function (response) {
                return response.text().then(function (text) {
                    const contentType = (response.headers && response.headers.get
                        ? response.headers.get('content-type')
                        : '') || '';
                    const body = parseResponseBody(text, contentType.toLowerCase());

                    if (!response.ok) {
                        const message = body && typeof body === 'object' && (body.message || body.error)
                            ? String(body.message || body.error)
                            : 'Request failed with status ' + response.status + '.';

                        throw new IemsApiError(message, response.status, body, response);
                    }

                    return body;
                });
            })
            .finally(function () {
                if (timeoutId !== null) {
                    clearTimeout(timeoutId);
                }
            });
    };

    IemsApi.prototype.operation = function (operationId, options) {
        const operation = OPERATIONS[operationId];

        if (!operation) {
            return Promise.reject(new IemsApiError('Unknown API operation: ' + operationId, 0, null));
        }

        return this.request(operation.method, operation.path, options).then(function (data) {
            if (operationId === 'authLogin' && data && data.token) {
                this.token = data.token;
            }

            if (operationId === 'authLogout' || operationId === 'authLogoutAll') {
                this.token = null;
            }

            return data;
        }.bind(this));
    };

    Object.keys(OPERATIONS).forEach(function (operationId) {
        IemsApi.prototype[operationId] = function (options) {
            return this.operation(operationId, options);
        };
    });

    IemsApi.version = SDK_VERSION;
    IemsApi.operations = OPERATIONS;
    IemsApi.IemsApiError = IemsApiError;
    IemsApi.IemsApi = IemsApi;

    return IemsApi;
});
