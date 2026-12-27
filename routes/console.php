<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Database backups run daily when the Laravel scheduler is invoked
// (schedule:work in development or cron: * * * * * php artisan schedule:run).
Schedule::command('db:backup')->dailyAt('01:30')->withoutOverlapping();
Schedule::command('backup:files')->dailyAt('01:45')->withoutOverlapping();
// Reconciliation only flags external provider findings for manual finance review; it never changes payment status.
Schedule::command('payments:reconcile')->hourlyAt(15)->withoutOverlapping();
// Remove audit entries beyond the configured retention window; the prune is itself audited.
Schedule::command('audit:prune')->dailyAt('02:15')->withoutOverlapping();
// Queue due scheduled SMS campaigns; temporary blockers (disabled switch, daily limit) defer to the next run.
Schedule::command('sms:dispatch-scheduled')->everyMinute()->withoutOverlapping();
// Remove API tokens that expired more than a day ago; active tokens are retained.
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('02:30')->withoutOverlapping();
// Report queue health and log warnings; --fail-on-warning is available for external monitors.
Schedule::command('queue:health')->everyFifteenMinutes()->withoutOverlapping();
// Accrue daily overdue library fines for enabled titles; payments stay pending manual finance verification.
Schedule::command('library:accrue-fines')->dailyAt('02:00')->withoutOverlapping();
// Generate local CSV snapshots for due saved report definitions; snapshots are never emailed or uploaded.
Schedule::command('reports:run-scheduled')->dailyAt('02:45')->withoutOverlapping();
// Remove expired queued PDF exports and their stored files.
Schedule::command('pdf-exports:prune')->dailyAt('02:40')->withoutOverlapping();
