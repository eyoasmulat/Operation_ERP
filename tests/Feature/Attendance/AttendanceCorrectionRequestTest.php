<?php

namespace Tests\Feature\Attendance;

use App\Authorization\DataScope;
use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceRecord;
use App\Models\OrganizationalUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHrFixtures;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AttendanceCorrectionRequestTest extends TestCase
{
    use CreatesHrFixtures, InteractsWithAccessControl, RefreshDatabase;

    private User $alice;     // unit A employee

    private User $bob;       // unit B employee

    private User $manager;   // manages unit A

    private User $selfAdmin; // manages everyone, including (in principle) themselves

    private AttendanceRecord $record;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeHrTime();
        $this->syncPermissions();
        $this->activeDefaultSchedule();

        $unitA = OrganizationalUnit::factory()->create();
        $unitB = OrganizationalUnit::factory()->create();

        $this->alice = $this->staff(['attendance.view', 'attendance.record'], DataScope::Own, $unitA);
        $this->bob = $this->staff(['attendance.view', 'attendance.record'], DataScope::Own, $unitB);
        $this->manager = $this->staff(['attendance.view', 'attendance.record', 'attendance.manage'], DataScope::Unit, $unitA);
        $this->selfAdmin = $this->staff(['attendance.view', 'attendance.record', 'attendance.manage'], DataScope::All);

        $this->record = $this->recordFor($this->alice);
    }

    protected function tearDown(): void
    {
        $this->unfreezeTime();
        parent::tearDown();
    }

    private function recordFor(User $user, string $date = '2026-10-15'): AttendanceRecord
    {
        return AttendanceRecord::query()->create([
            'employee_profile_id' => $user->employeeProfile->id,
            'work_date' => $date,
            'check_in_at' => "{$date} 08:00:00",
            'check_out_at' => "{$date} 16:00:00",
            'status' => 'present',
            'source' => 'clock',
        ]);
    }

    /** @return array<string, mixed> */
    private function proposal(array $o = []): array
    {
        return ['status' => 'present', 'check_in_at' => '2026-10-15T08:00:00Z', 'check_out_at' => '2026-10-15T17:00:00Z', 'reason' => 'I worked until 17:00 but forgot to clock out', ...$o];
    }

    private function request(?AttendanceRecord $record = null, array $o = []): void
    {
        $record ??= $this->record;
        $this->actingAs($this->alice)->post("/attendance/records/{$record->id}/corrections", $this->proposal($o))->assertSessionHasNoErrors();
    }

    public function test_an_employee_can_ask_for_a_correction_and_the_record_stays_as_it_was(): void
    {
        $this->request();

        $request = AttendanceCorrectionRequest::query()->sole();
        $this->assertSame('pending', $request->status);
        $this->assertSame($this->alice->id, $request->requested_by);
        $this->assertSame('I worked until 17:00 but forgot to clock out', $request->reason);
        $this->assertSame('2026-10-15T17:00:00+00:00', $request->proposed['check_out_at']);

        $record = $this->record->fresh();
        $this->assertSame('2026-10-15 16:00:00', $record->check_out_at->format('Y-m-d H:i:s'));
        $this->assertSame(0, $record->adjustments()->count());
    }

    public function test_a_reason_is_required_and_the_proposal_is_validated(): void
    {
        $post = fn (array $o) => $this->actingAs($this->alice)->post("/attendance/records/{$this->record->id}/corrections", $this->proposal($o));

        $post(['reason' => ''])->assertSessionHasErrors('reason');
        $post(['status' => 'on_the_moon'])->assertSessionHasErrors('status');
        $post(['check_out_at' => '2026-10-15T07:00:00Z'])->assertSessionHasErrors('access'); // before check-in
        $post(['check_in_at' => null])->assertSessionHasErrors('access');                    // check-out without check-in

        $this->assertSame(0, AttendanceCorrectionRequest::query()->count());
    }

    public function test_only_the_owner_can_ask_and_only_one_request_can_wait_at_a_time(): void
    {
        $this->actingAs($this->bob)->post("/attendance/records/{$this->record->id}/corrections", $this->proposal())->assertForbidden();
        $this->actingAs($this->manager)->post("/attendance/records/{$this->record->id}/corrections", $this->proposal())->assertForbidden();
        $this->actingAs($this->alice)->get("/attendance/records/{$this->record->id}/corrections/create")->assertOk();
        $this->actingAs($this->bob)->get("/attendance/records/{$this->record->id}/corrections/create")->assertForbidden();

        $this->request();
        $this->actingAs($this->alice)->post("/attendance/records/{$this->record->id}/corrections", $this->proposal())->assertSessionHasErrors('access');

        $this->assertSame(1, AttendanceCorrectionRequest::query()->count());
    }

    public function test_approval_applies_the_change_and_keeps_the_original_evidence(): void
    {
        $this->request();
        $request = AttendanceCorrectionRequest::query()->sole();

        $this->actingAs($this->manager)->post("/attendance/corrections/{$request->id}/approve", ['review_note' => 'Confirmed with the gate log'])->assertSessionHasNoErrors();

        $record = $this->record->fresh();
        $this->assertSame('2026-10-15 17:00:00', $record->check_out_at->format('Y-m-d H:i:s'));

        $request->refresh();
        $this->assertSame('approved', $request->status);
        $this->assertSame($this->manager->id, $request->reviewed_by);
        $this->assertNotNull($request->reviewed_at);
        $this->assertNotNull($request->applied_at);
        $this->assertSame('Confirmed with the gate log', $request->review_note);

        $adjustment = $record->adjustments()->sole();
        $this->assertSame($request->attendance_adjustment_id, $adjustment->id);
        $this->assertSame($this->manager->id, $adjustment->changed_by);
        $this->assertSame('2026-10-15T16:00:00+00:00', $adjustment->before['check_out_at'], 'the original punch is preserved');
        $this->assertSame('2026-10-15T17:00:00+00:00', $adjustment->after['check_out_at']);
        $this->assertStringContainsString('forgot to clock out', $adjustment->reason);
    }

    public function test_rejection_needs_a_reason_and_changes_nothing(): void
    {
        $this->request();
        $request = AttendanceCorrectionRequest::query()->sole();

        $this->actingAs($this->manager)->post("/attendance/corrections/{$request->id}/reject", ['review_note' => ''])->assertSessionHasErrors('review_note');
        $this->assertSame('pending', $request->fresh()->status);

        $this->actingAs($this->manager)->post("/attendance/corrections/{$request->id}/reject", ['review_note' => 'No evidence'])->assertSessionHasNoErrors();

        $request->refresh();
        $this->assertSame('rejected', $request->status);
        $this->assertSame($this->manager->id, $request->reviewed_by);
        $this->assertSame('No evidence', $request->review_note);
        $this->assertNull($request->applied_at);
        $this->assertSame(0, $this->record->adjustments()->count());
        $this->assertSame('2026-10-15 16:00:00', $this->record->fresh()->check_out_at->format('Y-m-d H:i:s'));
    }

    public function test_a_decided_request_cannot_be_decided_again(): void
    {
        $this->request();
        $request = AttendanceCorrectionRequest::query()->sole();
        $this->actingAs($this->manager)->post("/attendance/corrections/{$request->id}/reject", ['review_note' => 'No']);

        $this->actingAs($this->manager)->post("/attendance/corrections/{$request->id}/approve")->assertForbidden();
        $this->assertSame('rejected', $request->fresh()->status);
    }

    public function test_nobody_decides_their_own_request_and_scope_is_respected(): void
    {
        // A person who could approve others still cannot approve a request about their own attendance.
        $ownRecord = $this->recordFor($this->selfAdmin);
        $this->actingAs($this->selfAdmin)->post("/attendance/records/{$ownRecord->id}/corrections", $this->proposal())->assertSessionHasNoErrors();
        $own = AttendanceCorrectionRequest::query()->where('attendance_record_id', $ownRecord->id)->sole();
        $this->actingAs($this->selfAdmin)->post("/attendance/corrections/{$own->id}/approve")->assertForbidden();

        // A manager of another unit cannot decide it either; neither can the employee.
        $this->request();
        $request = AttendanceCorrectionRequest::query()->where('attendance_record_id', $this->record->id)->sole();
        $otherManager = $this->staff(['attendance.view', 'attendance.manage'], DataScope::Unit, OrganizationalUnit::factory()->create());
        $this->actingAs($otherManager)->post("/attendance/corrections/{$request->id}/approve")->assertForbidden();
        $this->actingAs($this->alice)->post("/attendance/corrections/{$request->id}/approve")->assertForbidden();

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame('pending', $own->fresh()->status);
    }

    public function test_the_requester_can_withdraw_but_nobody_else(): void
    {
        $this->request();
        $request = AttendanceCorrectionRequest::query()->sole();

        $this->actingAs($this->manager)->post("/attendance/corrections/{$request->id}/cancel")->assertForbidden();
        $this->actingAs($this->alice)->post("/attendance/corrections/{$request->id}/cancel")->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $request->fresh()->status);

        // And a new request can now be made.
        $this->request();
        $this->assertSame(2, AttendanceCorrectionRequest::query()->count());
    }

    public function test_the_list_only_shows_requests_the_viewer_may_see(): void
    {
        $this->request();
        $bobsRecord = $this->recordFor($this->bob);
        $this->actingAs($this->bob)->post("/attendance/records/{$bobsRecord->id}/corrections", $this->proposal())->assertSessionHasNoErrors();

        $ids = fn (User $u) => collect($this->actingAs($u)->getJson('/attendance/corrections/cards')->assertOk()->json('data'))->pluck('employee_id')->all();

        $this->assertSame([$this->alice->employeeProfile->id], $ids($this->alice));
        $this->assertSame([$this->alice->employeeProfile->id], $ids($this->manager));
        $this->assertEqualsCanonicalizing([$this->alice->employeeProfile->id, $this->bob->employeeProfile->id], $ids($this->selfAdmin));
    }

    public function test_an_approved_request_can_close_a_break_that_was_never_ended(): void
    {
        $this->record->breaks()->create(['started_at' => '2026-10-15 12:00:00']);

        $this->request($this->record, ['open_break_ended_at' => '2026-10-15T12:30:00Z']);
        $request = AttendanceCorrectionRequest::query()->sole();
        $this->actingAs($this->manager)->post("/attendance/corrections/{$request->id}/approve")->assertSessionHasNoErrors();

        $record = $this->record->fresh()->load('breaks');
        $this->assertSame(30, $record->breakMinutes());

        $adjustment = $record->adjustments()->sole();
        $this->assertNull($adjustment->before['breaks'][0]['ended_at'], 'the original open break is kept in the history');
        $this->assertSame('2026-10-15T12:30:00+00:00', $adjustment->after['breaks'][0]['ended_at']);
    }

    public function test_a_correction_that_would_leave_breaks_outside_the_day_is_refused(): void
    {
        $this->record->breaks()->create(['started_at' => '2026-10-15 12:00:00', 'ended_at' => '2026-10-15 12:30:00']);
        $this->request($this->record, ['check_out_at' => '2026-10-15T11:00:00Z']);
        $request = AttendanceCorrectionRequest::query()->sole();

        $this->actingAs($this->manager)->post("/attendance/corrections/{$request->id}/approve")->assertSessionHasErrors('access');

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(0, $this->record->adjustments()->count());
    }

    public function test_a_managers_direct_correction_can_also_close_an_open_break_and_is_logged(): void
    {
        $this->record->breaks()->create(['started_at' => '2026-10-15 12:00:00']);

        $this->actingAs($this->manager)->put("/attendance/records/{$this->record->id}", [
            'status' => 'present', 'check_in_at' => '2026-10-15T08:00:00Z', 'check_out_at' => '2026-10-15T16:00:00Z',
            'open_break_ended_at' => '2026-10-15T12:20:00Z', 'reason' => 'Employee confirmed the break ended at 12:20',
        ])->assertSessionHasNoErrors();

        $this->assertSame(20, $this->record->fresh()->breakMinutes());
        $this->assertSame(1, $this->record->adjustments()->count());
    }

    public function test_the_page_counts_requests_by_status_and_the_decided_table_filters_them(): void
    {
        $this->request();
        $this->actingAs($this->manager)->getJson('/attendance/corrections/cards')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->manager)->get('/attendance/corrections')->assertInertia(fn ($page) => $page->where('counts.pending', 1)->where('counts.approved', 0));

        $request = AttendanceCorrectionRequest::query()->sole();
        $this->actingAs($this->manager)->post("/attendance/corrections/{$request->id}/approve")->assertSessionHasNoErrors();

        $decided = fn (string $query) => $this->actingAs($this->manager)->getJson("/attendance/corrections/data?{$query}")->assertOk();

        $decided('status=approved&month=2026-10')->assertJsonCount(1, 'data');
        $decided('status=all&month=2026-10')->assertJsonCount(1, 'data');
        $decided('status=rejected&month=2026-10')->assertJsonCount(0, 'data');
        $decided('status=approved&month=2026-09')->assertJsonCount(0, 'data'); // the month is the month of the record
        $this->actingAs($this->manager)->getJson('/attendance/corrections/cards')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->manager)->get('/attendance/corrections')->assertInertia(fn ($page) => $page->where('counts.pending', 0)->where('counts.approved', 1));

        $this->actingAs($this->bob)->getJson('/attendance/corrections/data?status=all&month=2026-10')->assertOk()->assertJsonCount(0, 'data');
    }
}
