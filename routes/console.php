
<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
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
