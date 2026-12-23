<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Optional off-site snapshot delivery
    |--------------------------------------------------------------------------
    |
    | Saved custom reports can opt in to uploading each scheduled CSV snapshot
    | and its .sha256 checksum sidecar to any configured filesystem disk such as
    | "s3". Leave REPORT_OFFSITE_DISK empty to keep snapshots local only. The
    | upload path is "{path}/{school_id}/definition-{id}/{filename}".
    |
    */

    'offsite' => [
        'disk' => env('REPORT_OFFSITE_DISK', ''),
        'path' => env('REPORT_OFFSITE_PATH', 'reports'),
    ],

];
