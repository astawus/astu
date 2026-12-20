<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted reverse proxies
    |--------------------------------------------------------------------------
    |
    | Comma-separated proxy IP addresses whose X-Forwarded-* headers Laravel
    | may trust for scheme, host and client IP detection. Set this when the
    | application runs behind a TLS-terminating reverse proxy so HTTPS
    | requests are recognized and HSTS is emitted. Leave empty when the
    | application receives traffic directly. Avoid "*" except in controlled
    | single-proxy setups.
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
