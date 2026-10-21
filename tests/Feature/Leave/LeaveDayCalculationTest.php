<?php

namespace Tests\Feature\Leave;

use App\Authorization\DataScope;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Services\Hr\WorkCalendar;
use App\Services\Leave\LeaveBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesHrFixtures;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class LeaveDayCalculationTest extends TestCase
{
    use CreatesHrFixtures, InteractsWithAccessControl, RefreshDatabase;

    private LeaveType $working;

    private LeaveType $calendar;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeHrTime();
        $this->syncPermissions();

        $this->working = LeaveType::factory()->create([
            'name' => 'Annual',
            'code' => 'ANNUAL',
            'annual_days' => 20,
            'day_counting' => LeaveType::COUNT_WORKING,
        ]);
        $this->calendar = LeaveType::factory()->create([
            'name' => 'Sick',
            'code' => 'SICK',
            'annual_days' => 10,
            'day_counting' => LeaveType::COUNT_CALENDAR,
        ]);
        $this->employee = $this->staff(['leave.view', 'leave.request'], DataScope::Own, OrganizationalUnit::factory()->create());
    }

    protected function tearDown(): void
    {
        $this->unfreezeTime();
        parent::tearDown();
    }

    public function test_company_holidays_are_excluded_from_working_day_counts(): void
    {
        // Wed 21 Oct is normally a working day.
        Holiday::factory()->create(['date' => '2026-10-21', 'name' => 'Company Day']);

        $calendar = app(WorkCalendar::class);
        $this->assertFalse($calendar->isWorkingDay(Carbon::parse('2026-10-21')));
        $this->assertSame(2, $calendar->workingDays(Carbon::parse('2026-10-21'), Carbon::parse('2026-10-23')));

        $this->actingAs($this->employee)->post('/leave', [
            'leave_type_id' => $this->working->id,
            'start_date' => '2026-10-21',
            'end_date' => '2026-10-23',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2.0, LeaveRequest::query()->firstOrFail()->days);
    }

    public function test_calendar_day_types_count_weekends_and_holidays(): void
    {
        Holiday::factory()->create(['date' => '2026-10-21', 'name' => 'Company Day']);

        $this->actingAs($this->employee)->post('/leave', [
            'leave_type_id' => $this->calendar->id,
            'start_date' => '2026-10-21',
            'end_date' => '2026-10-25', // Wed–Sun inclusive = 5 calendar days
        ])->assertSessionHasNoErrors();

        $this->assertSame(5.0, LeaveRequest::query()->firstOrFail()->days);
    }

    public function test_balance_for_calendar_types_uses_calendar_days(): void
    {
        $this->leaveFor($this->employee->employeeProfile, $this->calendar, [
            'status' => LeaveRequest::APPROVED,
            'start_date' => '2026-10-23',
            'end_date' => '2026-10-25',
            'days' => 3,
        ]);

        $balance = collect(app(LeaveBalanceService::class)->forEmployee($this->employee->employeeProfile, 2026))
            ->firstWhere('leave_type_id', $this->calendar->id);

        $this->assertSame(3.0, $balance['used']);
        $this->assertSame(7.0, $balance['remaining']);
    }

    public function test_a_working_day_period_that_is_only_a_holiday_is_refused(): void
    {
        Holiday::factory()->create(['date' => '2026-10-21', 'name' => 'Company Day']);

        $this->actingAs($this->employee)->post('/leave', [
            'leave_type_id' => $this->working->id,
            'start_date' => '2026-10-21',
            'end_date' => '2026-10-21',
        ])->assertSessionHasErrors('access');

        $this->assertSame(0, LeaveRequest::query()->count());
    }
}
