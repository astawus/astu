<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Analytics summary cache TTL (seconds)
    |--------------------------------------------------------------------------
    |
    | Heavy Monitoring & Evaluation dashboard aggregates (enrolment groups,
    | attendance rates, subject performance, finance totals, LMS counts and
    | at-risk students) are cached per school, year, year-version and school
    | cache generation for this many seconds. Writes to analytics-relevant
    | models bump the school generation so the next request recomputes live.
    | Set to 0 to disable caching and always compute live. Cached responses
    | show their computed time and a Refresh action.
    |
    */

    'cache_ttl' => max(0, (int) env('ANALYTICS_CACHE_TTL', 300)),

];
