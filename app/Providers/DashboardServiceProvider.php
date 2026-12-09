<?php

namespace App\Providers;

use App\Authorization\PermissionRegistry;
use App\Events\AccessChanged;
use App\Models\Activity;
use App\Models\InventoryItem;
use App\Models\InventoryStockMovement;
use App\Models\Lead;
use App\Models\LeaveRequest;
use App\Models\Opportunity;
use App\Models\ProcurementOrder;
use App\Models\ProcurementRequisition;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\WeeklyCommitment;
use App\Models\WeeklyPlan;
use App\Services\Dashboard\CoreMetrics;
use App\Services\Dashboard\DashboardRealtime;
use App\Services\Dashboard\MetricRegistry;
use App\Services\Dashboard\ModuleMetrics;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Registers dashboard permissions, core metrics, and live dashboard invalidation hooks. */
class DashboardServiceProvider extends ServiceProvider
{
    private const WATCHED_MODELS = [
        Task::class => 'tasks',
        Project::class => 'projects',
        Ticket::class => 'tickets',
        WeeklyPlan::class => 'weekly_plans',
        WeeklyCommitment::class => 'weekly_plans',
        LeaveRequest::class => 'leave',
        ProcurementRequisition::class => 'procurement',
        ProcurementOrder::class => 'procurement',
        InventoryItem::class => 'inventory',
        InventoryStockMovement::class => 'inventory',
        Lead::class => 'crm',
        Opportunity::class => 'crm',
        Activity::class => 'crm',
    ];

    public function register(): void
    {
        $this->app->singleton(MetricRegistry::class);
    }

    public function boot(PermissionRegistry $registry, DashboardRealtime $realtime): void
    {
        // Seeing the dashboard needs no permission: every widget is filtered by its own module's permission.
        $registry->module('dashboard', [
            'configure' => 'Choose and reorder your own dashboard widgets and save display preferences',
            'manage_defaults' => 'Set the starting dashboard layout for everyone who has not customised theirs',
        ]);

        $metrics = $this->app->make(MetricRegistry::class);
        $this->app->make(CoreMetrics::class)->register($metrics);
        $this->app->make(ModuleMetrics::class)->register($metrics);

        foreach (self::WATCHED_MODELS as $modelClass => $domain) {
            $modelClass::saved(fn (Model $model) => $realtime->invalidateForModel($model, $domain));
            $modelClass::deleted(fn (Model $model) => $realtime->invalidateForModel($model, $domain));
        }

        Event::listen(AccessChanged::class, function (AccessChanged $event) use ($realtime): void {
            $unitIds = isset($event->details['organizational_unit_id']) ? [(int) $event->details['organizational_unit_id']] : [];
            $userIds = isset($event->details['user_id']) ? [(int) $event->details['user_id']] : [];
            if ($event->subjectType === 'App\\Models\\User' && is_numeric($event->subjectId)) {
                $userIds[] = (int) $event->subjectId;
            }
            $realtime->dispatchInvalidation('access', $unitIds, $userIds);
        });
    }
}
