<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Audit retention
    |--------------------------------------------------------------------------
    |
    | Audit entries older than this many days are removed by the scheduled
    | `audit:prune` command. Pruning is destructive but is itself recorded in
    | the audit log (`system.audit_pruned`) after the deletion completes.
    | Adjust with AUDIT_RETENTION_DAYS; keep the value at or above the minimum
    | unless an operator explicitly passes --force to `audit:prune`.
    |
    */

    'retention_days' => (int) env('AUDIT_RETENTION_DAYS', 365),

    'minimum_retention_days' => 30,

    /*
    |--------------------------------------------------------------------------
    | Audit CSV export row cap
    |--------------------------------------------------------------------------
    |
    | Each filtered export returns at most this many rows. Responses expose
    | `X-IEMS-Export-Truncated` and `X-IEMS-Export-Next-After-Id` headers so
    | callers can fetch the next page with `after_id`; `limit` may lower the
    | per-request cap. Values below 1 are treated as 1.
    |
    */

    'export_max_rows' => (int) env('AUDIT_EXPORT_MAX_ROWS', 10000),

];
