<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Analytics summary cache TTL (seconds)
    |--------------------------------------------------------------------------
    |
    | Heavy Monitoring & Evaluation dashboard aggregates (enrolment groups,
    | attendance rates, subject performance, finance totals, LMS counts and
    | at-risk students), the API analytics overview and reports index summary
    | aggregates are cached per school, year, year-version and school cache
    | generation for this many seconds. Writes to cached analytics-relevant
    | models bump the school generation so the next request recomputes live.
    | Set to 0 to disable caching and always compute live. Cached web
    | responses show their computed time and a Refresh action; API responses
    | include generated_at and cached. CSV report exports always stream live.
    |
    */

    'cache_ttl' => max(0, (int) env('ANALYTICS_CACHE_TTL', 300)),

];
