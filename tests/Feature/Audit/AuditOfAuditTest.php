<?php

namespace Tests\Feature\Audit;

use App\Authorization\PermissionRegistry;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AuditOfAuditTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_opening_the_audit_log_is_audited_once_per_ten_minutes_per_page(): void
    {
        Cache::flush();
        $viewer = $this->userWithPermissions(['audit_logs.view', 'audit_logs.view_sensitive']);

        $this->actingAs($viewer)->get(route('audit.index'))->assertOk();
        $this->actingAs($viewer)->get(route('audit.index'))->assertOk();

        $this->assertSame(1, AuditLog::query()->where('event', 'audit.viewed')->where('causer_id', $viewer->id)->count());
        $entry = AuditLog::query()->where('event', 'audit.viewed')->firstOrFail();
        $this->assertSame('security', $entry->retention_class);
        $this->assertTrue($entry->is_sensitive);
    }

    public function test_exporting_is_audited_and_the_entry_is_security_class(): void
    {
        $exporter = $this->userWithPermissions(['audit_logs.view', 'audit_logs.export']);

        $this->actingAs($exporter)->get(route('audit.export'))->assertOk();

        $entry = AuditLog::query()->where('event', 'audit.exported')->firstOrFail();
        $this->assertSame($exporter->id, $entry->causer_id);
        $this->assertSame('security', $entry->retention_class);
    }

    public function test_the_new_permissions_exist_and_alert_management_is_critical(): void
    {
        $registry = app(PermissionRegistry::class);

        foreach (['audit_logs.view', 'audit_logs.view_sensitive', 'audit_logs.export', 'audit_logs.verify', 'audit_alerts.manage'] as $name) {
            $this->assertContains($name, $registry->names());
        }

        $this->assertContains('audit_alerts.manage', $registry->criticalNames());
    }
}
