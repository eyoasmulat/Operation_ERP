
<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('notifications:dispatch-reminders')
    ->hourly()
    ->withoutOverlapping(55);

Schedule::command('crm:dispatch-follow-ups')
    ->hourly()
    ->withoutOverlapping();

// Lets System settings > System status tell whether the scheduler (cron) is actually running.
Schedule::call(fn () => Cache::put('system.scheduler_heartbeat', now()->timestamp, 900))
    ->everyMinute()
    ->name('system-scheduler-heartbeat');
