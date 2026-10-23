<?php

namespace App\Providers;

use App\Services\Settings\SettingsRegistry;
use App\Services\Settings\SettingsService;
use App\Services\Settings\SystemSettingsCatalog;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the system settings and applies the company's customized values over config().
 * Other modules can add their own settings with $registry->group() and $registry->define().
 */
class SettingsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SettingsRegistry::class);
        $this->app->singleton(SettingsService::class);
    }

    public function boot(SettingsRegistry $registry, SettingsService $settings): void
    {
        // Defaults are read from config() here, before any override is applied.
        SystemSettingsCatalog::register($registry);

        $settings->applyToConfig();

        // Queue workers boot once and live for days; pick up changes made while they run.
        Event::listen(JobProcessing::class, fn () => $settings->refreshIfStale());
    }
}
