<?php

namespace Tests\Feature\Settings;

use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PerEntitySettingsPermissionGatingTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->seed(LookupSeeder::class);
    }

    public function test_tasks_manage_settings_permission_gates_priorities_lookup(): void
    {
        $unauthorized = $this->userWithPermissions(['tasks.view']);
        $authorized = $this->userWithPermissions(['tasks.view', 'tasks.manage_settings']);

        $this->actingAs($unauthorized)
            ->get('/tasks/priorities')
            ->assertForbidden();

        $this->actingAs($authorized)
            ->get('/tasks/priorities')
            ->assertOk();

        $this->actingAs($unauthorized)
            ->post('/settings/lookups/priorities', [
                'name' => 'Ultra High Priority',
                'color' => 'rose',
                'position' => 10,
                'is_active' => true,
            ])
            ->assertForbidden();

        $this->actingAs($authorized)
            ->post('/settings/lookups/priorities', [
                'name' => 'Ultra High Priority',
                'color' => 'rose',
                'position' => 10,
                'is_active' => true,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('lookups', [
            'type' => 'priorities',
            'name' => 'Ultra High Priority',
        ]);
    }

    public function test_projects_manage_settings_permission_gates_risk_categories_lookup(): void
    {
        $unauthorized = $this->userWithPermissions(['projects.view']);
        $authorized = $this->userWithPermissions(['projects.view', 'projects.manage_settings']);

        $this->actingAs($unauthorized)
            ->get('/projects/risk-categories')
            ->assertForbidden();

        $this->actingAs($authorized)
            ->get('/projects/risk-categories')
            ->assertOk();

        $this->actingAs($authorized)
            ->post('/settings/lookups/risk_categories', [
                'name' => 'Regulatory Risk',
                'color' => 'amber',
                'position' => 5,
                'is_active' => true,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('lookups', [
            'type' => 'risk_categories',
            'name' => 'Regulatory Risk',
        ]);
    }

    public function test_tickets_manage_settings_gates_ticket_priorities_and_types(): void
    {
        $unauthorized = $this->userWithPermissions(['tickets.view']);
        $authorized = $this->userWithPermissions(['tickets.view', 'tickets.manage_settings']);

        $this->actingAs($unauthorized)
            ->get('/tickets/priorities')
            ->assertForbidden();

        $this->actingAs($unauthorized)
            ->get('/tickets/types')
            ->assertForbidden();

        $this->actingAs($authorized)
            ->get('/tickets/priorities')
            ->assertOk();

        $this->actingAs($authorized)
            ->get('/tickets/types')
            ->assertOk();
    }

    public function test_weekly_plans_manage_settings_permission_gates_commitment_statuses(): void
    {
        $unauthorized = $this->userWithPermissions(['weekly_plans.view']);
        $authorized = $this->userWithPermissions(['weekly_plans.view', 'weekly_plans.manage_settings']);

        $this->actingAs($unauthorized)
            ->get('/weekly-plans/commitment-statuses')
            ->assertForbidden();

        $this->actingAs($authorized)
            ->get('/weekly-plans/commitment-statuses')
            ->assertOk();
    }

    public function test_attendance_manage_settings_gates_attendance_statuses_and_schedules(): void
    {
        $unauthorized = $this->userWithPermissions(['attendance.view']);
        $authorized = $this->userWithPermissions(['attendance.view', 'attendance.manage_settings']);

        $this->actingAs($unauthorized)
            ->get('/attendance/statuses')
            ->assertForbidden();

        $this->actingAs($unauthorized)
            ->get('/attendance/schedules')
            ->assertForbidden();

        $this->actingAs($authorized)
            ->get('/attendance/statuses')
            ->assertOk();

        $this->actingAs($authorized)
            ->get('/attendance/schedules')
            ->assertOk();
    }

    public function test_leave_manage_settings_gates_leave_types_and_holidays(): void
    {
        $unauthorized = $this->userWithPermissions(['leave.view']);
        $authorized = $this->userWithPermissions(['leave.view', 'leave.manage_settings']);

        $this->actingAs($unauthorized)
            ->get('/leave/types')
            ->assertForbidden();

        $this->actingAs($unauthorized)
            ->get('/leave/holidays')
            ->assertForbidden();

        $this->actingAs($authorized)
            ->get('/leave/types')
            ->assertOk();

        $this->actingAs($authorized)
            ->get('/leave/holidays')
            ->assertOk();
    }

    public function test_performance_manage_settings_gates_cycles_and_criteria(): void
    {
        $unauthorized = $this->userWithPermissions(['performance.view']);
        $authorized = $this->userWithPermissions(['performance.view', 'performance.manage_settings']);

        $this->actingAs($unauthorized)
            ->get('/performance/cycles/create')
            ->assertForbidden();

        $this->actingAs($unauthorized)
            ->get('/performance/criteria')
            ->assertForbidden();

        $this->actingAs($authorized)
            ->get('/performance/cycles/create')
            ->assertOk();

        $this->actingAs($authorized)
            ->get('/performance/criteria')
            ->assertOk();
    }
}
