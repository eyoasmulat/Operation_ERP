<?php

namespace App\Providers;

use App\Authorization\PermissionRegistry;
use App\Services\Audit\ActivityLogAuditTrail;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditEventRegistry;
use App\Services\Audit\AuditEventSubscriber;
use App\Services\Audit\AuditRedactor;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class AuditServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AuditRedactor::class);
        $this->app->singleton(AuditContext::class);
        $this->app->singleton(AuditEventRegistry::class);
        $this->app->singleton(ActivityLogAuditTrail::class);
        $this->app->bind(AuditTrail::class, fn ($app) => $app->make(ActivityLogAuditTrail::class));
    }

    public function boot(PermissionRegistry $registry): void
    {
        $registry->module('audit_logs', [
            'view' => ['description' => 'View audit logs and per-record activity history (within the role\'s data scope)', 'sensitive' => true],
            'view_sensitive' => ['description' => 'See sensitive audit entries (HR, performance, security) and their old/new values', 'sensitive' => true],
            'export' => ['description' => 'Export audit log entries to CSV', 'sensitive' => true],
            'verify' => ['description' => 'Run and read audit log integrity checks', 'sensitive' => true],
        ]);

        $registry->module('audit_alerts', [
            'manage' => ['description' => 'Receive and manage audit alerts (failed logins, tampering, bulk deletes)', 'sensitive' => true, 'critical' => true],
        ]);

        Event::subscribe(AuditEventSubscriber::class);

        // Queued jobs keep the request id of the request that dispatched them.
        Queue::createPayloadUsing(fn () => ['audit_request_id' => $this->app->make(AuditContext::class)->requestId()]);
    }
}
