<?php

namespace Tests\Feature;

use App\Models\EmployeeProfile;
use App\Models\JobTitle;
use App\Models\OrganizationalUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class HrConfigTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
    }

    public function test_job_titles_crud_rename_cascade_and_deactivation_guard(): void
    {
        $viewer = $this->userWithPermissions(['employees.view']);
        $manager = $this->userWithPermissions(['employees.view', 'employees.manage_settings']);

        $this->actingAs($viewer)
            ->post('/hr/job-titles', ['name' => 'Software Engineer'])
            ->assertForbidden();

        $this->actingAs($manager)
            ->post('/hr/job-titles', [
                'name' => 'Software Engineer',
                'description' => 'Builds software',
            ])
            ->assertRedirect();

        $jobTitle = JobTitle::query()->where('name', 'Software Engineer')->firstOrFail();
        $this->assertTrue($jobTitle->is_active);

        $columns = array_map(
            fn (string $c) => ['data' => $c, 'name' => $c, 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
            ['name', 'description', 'status', 'actions']
        );
        $query = http_build_query(['draw' => 1, 'start' => 0, 'length' => 25, 'columns' => $columns, 'search' => ['value' => '', 'regex' => 'false']]);

        // Viewers do not receive edit/toggle action buttons in the DataTable payload.
        $viewerRow = $this->actingAs($viewer)->getJson('/hr/job-titles/data?'.$query)->assertOk()->json('data.0');
        $this->assertSame('', $viewerRow['actions']);

        $managerRow = $this->actingAs($manager)->getJson('/hr/job-titles/data?'.$query)->assertOk()->json('data.0');
        $this->assertStringContainsString('job-title-edit', $managerRow['actions']);

        // Assign the job title to an employee.
        $unit = OrganizationalUnit::factory()->create();
        $employee = EmployeeProfile::factory()->create([
            'organizational_unit_id' => $unit->id,
            'job_title' => 'Software Engineer',
        ]);

        // Renaming the job title cascades to assigned employees.
        $this->actingAs($manager)
            ->put("/hr/job-titles/{$jobTitle->id}", [
                'name' => 'Senior Software Engineer',
                'description' => 'Updated description',
            ])
            ->assertRedirect();

        $this->assertSame('Senior Software Engineer', $employee->fresh()->job_title);

        // Deactivation is blocked while an employee uses the renamed title.
        $this->actingAs($manager)
            ->patch("/hr/job-titles/{$jobTitle->id}/status")
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertTrue($jobTitle->fresh()->is_active);

        // Once reassigned, deactivation succeeds.
        $employee->update(['job_title' => 'Tech Lead']);

        $this->actingAs($manager)
            ->patch("/hr/job-titles/{$jobTitle->id}/status")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertFalse($jobTitle->fresh()->is_active);
    }

    public function test_switching_to_automatic_reporting_manager_mode_syncs_unit_members_to_lead(): void
    {
        $admin = $this->userWithPermissions(['system_settings.update']);

        $lead = EmployeeProfile::factory()->create(['full_name' => 'Unit Lead']);
        $unit = OrganizationalUnit::factory()->create(['lead_employee_profile_id' => $lead->id]);
        $lead->update(['organizational_unit_id' => $unit->id]);

        $member = EmployeeProfile::factory()->create([
            'organizational_unit_id' => $unit->id,
            'reporting_manager_id' => null,
        ]);

        $this->actingAs($admin)
            ->put(route('settings.system.update', 'general'), [
                'settings' => [
                    'employees.reporting_manager_mode' => 'automatic',
                ],
                'reason' => 'Enable automatic unit lead reporting',
            ])
            ->assertRedirect();

        $this->assertSame($lead->id, $member->fresh()->reporting_manager_id);
        $this->assertNull($lead->fresh()->reporting_manager_id);
    }
}
