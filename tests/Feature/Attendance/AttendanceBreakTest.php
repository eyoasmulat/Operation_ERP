<?php

namespace Tests\Feature\Attendance;

use App\Authorization\DataScope;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Services\Attendance\AttendanceExceptionDetector;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesHrFixtures;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AttendanceBreakTest extends TestCase
{
    use CreatesHrFixtures, InteractsWithAccessControl, RefreshDatabase;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeHrTime('2026-10-19 08:30:00');
        $this->syncPermissions();
        $this->activeDefaultSchedule();

        $this->employee = $this->staff(['attendance.view', 'attendance.record'], DataScope::Own, OrganizationalUnit::factory()->create());
    }

    protected function tearDown(): void
    {
        $this->unfreezeTime();
        parent::tearDown();
    }

    private function at(string $time): void
    {
        Carbon::setTestNow("2026-10-19 {$time}:00");
    }

    private function asEmployee(string $uri): TestResponse
    {
        return $this->actingAs($this->employee)->post($uri);
    }

    public function test_a_break_cannot_start_before_clocking_in(): void
    {
        $this->asEmployee('/attendance/break/start')->assertSessionHasErrors('access');

        $this->assertSame(0, AttendanceBreak::query()->count());
    }

    public function test_a_break_has_a_start_and_an_end_and_its_duration_is_recorded(): void
    {
        $this->asEmployee('/attendance/clock-in');
        $this->at('12:00');
        $this->asEmployee('/attendance/break/start')->assertSessionHasNoErrors();
        $this->at('12:45');
        $this->asEmployee('/attendance/break/end')->assertSessionHasNoErrors();

        $break = AttendanceBreak::query()->sole();
        $this->assertSame('2026-10-19 12:00:00', $break->started_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-19 12:45:00', $break->ended_at->format('Y-m-d H:i:s'));
        $this->assertSame(2700, $break->seconds());
        $this->assertSame($this->employee->id, $break->recorded_by);
    }

    public function test_breaks_cannot_overlap_and_an_unstarted_break_cannot_end(): void
    {
        $this->asEmployee('/attendance/clock-in');
        $this->asEmployee('/attendance/break/end')->assertSessionHasErrors('access');

        $this->at('12:00');
        $this->asEmployee('/attendance/break/start')->assertSessionHasNoErrors();
        $this->asEmployee('/attendance/break/start')->assertSessionHasErrors('access');

        $this->assertSame(1, AttendanceBreak::query()->count());
    }

    public function test_the_database_itself_allows_one_open_break_per_record(): void
    {
        $this->asEmployee('/attendance/clock-in');
        $record = AttendanceRecord::query()->sole();
        $record->breaks()->create(['started_at' => '2026-10-19 12:00:00']);

        $this->expectException(QueryException::class);
        $record->breaks()->create(['started_at' => '2026-10-19 12:10:00']);
    }

    public function test_several_breaks_in_one_day_are_allowed_and_added_up(): void
    {
        $this->asEmployee('/attendance/clock-in');
        $this->at('10:00');
        $this->asEmployee('/attendance/break/start');
        $this->at('10:15');
        $this->asEmployee('/attendance/break/end');
        $this->at('13:00');
        $this->asEmployee('/attendance/break/start');
        $this->at('13:30');
        $this->asEmployee('/attendance/break/end')->assertSessionHasNoErrors();
        $this->at('17:30');
        $this->asEmployee('/attendance/clock-out')->assertSessionHasNoErrors();

        $record = AttendanceRecord::query()->sole();
        $this->assertSame(2, $record->breaks()->count());
        $this->assertSame(45, $record->breakMinutes());
        $this->assertSame(540, $record->grossMinutes());
        $this->assertSame(495, $record->workedMinutes(), 'gross working time minus the breaks taken');
    }

    public function test_clocking_out_while_on_a_break_is_refused_and_nothing_is_assumed(): void
    {
        $this->asEmployee('/attendance/clock-in');
        $this->at('12:00');
        $this->asEmployee('/attendance/break/start');
        $this->at('17:30');

        $this->asEmployee('/attendance/clock-out')->assertSessionHasErrors('access');

        $this->assertNull(AttendanceRecord::query()->sole()->check_out_at);
        $this->assertNull(AttendanceBreak::query()->sole()->ended_at);
    }

    public function test_no_break_after_clocking_out(): void
    {
        $this->asEmployee('/attendance/clock-in');
        $this->at('17:30');
        $this->asEmployee('/attendance/clock-out');

        $this->asEmployee('/attendance/break/start')->assertSessionHasErrors('access');
    }

    public function test_an_open_break_is_not_counted_and_is_flagged_for_review(): void
    {
        $this->asEmployee('/attendance/clock-in');
        $this->at('12:00');
        $this->asEmployee('/attendance/break/start');
        // The day ends with the break still open (the employee never ended it and nobody clocked them out).
        Carbon::setTestNow('2026-10-20 09:00:00');

        $record = AttendanceRecord::query()->sole();
        $this->assertSame(0, $record->breakMinutes());

        $codes = app(AttendanceExceptionDetector::class)->detect($record);
        $this->assertContains('incomplete_break', $codes);
        $this->assertContains('missing_clock_out', $codes);
    }

    public function test_breaking_needs_the_record_permission_and_an_employee_record(): void
    {
        $viewer = $this->staff(['attendance.view'], DataScope::Own);
        $loginOnly = $this->userWithPermissions(['attendance.view', 'attendance.record'], DataScope::Own);

        $this->actingAs($viewer)->post('/attendance/break/start')->assertForbidden();
        $this->actingAs($viewer)->post('/attendance/break/end')->assertForbidden();
        $this->actingAs($loginOnly)->post('/attendance/break/start')->assertSessionHasErrors('access');
    }

    public function test_the_today_card_offers_the_right_break_buttons(): void
    {
        $state = fn () => $this->actingAs($this->employee)->get('/attendance')->assertOk();

        $state()->assertInertia(fn ($page) => $page->where('today.can_start_break', false)->where('today.can_end_break', false));

        $this->asEmployee('/attendance/clock-in');
        $state()->assertInertia(fn ($page) => $page->where('today.can_start_break', true)->where('today.can_end_break', false)->where('today.can_clock_out', true));

        $this->asEmployee('/attendance/break/start');
        $state()->assertInertia(fn ($page) => $page->where('today.can_start_break', false)->where('today.can_end_break', true)->where('today.can_clock_out', false)->where('today.on_break', true));
    }
}
