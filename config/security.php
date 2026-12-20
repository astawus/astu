<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy reporting
    |--------------------------------------------------------------------------
    |
    | Browsers post policy violations to the same-origin report endpoint. The
    | endpoint has no session or CSRF token, is rate limited per IP, caps the
    | payload/entry count, and writes whitelisted fields to a dedicated log
    | channel rather than the database or audit log.
    |
    */

    'csp' => [
        'report_path' => '/security/csp-report',
        'report_group' => 'csp-endpoint',
        'report_only' => filter_var(env('CSP_REPORT_ONLY', false), FILTER_VALIDATE_BOOL),
        'reports_per_minute' => 60,
        'max_body_bytes' => 65536,
        'max_reports_per_payload' => 20,
        'log_channel' => 'csp',
    ],

];
