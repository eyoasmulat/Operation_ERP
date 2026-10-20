<?php

namespace Tests\Unit;

use App\Services\Attendance\AttendanceCalculator;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

/** The attendance rules as pure functions of a schedule snapshot: no database, no configuration. */
class AttendanceCalculatorTest extends TestCase
{
    private AttendanceCalculator $calc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calc = new AttendanceCalculator;
    }

    /** @return array<string, mixed> */
    private function day(array $o = []): array
    {
        return ['start_time' => '09:00', 'end_time' => '17:00', 'working_days' => [1, 2, 3, 4, 5], 'grace_minutes' => 10, 'timezone' => 'UTC', 'break_minutes' => 0, ...$o];
    }

    /** @return array<string, mixed> */
    private function night(array $o = []): array
    {
        return $this->day(['start_time' => '22:00', 'end_time' => '06:00', ...$o]);
    }

    public function test_arriving_inside_the_grace_period_is_not_late_and_just_after_is(): void
    {
        $this->assertSame(0, $this->calc->lateMinutes(Carbon::parse('2026-10-19 09:10:00'), '2026-10-19', $this->day()));
        $this->assertSame(11, $this->calc->lateMinutes(Carbon::parse('2026-10-19 09:11:00'), '2026-10-19', $this->day()));
    }

    public function test_a_zero_grace_period_makes_any_delay_late(): void
    {
        $this->assertSame(1, $this->calc->lateMinutes(Carbon::parse('2026-10-19 09:00:20'), '2026-10-19', $this->day(['grace_minutes' => 0])));
    }

    public function test_lateness_is_not_judged_on_a_non_working_day(): void
    {
        $this->assertSame(0, $this->calc->lateMinutes(Carbon::parse('2026-10-18 12:00:00'), '2026-10-18', $this->day())); // Sunday
    }

    public function test_early_departure_is_minutes_before_the_scheduled_end(): void
    {
        $this->assertSame(30, $this->calc->earlyDepartureMinutes(Carbon::parse('2026-10-19 16:30:00'), '2026-10-19', $this->day()));
        $this->assertSame(0, $this->calc->earlyDepartureMinutes(Carbon::parse('2026-10-19 17:00:00'), '2026-10-19', $this->day()));
        $this->assertSame(0, $this->calc->earlyDepartureMinutes(null, '2026-10-19', $this->day()));
    }

    public function test_the_timezone_decides_the_work_date_and_lateness(): void
    {
        $addis = $this->day(['timezone' => 'Africa/Addis_Ababa', 'start_time' => '08:30', 'grace_minutes' => 15]);

        // 21:30 UTC on the 19th is 00:30 on the 20th in Addis Ababa.
        $this->assertSame('2026-10-20', $this->calc->workDateFor(Carbon::parse('2026-10-19 21:30:00', 'UTC'), $addis));
        // 05:50 UTC is 08:50 local: 20 minutes after 08:30.
        $this->assertSame(20, $this->calc->lateMinutes(Carbon::parse('2026-10-19 05:50:00', 'UTC'), '2026-10-19', $addis));
    }

    public function test_an_overnight_shift_ends_on_the_next_day(): void
    {
        $this->assertTrue($this->calc->crossesMidnight($this->night()));
        $this->assertSame('2026-10-20 06:00:00', $this->calc->shiftEnd('2026-10-19', $this->night())->format('Y-m-d H:i:s'));
        $this->assertFalse($this->calc->shiftHasEnded('2026-10-19', $this->night(), Carbon::parse('2026-10-20 05:59:00')));
        $this->assertTrue($this->calc->shiftHasEnded('2026-10-19', $this->night(), Carbon::parse('2026-10-20 06:01:00')));
    }

    public function test_early_morning_hours_belong_to_the_previous_overnight_shift(): void
    {
        $this->assertSame('2026-10-19', $this->calc->workDateFor(Carbon::parse('2026-10-20 02:00:00'), $this->night())); // Mon shift
        $this->assertSame('2026-10-20', $this->calc->workDateFor(Carbon::parse('2026-10-20 22:30:00'), $this->night()));
        // Sunday 02:00 follows Saturday, which is not a working day: it is Sunday's own date.
        $this->assertSame('2026-10-18', $this->calc->workDateFor(Carbon::parse('2026-10-18 02:00:00'), $this->night()));
    }

    public function test_overnight_lateness_and_early_departure(): void
    {
        $this->assertSame(0, $this->calc->lateMinutes(Carbon::parse('2026-10-19 22:05:00'), '2026-10-19', $this->night()));
        $this->assertSame(50, $this->calc->lateMinutes(Carbon::parse('2026-10-19 22:50:00'), '2026-10-19', $this->night()));
        $this->assertSame(60, $this->calc->earlyDepartureMinutes(Carbon::parse('2026-10-20 05:00:00'), '2026-10-19', $this->night()));
    }
}
