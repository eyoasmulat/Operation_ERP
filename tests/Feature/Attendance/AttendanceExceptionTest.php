<?php

namespace Tests\Feature\Attendance;

use App\Authorization\DataScope;
use App\Models\AttendanceRecord;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Services\Attendance\AttendanceExceptionDetector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesHrFixtures;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AttendanceExceptionTest extends TestCase
{
    use CreatesHrFixtures, InteractsWithAccessControl, RefreshDatabase;

    private User $alice;

    private User $bob;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeHrTime('2026-10-16 09:00:00'); // Friday
        $this->syncPermissions();
        $this->activeDefaultSchedule();

        $unitA = OrganizationalUnit::factory()->create();
        $this->alice = $this->staff(['attendance.view', 'attendance.record'], DataScope::Own, $unitA);
        $this->bob = $this->staff(['attendance.view', 'attendance.record'], DataScope::Own, OrganizationalUnit::factory()->create());
        $this->manager = $this->staff(['attendance.view', 'attendance.manage'], DataScope::Unit, $unitA);
    }

    protected function tearDown(): void
    {
        $this->unfreezeTime();
        parent::tearDown();
    }

    /** @return list<string> */
    private function codes(AttendanceRecord $record): array
    {
        return app(AttendanceExceptionDetector::class)->detect($record->fresh());
    }

    public function test_a_late_arrival_is_flagged_but_does_not_need_review(): void
    {
        Carbon::setTestNow('2026-10-16 09:00:00'); // 08:30 + 15 grace: 30 minutes late
        $this->actingAs($this->alice)->post('/attendance/clock-in');

        $codes = $this->codes(AttendanceRecord::query()->sole());

        $this->assertSame(['late'], $codes);
        $this->assertFalse(app(AttendanceExceptionDetector::class)->needsReview($codes));
    }

    public function test_an_early_departure_is_flagged(): void
    {
        Carbon::setTestNow('2026-10-16 08:30:00');
        $this->actingAs($this->alice)->post('/attendance/clock-in');
        Carbon::setTestNow('2026-10-16 16:30:00');
        $this->actingAs($this->alice)->post('/attendance/clock-out');

        $this->assertSame(['early_departure'], $this->codes(AttendanceRecord::query()->sole()));
        $this->assertSame(60, AttendanceRecord::query()->sole()->early_departure_minutes);
    }

    public function test_a_missing_clock_out_is_only_flagged_once_the_shift_is_over(): void
    {
        Carbon::setTestNow('2026-10-16 08:30:00');
        $this->actingAs($this->alice)->post('/attendance/clock-in');

        Carbon::setTestNow('2026-10-16 12:00:00');
        $this->assertSame([], $this->codes(AttendanceRecord::query()->sole()));

        Carbon::setTestNow('2026-10-16 18:00:00');
        $codes = $this->codes(AttendanceRecord::query()->sole());
        $this->assertSame(['missing_clock_out'], $codes);
        $this->assertTrue(app(AttendanceExceptionDetector::class)->needsReview($codes));
    }

    public function test_a_missing_clock_in_is_flagged_and_the_original_evidence_is_not_altered(): void
    {
        $record = AttendanceRecord::query()->create([
            'employee_profile_id' => $this->alice->employeeProfile->id,
            'work_date' => '2026-10-15', 'status' => 'present', 'source' => 'manual', 'check_out_at' => '2026-10-15 17:00:00',
        ]);

        $this->assertContains('missing_clock_in', $this->codes($record));
        $this->codes($record);
        $this->assertNull($record->fresh()->check_in_at);
    }

    public function test_an_invalid_sequence_is_flagged(): void
    {
        $record = AttendanceRecord::query()->create([
            'employee_profile_id' => $this->alice->employeeProfile->id,
            'work_date' => '2026-10-15', 'status' => 'present', 'source' => 'manual',
            'check_in_at' => '2026-10-15 08:00:00', 'check_out_at' => '2026-10-15 16:00:00',
        ]);
        // A break that starts before the person arrived.
        $record->breaks()->create(['started_at' => '2026-10-15 07:00:00', 'ended_at' => '2026-10-15 07:30:00']);

        $this->assertContains('invalid_sequence', $this->codes($record));
    }

    public function test_overlapping_breaks_are_an_invalid_sequence(): void
    {
        $record = AttendanceRecord::query()->create([
            'employee_profile_id' => $this->alice->employeeProfile->id,
            'work_date' => '2026-10-15', 'status' => 'present', 'source' => 'manual',
            'check_in_at' => '2026-10-15 08:00:00', 'check_out_at' => '2026-10-15 16:00:00',
        ]);
        $record->breaks()->create(['started_at' => '2026-10-15 12:00:00', 'ended_at' => '2026-10-15 12:30:00']);
        $record->breaks()->create(['started_at' => '2026-10-15 12:15:00', 'ended_at' => '2026-10-15 12:45:00']);

        $this->assertContains('invalid_sequence', $this->codes($record));
    }

    public function test_a_clean_record_has_no_exceptions(): void
    {
        $record = AttendanceRecord::query()->create([
            'employee_profile_id' => $this->alice->employeeProfile->id,
            'work_date' => '2026-10-15', 'status' => 'present', 'source' => 'clock',
            'check_in_at' => '2026-10-15 08:30:00', 'check_out_at' => '2026-10-15 17:30:00',
        ]);
        $record->breaks()->create(['started_at' => '2026-10-15 12:00:00', 'ended_at' => '2026-10-15 12:30:00']);

        $this->assertSame([], $this->codes($record));
    }

    public function test_the_exceptions_page_lists_only_records_the_viewer_may_see_and_filters_by_type(): void
    {
        $record = fn (User $u, string $date, array $o = []) => AttendanceRecord::query()->create([
            'employee_profile_id' => $u->employeeProfile->id, 'work_date' => $date, 'status' => 'present', 'source' => 'clock',
            'check_in_at' => "{$date} 08:00:00", ...$o,
        ]);

        $alices = $record($this->alice, '2026-10-14');                              // never clocked out
        $bobs = $record($this->bob, '2026-10-14');                                   // never clocked out
        $late = $record($this->alice, '2026-10-13', ['check_out_at' => '2026-10-13 17:30:00', 'late_minutes' => 20]);

        $ids = fn (User $u, string $query = '') => collect($this->actingAs($u)->get("/attendance/exceptions?month=2026-10{$query}")->assertOk()->inertiaProps('records.data'))->pluck('id')->sort()->values()->all();

        $this->assertEqualsCanonicalizing([$alices->id, $late->id], $ids($this->manager));
        $this->assertSame([$alices->id], $ids($this->manager, '&exception=missing_clock_out'));
        $this->assertSame([$late->id], $ids($this->manager, '&exception=late'));
        $this->assertSame([$alices->id], $ids($this->manager, '&review_only=1'));
        $this->assertEqualsCanonicalizing([$alices->id, $late->id], $ids($this->alice));
        $this->assertNotContains($bobs->id, $ids($this->alice));
        $this->assertSame([$bobs->id], $ids($this->bob));
    }

    public function test_the_exceptions_page_needs_the_view_permission(): void
    {
        $nobody = $this->staff(['attendance.record'], DataScope::Own);

        $this->actingAs($nobody)->get('/attendance/exceptions')->assertForbidden();

        auth()->logout();

        $this->get('/attendance/exceptions')->assertRedirect('/login');
    }

    public function test_the_list_shows_breaks_lateness_and_working_time_together(): void
    {
        Carbon::setTestNow('2026-10-16 08:45:00');
        $this->actingAs($this->alice)->post('/attendance/clock-in');
        Carbon::setTestNow('2026-10-16 12:00:00');
        $this->actingAs($this->alice)->post('/attendance/break/start');
        Carbon::setTestNow('2026-10-16 12:30:00');
        $this->actingAs($this->alice)->post('/attendance/break/end');
        Carbon::setTestNow('2026-10-16 17:30:00');
        $this->actingAs($this->alice)->post('/attendance/clock-out');

        $this->actingAs($this->alice)->get('/attendance')->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('records.data.0.break_minutes', 30)
                ->where('records.data.0.worked_minutes', 495) // 08:45-17:30 is 525 minutes, minus the 30 minute break
                ->where('records.data.0.late_minutes', 0)   // 08:45 is exactly the end of the grace period
                ->where('summary.break_minutes', 30));
    }
}
