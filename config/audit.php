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

];
