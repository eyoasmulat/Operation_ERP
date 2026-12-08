<?php

use App\Providers\AppServiceProvider;
use App\Providers\AuditServiceProvider;
use App\Providers\AuthorizationServiceProvider;
use App\Providers\ChatServiceProvider;
use App\Providers\CrmServiceProvider;
use App\Providers\DashboardServiceProvider;
use App\Providers\DocumentServiceProvider;
use App\Providers\ExecutiveDigestServiceProvider;
use App\Providers\FinanceServiceProvider;
use App\Providers\HrServiceProvider;
use App\Providers\InventoryServiceProvider;
use App\Providers\MeetingServiceProvider;
use App\Providers\MonthlyPlanServiceProvider;
use App\Providers\ProcurementServiceProvider;
use App\Providers\ProjectServiceProvider;
use App\Providers\ReportServiceProvider;
use App\Providers\SettingsServiceProvider;
use App\Providers\TaskServiceProvider;
use App\Providers\TicketServiceProvider;
use App\Providers\WeeklyPlanServiceProvider;

return [
    AppServiceProvider::class,
    AuthorizationServiceProvider::class,
    AuditServiceProvider::class, // before HrServiceProvider, whose bindIf() would otherwise keep NullAuditTrail
    HrServiceProvider::class,
    DocumentServiceProvider::class,
    ProjectServiceProvider::class,
    TaskServiceProvider::class,
    TicketServiceProvider::class,
    WeeklyPlanServiceProvider::class,
    MonthlyPlanServiceProvider::class,
    MeetingServiceProvider::class,
    CrmServiceProvider::class,
    ExecutiveDigestServiceProvider::class,
    InventoryServiceProvider::class,
    FinanceServiceProvider::class,
    ProcurementServiceProvider::class,
    SettingsServiceProvider::class,

    ChatServiceProvider::class,
    DashboardServiceProvider::class, // after the module providers whose permissions its widgets reuse
    ReportServiceProvider::class,
];
