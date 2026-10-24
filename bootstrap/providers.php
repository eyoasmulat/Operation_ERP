<?php

use App\Providers\AppServiceProvider;
use App\Providers\AuthorizationServiceProvider;
use App\Providers\HrServiceProvider;
use App\Providers\DocumentServiceProvider;
use App\Providers\MeetingServiceProvider;
use App\Providers\ProjectServiceProvider;
use App\Providers\TaskServiceProvider;
use App\Providers\TicketServiceProvider;
use App\Providers\WeeklyPlanServiceProvider;

return [
    AppServiceProvider::class,
    AuthorizationServiceProvider::class,
    HrServiceProvider::class,
    DocumentServiceProvider::class,
    ProjectServiceProvider::class,
    TaskServiceProvider::class,
    TicketServiceProvider::class,
    WeeklyPlanServiceProvider::class,
    MeetingServiceProvider::class,
    App\Providers\CrmServiceProvider::class,
];
