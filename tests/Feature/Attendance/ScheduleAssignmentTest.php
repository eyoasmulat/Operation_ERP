<?php

namespace Tests\Feature\Attendance;

use App\Authorization\DataScope;
use App\Models\AttendanceRecord;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleAssignment;
use App\Services\Attendance\ScheduleResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesHrFixtures;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ScheduleAssignmentTest extends TestCase
{
    use CreatesHrFixtures, InteractsWithAccessControl, RefreshDatabase;

    private WorkSchedule $default;

    private WorkSchedule $early;

    private WorkSchedule $late;

    private OrganizationalUnit $parent;

    private OrganizationalUnit $child;

    private User $admin;

    private User $alice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeHrTime('2026-10-19 09:00:00');
        $this->syncPermissions();

        $this->default = $this->activeDefaultSchedule();
        $this->early = WorkSchedule::factory()->create(['name' => 'Early', 'start_time' => '06:00', 'end_time' => '14:00', 'grace_minutes' => 5]);
        $this->late = WorkSchedule::factory()->create(['name' => 'Late', 'start_time' => '12:00', 'end_time' => '20:00', 'grace_minutes' => 0]);

        $this->parent = OrganizationalUnit::factory()->create();
        $this->child = OrganizationalUnit::factory()->create(['parent_id' => $this->parent->id]);

        $this->admin = $this->staff(['attendance.view', 'attendance.manage_schedules'], DataScope::All);
        $this->alice = $this->staff(['attendance.view', 'attendance.record'], DataScope::Own, $this->child);
    }

    protected function tearDown(): void
    {
        $this->unfreezeTime();
        parent::tearDown();
    }

    private function assign(WorkSchedule $schedule, array $target, string $from = '2026-10-01'): void
    {
        $this->actingAs($this->admin)->post("/attendance/schedules/{$schedule->id}/assignments", [...$target, 'effective_from' => $from])->assertSessionHasNoErrors();
    }

    private function resolved(?string $date = null): string
    {
        return app(ScheduleResolver::class)->forEmployee($this->alice->employeeProfile->fresh(), $date)->name;
    }

    public function test_without_an_assignment_the_default_schedule_applies(): void
    {
        $this->assertSame('Default schedule', $this->resolved());
    }

    public function test_a_unit_assignment_reaches_the_unit_and_its_sub_units(): void
    {
        $this->assign($this->early, ['target' => 'unit', 'organizational_unit_id' => $this->parent->id]);

        $this->assertSame('Early', $this->resolved(), 'alice is in the child unit and inherits from the parent');

        $this->assign($this->late, ['target' => 'unit', 'organizational_unit_id' => $this->child->id]);

        $this->assertSame('Late', $this->resolved(), 'the nearest unit wins');
    }

    public function test_an_employee_assignment_beats_unit_and_default(): void
    {
        $this->assign($this->early, ['target' => 'unit', 'organizational_unit_id' => $this->child->id]);
        $this->assign($this->late, ['target' => 'employee', 'employee_profile_id' => $this->alice->employeeProfile->id]);

        $this->assertSame('Late', $this->resolved());
    }

    public function test_assigning_again_ends_the_previous_assignment_without_deleting_it(): void
    {
        $this->assign($this->early, ['target' => 'employee', 'employee_profile_id' => $this->alice->employeeProfile->id], '2026-10-01');
        $this->assign($this->late, ['target' => 'employee', 'employee_profile_id' => $this->alice->employeeProfile->id], '2026-10-15');

        $this->assertSame('Early', $this->resolved('2026-10-14'));
        $this->assertSame('Late', $this->resolved('2026-10-15'));
        $this->assertSame(2, WorkScheduleAssignment::query()->count());
    }

    public function test_a_new_assignment_cannot_start_before_the_current_one(): void
    {
        $this->assign($this->early, ['target' => 'employee', 'employee_profile_id' => $this->alice->employeeProfile->id], '2026-10-10');

        $this->actingAs($this->admin)->post("/attendance/schedules/{$this->late->id}/assignments", [
            'target' => 'employee', 'employee_profile_id' => $this->alice->employeeProfile->id, 'effective_from' => '2026-10-05',
        ])->assertSessionHasErrors('access');
    }

    public function test_ending_an_assignment_returns_the_person_to_the_next_level(): void
    {
        $this->assign($this->early, ['target' => 'employee', 'employee_profile_id' => $this->alice->employeeProfile->id], '2026-10-01');
        $assignment = WorkScheduleAssignment::query()->sole();

        $this->actingAs($this->admin)->post("/attendance/schedules/assignments/{$assignment->id}/end")->assertSessionHasNoErrors();

        $this->assertSame('2026-10-19', $assignment->fresh()->effective_to->toDateString());
        $this->assertSame('Early', $this->resolved('2026-10-19'));
        $this->assertSame('Default schedule', $this->resolved('2026-10-20'));
    }

    public function test_an_inactive_or_unknown_target_cannot_be_assigned(): void
    {
        $off = WorkSchedule::factory()->inactive()->create();

        $this->actingAs($this->admin)->post("/attendance/schedules/{$off->id}/assignments", [
            'target' => 'employee', 'employee_profile_id' => $this->alice->employeeProfile->id, 'effective_from' => '2026-10-19',
        ])->assertSessionHasErrors('access');

        $this->actingAs($this->admin)->post("/attendance/schedules/{$this->early->id}/assignments", [
            'target' => 'employee', 'employee_profile_id' => 99999, 'effective_from' => '2026-10-19',
        ])->assertSessionHasErrors('employee_profile_id');
    }

    public function test_an_assigned_schedule_that_is_switched_off_stops_attendance_instead_of_falling_back(): void
    {
        $this->assign($this->early, ['target' => 'employee', 'employee_profile_id' => $this->alice->employeeProfile->id]);
        $this->early->update(['status' => WorkSchedule::INACTIVE]);

        $this->actingAs($this->alice)->post('/attendance/clock-in')->assertSessionHasErrors('access');
        $this->assertSame(0, AttendanceRecord::query()->count());
    }

    public function test_lateness_uses_the_employees_own_schedule_and_grace_period(): void
    {
        $this->assign($this->early, ['target' => 'employee', 'employee_profile_id' => $this->alice->employeeProfile->id]);

        Carbon::setTestNow('2026-10-19 06:06:00'); // 6 minutes after 06:00, grace is 5
        $this->actingAs($this->alice)->post('/attendance/clock-in')->assertSessionHasNoErrors();

        $record = AttendanceRecord::query()->sole();
        $this->assertSame('late', $record->status);
        $this->assertSame(6, $record->late_minutes);
        $this->assertSame($this->early->id, $record->work_schedule_id);
    }

    public function test_changing_a_schedule_never_rewrites_attendance_already_recorded(): void
    {
        Carbon::setTestNow('2026-10-19 08:50:00');
        $this->actingAs($this->alice)->post('/attendance/clock-in');

        $record = AttendanceRecord::query()->sole();
        $this->assertSame('late', $record->status);
        $this->assertSame(20, $record->late_minutes);

        // The default is moved to a later start: today's record keeps the hours it was made under.
        $this->default->update(['start_time' => '10:00', 'name' => 'Default schedule']);

        $fresh = $record->fresh();
        $this->assertSame('late', $fresh->status);
        $this->assertSame(20, $fresh->late_minutes);
        $this->assertSame('08:30', $fresh->schedule_snapshot['start_time']);
        $this->assertSame(15, $fresh->schedule_snapshot['grace_minutes']);
    }

    public function test_an_explicitly_assigned_employee_is_not_moved_by_editing_the_default(): void
    {
        $this->assign($this->early, ['target' => 'employee', 'employee_profile_id' => $this->alice->employeeProfile->id]);

        $this->actingAs($this->admin)->put("/attendance/schedules/{$this->default->id}", [
            'name' => 'Default schedule', 'start_time' => '11:00', 'end_time' => '19:00', 'working_days' => [1, 2, 3, 4, 5], 'grace_minutes' => 30, 'timezone' => 'UTC', 'break_minutes' => 0,
        ])->assertSessionHasNoErrors();

        $this->assertSame('Early', $this->resolved());
        $this->assertSame('06:00', app(ScheduleResolver::class)->forEmployee($this->alice->employeeProfile->fresh())->startTime());
    }

    public function test_a_correction_is_judged_against_the_records_own_snapshot_not_the_current_schedule(): void
    {
        $manager = $this->staff(['attendance.view', 'attendance.manage'], DataScope::All);

        Carbon::setTestNow('2026-10-19 08:35:00');
        $this->actingAs($this->alice)->post('/attendance/clock-in');
        $record = AttendanceRecord::query()->sole();
        $this->default->update(['start_time' => '12:00', 'end_time' => '20:00']);
        Carbon::setTestNow('2026-10-19 12:00:00');

        $this->actingAs($manager)->put("/attendance/records/{$record->id}", [
            'status' => 'late', 'check_in_at' => '2026-10-19T09:00:00Z', 'reason' => 'Arrived later than the clock said',
        ])->assertSessionHasNoErrors();

        $this->assertSame(30, $record->fresh()->late_minutes, '09:00 against the ORIGINAL 08:30 start');
    }
}
