<?php

namespace Tests\Feature\Timesheets;

use App\Authorization\DataScope;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\Timesheet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class TimesheetManagementTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const ALL = [
        'tasks.view', 'tasks.create', 'tasks.update',
        'projects.view',
        'timesheets.view', 'timesheets.create', 'timesheets.update',
        'timesheets.submit', 'timesheets.approve', 'timesheets.view_all',
    ];

    private OrganizationalUnit $unit;

    private User $employee;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->unit = OrganizationalUnit::factory()->create();

        $this->employee = $this->userWithPermissions([
            'tasks.view', 'projects.view',
            'timesheets.view', 'timesheets.create', 'timesheets.update', 'timesheets.submit',
        ], DataScope::All);

        $this->manager = $this->userWithPermissions(self::ALL, DataScope::All);
    }

    public function test_user_can_access_current_timesheet_and_it_creates_draft_for_week(): void
    {
        Carbon::setTestNow('2026-11-10'); // Tuesday

        $response = $this->actingAs($this->employee)->get(route('timesheets.current'));

        $timesheet = Timesheet::query()->where('user_id', $this->employee->id)->first();
        $this->assertNotNull($timesheet);

        $response->assertRedirect(route('timesheets.show', $timesheet));
        $this->assertSame('2026-11-09', $timesheet->week_start_date?->toDateString()); // Monday
        $this->assertSame('2026-11-15', $timesheet->week_end_date?->toDateString()); // Sunday
        $this->assertSame(Timesheet::STATUS_DRAFT, $timesheet->status);
        $this->assertEquals(0.00, $timesheet->total_hours);

        Carbon::setTestNow();
    }

    public function test_user_can_log_time_entry_on_task_and_recalculates_total_hours(): void
    {
        $project = Project::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'status' => 'active',
        ]);

        $task = Task::factory()->create([
            'project_id' => $project->id,
            'organizational_unit_id' => $this->unit->id,
            'assignee_user_id' => $this->employee->id,
            'owner_user_id' => $this->employee->id,
        ]);

        $timesheet = Timesheet::factory()->create([
            'user_id' => $this->employee->id,
            'week_start_date' => '2026-11-09',
            'week_end_date' => '2026-11-15',
            'status' => Timesheet::STATUS_DRAFT,
            'total_hours' => 0,
        ]);

        $response = $this->actingAs($this->employee)->post(route('timesheets.entries.store', $timesheet), [
            'entry_date' => '2026-11-10',
            'project_id' => $project->id,
            'task_id' => $task->id,
            'hours' => 6.5,
            'description' => 'Implemented feature authentication and unit tests',
            'is_billable' => true,
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('time_entries', [
            'timesheet_id' => $timesheet->id,
            'task_id' => $task->id,
            'hours' => 6.50,
            'is_billable' => true,
        ]);

        $timesheet->refresh();
        $this->assertEquals(6.50, $timesheet->total_hours);
    }

    public function test_user_can_delete_time_entry_and_recalculates_hours(): void
    {
        $timesheet = Timesheet::factory()->create([
            'user_id' => $this->employee->id,
            'week_start_date' => '2026-11-09',
            'week_end_date' => '2026-11-15',
            'status' => Timesheet::STATUS_DRAFT,
            'total_hours' => 5.0,
        ]);

        $entry = TimeEntry::query()->create([
            'timesheet_id' => $timesheet->id,
            'user_id' => $this->employee->id,
            'entry_date' => '2026-11-10',
            'hours' => 5.0,
            'is_billable' => true,
        ]);

        $response = $this->actingAs($this->employee)->delete(route('timesheets.entries.destroy', $entry));
        $response->assertRedirect();

        $this->assertDatabaseMissing('time_entries', ['id' => $entry->id]);
        $timesheet->refresh();
        $this->assertEquals(0.00, $timesheet->total_hours);
    }

    public function test_user_can_submit_timesheet_and_it_becomes_read_only_until_decision(): void
    {
        $timesheet = Timesheet::factory()->create([
            'user_id' => $this->employee->id,
            'week_start_date' => '2026-11-09',
            'week_end_date' => '2026-11-15',
            'status' => Timesheet::STATUS_DRAFT,
            'total_hours' => 8.0,
        ]);

        TimeEntry::query()->create([
            'timesheet_id' => $timesheet->id,
            'user_id' => $this->employee->id,
            'entry_date' => '2026-11-10',
            'hours' => 8.0,
        ]);

        $response = $this->actingAs($this->employee)->post(route('timesheets.submit', $timesheet));
        $response->assertRedirect();

        $timesheet->refresh();
        $this->assertSame(Timesheet::STATUS_SUBMITTED, $timesheet->status);
        $this->assertNotNull($timesheet->submitted_at);

        // Attempting to log time on submitted timesheet should fail
        $attempt = $this->actingAs($this->employee)->post(route('timesheets.entries.store', $timesheet), [
            'entry_date' => '2026-11-11',
            'hours' => 4.0,
        ]);
        $attempt->assertForbidden();
    }

    public function test_manager_can_approve_timesheet(): void
    {
        $timesheet = Timesheet::factory()->create([
            'user_id' => $this->employee->id,
            'week_start_date' => '2026-11-09',
            'week_end_date' => '2026-11-15',
            'status' => Timesheet::STATUS_SUBMITTED,
            'total_hours' => 40.0,
            'submitted_at' => now(),
        ]);

        $response = $this->actingAs($this->manager)->post(route('timesheets.approve', $timesheet));
        $response->assertRedirect();

        $timesheet->refresh();
        $this->assertSame(Timesheet::STATUS_APPROVED, $timesheet->status);
        $this->assertSame($this->manager->id, $timesheet->decided_by);
        $this->assertNotNull($timesheet->decided_at);
    }

    public function test_manager_can_reject_timesheet_with_reason_and_employee_can_edit_again(): void
    {
        $timesheet = Timesheet::factory()->create([
            'user_id' => $this->employee->id,
            'week_start_date' => '2026-11-09',
            'week_end_date' => '2026-11-15',
            'status' => Timesheet::STATUS_SUBMITTED,
            'total_hours' => 30.0,
            'submitted_at' => now(),
        ]);

        $response = $this->actingAs($this->manager)->post(route('timesheets.reject', $timesheet), [
            'reason' => 'Please detail Thursday tasks before re-submitting.',
        ]);
        $response->assertRedirect();

        $timesheet->refresh();
        $this->assertSame(Timesheet::STATUS_REJECTED, $timesheet->status);
        $this->assertSame('Please detail Thursday tasks before re-submitting.', $timesheet->rejection_reason);
        $this->assertSame($this->manager->id, $timesheet->decided_by);

        // Employee can now edit again
        $this->assertTrue($timesheet->isEditable());
    }

    public function test_timesheet_index_and_show_pages_render_successfully(): void
    {
        $timesheet = Timesheet::factory()->create([
            'user_id' => $this->employee->id,
            'week_start_date' => '2026-11-09',
            'week_end_date' => '2026-11-15',
            'status' => Timesheet::STATUS_DRAFT,
            'total_hours' => 12.0,
        ]);

        $indexResponse = $this->actingAs($this->employee)->get(route('timesheets.index'));
        $indexResponse->assertOk();
        $indexResponse->assertInertia(fn (Assert $page) => $page
            ->component('timesheets/index')
            ->has('my_timesheets.data', 1)
        );

        $showResponse = $this->actingAs($this->employee)->get(route('timesheets.show', $timesheet));
        $showResponse->assertOk();
        $showResponse->assertInertia(fn (Assert $page) => $page
            ->component('timesheets/show')
            ->where('timesheet.id', $timesheet->id)
            ->where('timesheet.status', Timesheet::STATUS_DRAFT)
            ->has('days', 7)
        );
    }
}
