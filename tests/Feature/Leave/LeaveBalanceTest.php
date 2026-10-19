<?php

namespace Tests\Feature\Leave;

use App\Models\EmployeeProfile;
use App\Models\LeaveType;
use App\Services\Hr\WorkCalendar;
use App\Services\Leave\LeaveBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesHrFixtures;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class LeaveBalanceTest extends TestCase
{
    use CreatesHrFixtures, InteractsWithAccessControl, RefreshDatabase;

    private EmployeeProfile $employee;

    private LeaveType $type;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeHrTime();
        $this->employee = EmployeeProfile::factory()->create();
        $this->type = LeaveType::factory()->create(['annual_days' => 5]);
    }

    protected function tearDown(): void
    {
        $this->unfreezeTime();
        parent::tearDown();
    }

    private function balance(int $year): array
    {
        return collect(app(LeaveBalanceService::class)->forEmployee($this->employee, $year))->firstWhere('leave_type_id', $this->type->id);
    }

    public function test_usage_is_calculated_from_requests_by_status(): void
    {
        $this->leaveFor($this->employee, $this->type, ['status' => 'approved', 'start_date' => '2026-10-21', 'end_date' => '2026-10-22', 'days' => 2]);
        $this->leaveFor($this->employee, $this->type, ['status' => 'pending', 'start_date' => '2026-11-02', 'end_date' => '2026-11-02', 'days' => 1]);
        $this->leaveFor($this->employee, $this->type, ['status' => 'rejected', 'start_date' => '2026-11-09', 'end_date' => '2026-11-10', 'days' => 2]);
        $this->leaveFor($this->employee, $this->type, ['status' => 'cancelled', 'start_date' => '2026-11-16', 'end_date' => '2026-11-17', 'days' => 2]);

        $balance = $this->balance(2026);

        $this->assertSame(5.0, $balance['entitlement']);
        $this->assertSame(2.0, $balance['used']);
        $this->assertSame(1.0, $balance['pending']);
        $this->assertSame(2.0, $balance['remaining']);
    }

    public function test_a_request_over_new_year_is_split_between_the_two_years(): void
    {
        // Tue 29 Dec 2026 to Mon 4 Jan 2027: Tue-Thu in 2026 (3 days), Fri and Mon in 2027 (2 days).
        $this->leaveFor($this->employee, $this->type, ['status' => 'approved', 'start_date' => '2026-12-29', 'end_date' => '2027-01-04', 'days' => 5]);

        $this->assertSame(3.0, $this->balance(2026)['used']);
        $this->assertSame(2.0, $this->balance(2027)['used']);
        $this->assertSame(0.0, $this->balance(2025)['used']);
    }

    public function test_a_half_day_uses_half_a_day(): void
    {
        $this->leaveFor($this->employee, $this->type, ['status' => 'approved', 'start_date' => '2026-10-21', 'end_date' => '2026-10-21', 'is_half_day' => true, 'days' => 0.5]);

        $this->assertSame(0.5, $this->balance(2026)['used']);
        $this->assertSame(4.5, $this->balance(2026)['remaining']);
    }

    public function test_a_type_without_an_allowance_reports_usage_but_no_limit(): void
    {
        $this->type->update(['annual_days' => null]);
        $this->leaveFor($this->employee, $this->type, ['status' => 'approved', 'days' => 3]);

        $balance = $this->balance(2026);

        $this->assertNull($balance['entitlement']);
        $this->assertNull($balance['remaining']);
        $this->assertSame(3.0, $balance['used']);
    }

    public function test_other_peoples_leave_is_not_counted(): void
    {
        $other = EmployeeProfile::factory()->create();
        $this->leaveFor($other, $this->type, ['status' => 'approved']);

        $this->assertSame(0.0, $this->balance(2026)['used']);
    }

    public function test_the_working_week_is_configurable(): void
    {
        $calendar = app(WorkCalendar::class);
        $from = Carbon::parse('2026-10-19'); // Monday
        $to = Carbon::parse('2026-10-25');   // Sunday

        $this->assertSame(5, $calendar->workingDays($from, $to));

        config(['hr.working_days' => [1, 2, 3, 4, 5, 6]]);
        $this->assertSame(6, $calendar->workingDays($from, $to));
    }
}
