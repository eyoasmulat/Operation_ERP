<?php

namespace Tests\Feature\Attendance;

use App\Authorization\DataScope;
use App\Models\AttendanceRecord;
use App\Models\LeaveType;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesHrFixtures;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AttendanceClockTest extends TestCase
{
    use CreatesHrFixtures, InteractsWithAccessControl, RefreshDatabase;

    private User $employee;

    private WorkSchedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeHrTime('2026-10-19 08:35:00');
        $this->syncPermissions();
        $this->schedule = $this->activeDefaultSchedule();

        $this->employee = $this->staff(['attendance.view', 'attendance.record'], DataScope::Own, OrganizationalUnit::factory()->create());
    }

    protected function tearDown(): void
    {
        $this->unfreezeTime();
        parent::tearDown();
    }

    public function test_clocking_in_on_time_records_present(): void
    {
        $this->actingAs($this->employee)->post('/attendance/clock-in')->assertSessionHasNoErrors()->assertSessionHas('status');

        $this->assertDatabaseHas('attendance_records', [
            'employee_profile_id' => $this->employee->employeeProfile->id,
            'work_date' => '2026-10-19',
            'status' => 'present',
            'source' => 'clock',
            'recorded_by' => $this->employee->id,
        ]);
        $this->assertSame('2026-10-19 08:35:00', AttendanceRecord::query()->firstOrFail()->check_in_at->format('Y-m-d H:i:s'));
    }

    public function test_clocking_in_after_the_grace_period_records_late(): void
    {
        Carbon::setTestNow('2026-10-19 08:46:00');

        $this->actingAs($this->employee)->post('/attendance/clock-in');

        $this->assertSame('late', AttendanceRecord::query()->firstOrFail()->status);
    }

    public function test_the_grace_period_is_inclusive(): void
    {
        Carbon::setTestNow('2026-10-19 08:45:00');

        $this->actingAs($this->employee)->post('/attendance/clock-in');

        $this->assertSame('present', AttendanceRecord::query()->firstOrFail()->status);
    }

    public function test_the_company_timezone_decides_the_date_and_lateness(): void
    {
        $this->schedule->update(['timezone' => 'Africa/Addis_Ababa']);

        // 05:50 UTC is 08:50 in Addis Ababa (UTC+3): late.
        Carbon::setTestNow('2026-10-19 05:50:00');
        $this->actingAs($this->employee)->post('/attendance/clock-in');
        $this->assertSame('late', AttendanceRecord::query()->firstOrFail()->status);
        $this->assertSame('2026-10-19', AttendanceRecord::query()->firstOrFail()->work_date->toDateString());
    }

    public function test_the_local_date_can_differ_from_the_utc_date(): void
    {
        $this->schedule->update(['timezone' => 'Africa/Addis_Ababa']);

        // 21:30 UTC on the 19th is 00:30 on the 20th in Addis Ababa.
        Carbon::setTestNow('2026-10-19 21:30:00');
        $this->actingAs($this->employee)->post('/attendance/clock-in');

        $this->assertSame('2026-10-20', AttendanceRecord::query()->firstOrFail()->work_date->toDateString());
    }

    public function test_a_person_cannot_clock_in_twice_in_a_day(): void
    {
        $this->actingAs($this->employee)->post('/attendance/clock-in');
        $this->actingAs($this->employee)->post('/attendance/clock-in')->assertSessionHasErrors('access');

        $this->assertSame(1, AttendanceRecord::query()->count());
    }

    public function test_clocking_out_needs_a_clock_in_and_happens_once(): void
    {
        $this->actingAs($this->employee)->post('/attendance/clock-out')->assertSessionHasErrors('access');

        $this->actingAs($this->employee)->post('/attendance/clock-in');
        Carbon::setTestNow('2026-10-19 17:05:00');
        $this->actingAs($this->employee)->post('/attendance/clock-out')->assertSessionHasNoErrors();

        $record = AttendanceRecord::query()->firstOrFail();
        $this->assertSame('2026-10-19 17:05:00', $record->check_out_at->format('Y-m-d H:i:s'));
        $this->assertSame(510, $record->workedMinutes());

        $this->actingAs($this->employee)->post('/attendance/clock-out')->assertSessionHasErrors('access');
        $this->assertSame('2026-10-19 17:05:00', $record->fresh()->check_out_at->format('Y-m-d H:i:s'));
    }

    public function test_the_browser_cannot_choose_the_time(): void
    {
        $this->actingAs($this->employee)->post('/attendance/clock-in', ['check_in_at' => '2020-01-01 06:00:00', 'status' => 'absent', 'work_date' => '2020-01-01']);

        $record = AttendanceRecord::query()->firstOrFail();
        $this->assertSame('2026-10-19', $record->work_date->toDateString());
        $this->assertSame('present', $record->status);
        $this->assertSame('2026-10-19 08:35:00', $record->check_in_at->format('Y-m-d H:i:s'));
    }

    public function test_an_existing_manual_record_is_not_overwritten_by_clocking_in(): void
    {
        AttendanceRecord::query()->create([
            'employee_profile_id' => $this->employee->employeeProfile->id,
            'work_date' => '2026-10-19',
            'status' => 'absent',
            'source' => 'manual',
        ]);

        $this->actingAs($this->employee)->post('/attendance/clock-in')->assertSessionHasErrors('access');

        $this->assertSame('absent', AttendanceRecord::query()->firstOrFail()->status);
    }

    public function test_approved_full_day_leave_blocks_clocking_in_but_a_half_day_does_not(): void
    {
        $type = LeaveType::factory()->create();
        $leave = $this->leaveFor($this->employee->employeeProfile, $type, ['status' => 'approved', 'start_date' => '2026-10-19', 'end_date' => '2026-10-19', 'days' => 1]);

        $this->actingAs($this->employee)->post('/attendance/clock-in')->assertSessionHasErrors('access');
        $this->assertSame(0, AttendanceRecord::query()->count());

        $leave->update(['is_half_day' => true, 'days' => 0.5]);
        $this->actingAs($this->employee)->post('/attendance/clock-in')->assertSessionHasNoErrors();
        $this->assertSame(1, AttendanceRecord::query()->count());
    }

    public function test_pending_leave_does_not_block_clocking_in(): void
    {
        $type = LeaveType::factory()->create();
        $this->leaveFor($this->employee->employeeProfile, $type, ['status' => 'pending', 'start_date' => '2026-10-19', 'end_date' => '2026-10-19', 'days' => 1]);

        $this->actingAs($this->employee)->post('/attendance/clock-in')->assertSessionHasNoErrors();

        $this->assertSame(1, AttendanceRecord::query()->count());
    }

    public function test_someone_without_an_employee_record_cannot_clock_in(): void
    {
        $loginOnly = $this->userWithPermissions(['attendance.view', 'attendance.record'], DataScope::Own);

        $this->actingAs($loginOnly)->post('/attendance/clock-in')->assertSessionHasErrors('access');
        $this->assertSame(0, AttendanceRecord::query()->count());
    }

    public function test_clocking_in_needs_the_record_permission(): void
    {
        $viewer = $this->staff(['attendance.view'], DataScope::Own);

        $this->actingAs($viewer)->post('/attendance/clock-in')->assertForbidden();
        $this->actingAs($viewer)->post('/attendance/clock-out')->assertForbidden();
        $this->assertSame(0, AttendanceRecord::query()->count());
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->post('/attendance/clock-in')->assertRedirect('/login');
        $this->get('/attendance')->assertRedirect('/login');
    }

    public function test_the_today_card_reflects_the_state(): void
    {
        $props = fn () => $this->actingAs($this->employee)->get('/attendance')->assertOk();

        $props()->assertInertia(fn ($page) => $page->where('today.can_clock_in', true)->where('today.can_clock_out', false)->where('today.record', null));

        $this->actingAs($this->employee)->post('/attendance/clock-in');
        $props()->assertInertia(fn ($page) => $page->where('today.can_clock_in', false)->where('today.can_clock_out', true)->where('today.record.status', 'present'));

        $this->actingAs($this->employee)->post('/attendance/clock-out');
        $props()->assertInertia(fn ($page) => $page->where('today.can_clock_in', false)->where('today.can_clock_out', false));
    }
}
