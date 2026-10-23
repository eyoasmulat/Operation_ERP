<?php

use App\Providers\AppServiceProvider;
use App\Providers\AuthorizationServiceProvider;
use App\Providers\CrmServiceProvider;
use App\Providers\HrServiceProvider;
use App\Providers\MeetingServiceProvider;
use App\Providers\ProjectServiceProvider;
use App\Providers\SettingsServiceProvider;
use App\Providers\TaskServiceProvider;
use App\Providers\TicketServiceProvider;
use App\Providers\WeeklyPlanServiceProvider;

return [
    AppServiceProvider::class,
    AuthorizationServiceProvider::class,
    HrServiceProvider::class,
    ProjectServiceProvider::class,
    TaskServiceProvider::class,
    TicketServiceProvider::class,
    WeeklyPlanServiceProvider::class,
    MeetingServiceProvider::class,
    CrmServiceProvider::class,
    SettingsServiceProvider::class,
];