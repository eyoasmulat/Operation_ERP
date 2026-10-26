<?php

namespace Tests\Feature\Audit;

use App\Authorization\DataScope;
use App\Models\AuditLog;
use App\Models\EmployeeProfile;
use App\Models\User;
use App\Services\Audit\AuditLogQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AuditSensitivityTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private function seedEntries(?User $causer = null): void
    {
        // Create without Audited so factory create does not add an extra employee_profile.created row.
        $profile = EmployeeProfile::withoutEvents(fn () => EmployeeProfile::factory()->create());

        activity('task')->event('task.status_changed')->causedBy($causer)->log('plain');
        activity('employee_profile')->event('employee_profile.updated')->causedBy($causer)->performedOn($profile)
            ->tap(fn ($a) => $a->attribute_changes = collect(['old' => ['job_title' => 'A'], 'attributes' => ['job_title' => 'B']]))->log('hr');
        activity('role')->event('role.created')->causedBy($causer)->log('security');
    }

    private function data(User $user, array $query = [])
    {
        return $this->actingAs($user)->getJson(route('audit.data', ['draw' => 1, 'start' => 0, 'length' => 50, ...$query]));
    }

    public function test_view_only_hides_sensitive_entries_everywhere(): void
    {
        $viewer = $this->userWithPermissions(['audit_logs.view']);
        $this->seedEntries();

        $this->data($viewer, ['module' => 'task'])->assertJsonPath('recordsFiltered', 1);
        $this->data($viewer, ['module' => 'employee_profile'])->assertJsonPath('recordsFiltered', 0);
        $this->data($viewer, ['module' => 'role'])->assertJsonPath('recordsFiltered', 0);
        $this->data($viewer, ['q' => 'hr'])->assertJsonPath('recordsFiltered', 0);

        $options = app(AuditLogQuery::class)->options($viewer);
        $this->assertContains('task', $options['modules']);
        $this->assertNotContains('employee_profile', $options['modules']);
        $this->assertNotContains('role.created', $options['actions']);
    }

    public function test_view_sensitive_sees_everything_within_scope(): void
    {
        $viewer = $this->userWithPermissions(['audit_logs.view', 'audit_logs.view_sensitive']);
        $this->seedEntries();

        $this->data($viewer, ['module' => 'employee_profile'])->assertJsonPath('recordsFiltered', 1);
        // makeRole() also writes role.created; pin the seeded security entry by its description.
        $this->data($viewer, ['module' => 'role', 'q' => 'security'])->assertJsonPath('recordsFiltered', 1);
    }

    public function test_no_permission_means_no_access_to_any_audit_endpoint(): void
    {
        $outsider = $this->userWithPermissions(['employees.view']);

        $this->actingAs($outsider)->get(route('audit.index'))->assertForbidden();
        $this->data($outsider)->assertForbidden();
        $this->actingAs($outsider)->getJson(route('audit.entry', 1))->assertForbidden();
        $this->actingAs($outsider)->get(route('audit.export'))->assertForbidden();
    }

    public function test_scoped_viewers_get_the_same_sensitivity_rules(): void
    {
        $plain = $this->userWithPermissions(['audit_logs.view'], DataScope::Own);
        $sensitive = $this->userWithPermissions(['audit_logs.view', 'audit_logs.view_sensitive'], DataScope::Own);
        $this->seedEntries($plain);
        $this->seedEntries($sensitive);

        $this->data($plain, ['module' => 'employee_profile'])->assertJsonPath('recordsFiltered', 0);
        $this->data($plain, ['module' => 'task'])->assertJsonPath('recordsFiltered', 1);
        $this->data($sensitive, ['module' => 'employee_profile'])->assertJsonPath('recordsFiltered', 1);
    }

    public function test_one_entry_endpoint_hides_sensitive_entries_and_masks_values_when_forced(): void
    {
        $plain = $this->userWithPermissions(['audit_logs.view']);
        $sensitive = $this->userWithPermissions(['audit_logs.view', 'audit_logs.view_sensitive']);
        $this->seedEntries();

        $id = AuditLog::query()->where('event', 'employee_profile.updated')->value('id');

        $this->actingAs($plain)->getJson(route('audit.entry', $id))->assertNotFound();
        $this->actingAs($sensitive)->getJson(route('audit.entry', $id))->assertOk()->assertJsonPath('new.job_title', 'B');

        $masked = app(AuditLogQuery::class)->present(AuditLog::query()->findOrFail($id), $plain);
        $this->assertTrue($masked['masked']);
        $this->assertSame('[REDACTED]', $masked['new']['job_title']);
    }

    public function test_record_history_and_timeline_honour_sensitivity(): void
    {
        $plain = $this->userWithPermissions(['audit_logs.view']);
        $sensitive = $this->userWithPermissions(['audit_logs.view', 'audit_logs.view_sensitive']);
        $profile = EmployeeProfile::factory()->create();
        $profile->update(['job_title' => 'Changed']);

        $this->actingAs($plain)->getJson(route('audit.timeline', ['employee', $profile->id]))->assertOk()->assertJsonPath('total', 0);
        $this->actingAs($sensitive)->getJson(route('audit.timeline', ['employee', $profile->id]))->assertOk()->assertJsonPath('total', 2);
        $this->actingAs($sensitive)->getJson(route('audit.timeline', ['nonsense', 1]))->assertNotFound();
    }
}
