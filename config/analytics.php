<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Analytics summary cache TTL (seconds)
    |--------------------------------------------------------------------------
    |
    | Heavy Monitoring & Evaluation dashboard aggregates (enrolment groups,
    | attendance rates, subject performance, finance totals, LMS counts and
    | at-risk students) are cached per school, year and year-version for this
    | many seconds. Set to 0 to disable caching and always compute live.
    | Cached responses show their computed time and a Refresh action.
    |
    */

    'cache_ttl' => max(0, (int) env('ANALYTICS_CACHE_TTL', 300)),

];
