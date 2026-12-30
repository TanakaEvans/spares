<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled operations (operations/deployment.md §Scheduler)
|--------------------------------------------------------------------------
| The OS must run `php artisan schedule:run` every minute. The heartbeat is
| what the System check looks at to prove it is happening.
*/

Schedule::call(fn () => Cache::put('scheduler.heartbeat', now()->toIso8601String(), now()->addDay()))
    ->everyMinute()->name('scheduler-heartbeat');

if (config('tenancy.enabled')) {
    // Each business has its own quarter of an hour in the night, so they do not all run at once.
    Schedule::command('businesses:nightly')->everyFifteenMinutes()->between('21:00', '04:59')->name('businesses-nightly')->withoutOverlapping(120);
    Schedule::command('businesses:update --due')->everyFifteenMinutes()->name('updates-at-a-chosen-time')->withoutOverlapping(120);
    Schedule::command('platform:watch')->everyMinute()->name('agreed-service')->withoutOverlapping(3)->runInBackground();
    Schedule::command('platform:watch --report')->monthlyOn(1, '07:00')->name('service-reports');
    Schedule::command('platform:daily')->dailyAt('05:30')->name('platform-daily')->withoutOverlapping();
    Schedule::command('businesses:check-backup --random')->monthlyOn(3, '05:15')->name('backup-restore-test');
} else {
    Schedule::command('backup:run')->dailyAt('22:00')->name('nightly-backup')->withoutOverlapping();
    Schedule::command('health:run --trigger=scheduled')->dailyAt('06:00')->name('nightly-health')->withoutOverlapping();
}

Schedule::command('read-copy:beat')->everyMinute()->name('reading-copy')->withoutOverlapping(3)->runInBackground();
Schedule::command('fiscal:work')->everyMinute()->name('fiscal-receipts')->withoutOverlapping(10)->runInBackground();
Schedule::command('safety:work')->everyFiveMinutes()->name('record-sealed')->withoutOverlapping(30)->runInBackground();
Schedule::command('safety:work --night')->dailyAt('03:00')->name('old-things-cleared')->withoutOverlapping();
Schedule::command('connections:work')->everyMinute()->name('connections')->withoutOverlapping(30)->runInBackground();
Schedule::command('workshop:work')->everyFiveMinutes()->name('workshop-late-cars')->withoutOverlapping(10)->runInBackground();
Schedule::command('workshop:work --night')->dailyAt('04:30')->name('workshop-services-due')->withoutOverlapping();
Schedule::command('prices:start')->everyFiveMinutes()->name('prices-that-start-today')->withoutOverlapping(10)->runInBackground();
Schedule::command('approvals:remind')->hourlyAt(10)->name('approvals-asked-again')->withoutOverlapping(10)->runInBackground();
Schedule::command('speed:work')->dailyAt('03:30')->name('night-totals')->withoutOverlapping();
Schedule::command('stock:health')->dailyAt('04:00')->name('stock-health')->withoutOverlapping();
Schedule::command('money:work')->dailyAt('05:45')->name('money-morning')->withoutOverlapping();
Schedule::command('money:work --summary')->everyFifteenMinutes()->name('money-summary')->withoutOverlapping();
Schedule::command('queue:prune-failed --hours=168')->weekly()->name('prune-failed-jobs');
if (! config('tenancy.enabled')) {
    Schedule::command('auth:clear-resets')->daily();
}

// With more than one app server each has a clock; the work is done by the first that gets there.
if (config('ops.several_servers')) {
    foreach (Schedule::events() as $event) {
        $event->onOneServer();
    }
}
