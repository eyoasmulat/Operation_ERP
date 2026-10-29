<?php

namespace App\Providers;

use App\Authorization\PermissionRegistry;
use App\Services\Dashboard\CoreMetrics;
use App\Services\Dashboard\MetricRegistry;
use App\Services\Dashboard\ModuleMetrics;
use Illuminate\Support\ServiceProvider;

/** Registers dashboard permissions and the core metrics. Run `php artisan permissions:sync` after deploy. */
class DashboardServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MetricRegistry::class);
    }

    public function boot(PermissionRegistry $registry): void
    {
        // Seeing the dashboard needs no permission: every widget is filtered by its own module's permission.
        $registry->module('dashboard', [
            'configure' => 'Choose and reorder your own dashboard widgets and save display preferences',
            'manage_defaults' => 'Set the starting dashboard layout for everyone who has not customised theirs',
        ]);

        $metrics = $this->app->make(MetricRegistry::class);
        $this->app->make(CoreMetrics::class)->register($metrics);
        $this->app->make(ModuleMetrics::class)->register($metrics);
    }
}
