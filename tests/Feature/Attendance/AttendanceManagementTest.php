<?php

namespace Tests\Feature\Attendance;

use App\Authorization\DataScope;
use App\Models\AttendanceRecord;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesHrFixtures;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AttendanceManagementTest extends TestCase
{
    use CreatesHrFixtures, InteractsWithAccessControl, RefreshDatabase;

    private OrganizationalUnit $unitA;

    private OrganizationalUnit $unitB;

    private User $alice;    // unit A employee

    private User $bob;      // unit B employee

    private User $manager;  // manages unit A

    private User $everyone; // sees everyone, manages nobody

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeHrTime();
        $this->syncPermissions();
        $this->activeDefaultSchedule();

        $this->unitA = OrganizationalUnit::factory()->create();
        $this->unitB = OrganizationalUnit::factory()->create();

        $this->alice = $this->staff(['attendance.view', 'attendance.record'], DataScope::Own, $this->unitA);
        $this->bob = $this->staff(['attendance.view', 'attendance.record'], DataScope::Own, $this->unitB);
        $this->manager = $this->staff(['attendance.view', 'attendance.record', 'attendance.manage'], DataScope::Unit, $this->unitA);
        $this->everyone = $this->staff(['attendance.view'], DataScope::All);
    }

    protected function tearDown(): void
    {
        $this->unfreezeTime();
        parent::tearDown();
    }

    private function recordFor(User $user, string $date = '2026-10-15', string $status = 'present'): AttendanceRecord
    {
        return AttendanceRecord::query()->create([
            'employee_profile_id' => $user->employeeProfile->id,
            'work_date' => $date,
            'check_in_at' => "{$date} 08:00:00",
            'check_out_at' => "{$date} 16:00:00",
            'status' => $status,
            'source' => 'clock',
        ]);
    }

    /** @return list<int> */
    private function listedIds($response): array
    {
        return collect($response->inertiaProps('records.data'))->pluck('id')->sort()->values()->all();
    }

    private function entry(User $for, array $overrides = []): array
    {
        return [
            'employee_profile_id' => $for->employeeProfile->id,
            'work_date' => '2026-10-16',
            'status' => 'present',
            'check_in_at' => '2026-10-16T08:00:00Z',
            'check_out_at' => '2026-10-16T16:30:00Z',
            'note' => 'Worked from the office',
            'reason' => 'Forgot to clock in',
            ...$overrides,
        ];
    }

    public function test_the_list_only_contains_records_the_user_may_see(): void
    {
        $alices = $this->recordFor($this->alice);
        $bobs = $this->recordFor($this->bob);
        $managers = $this->recordFor($this->manager);

        $this->assertSame([$alices->id], $this->listedIds($this->actingAs($this->alice)->get('/attendance')->assertOk()));
        $this->assertSame([$bobs->id], $this->listedIds($this->actingAs($this->bob)->get('/attendance')));
        $this->assertEqualsCanonicalizing([$alices->id, $managers->id], $this->listedIds($this->actingAs($this->manager)->get('/attendance')));
        $this->assertEqualsCanonicalizing([$alices->id, $bobs->id, $managers->id], $this->listedIds($this->actingAs($this->everyone)->get('/attendance')));
    }

    public function test_filters_never_reach_outside_the_users_scope(): void
    {
        $this->recordFor($this->bob);

        $this->assertSame([], $this->listedIds($this->actingAs($this->alice)->get("/attendance?employee={$this->bob->employeeProfile->id}")));
        $this->assertSame([], $this->listedIds($this->actingAs($this->manager)->get("/attendance?unit={$this->unitB->id}")));
    }

    public function test_the_list_is_filtered_by_month_and_status(): void
    {
        $october = $this->recordFor($this->alice, '2026-10-15');
        $september = $this->recordFor($this->alice, '2026-09-30', 'late');

        $this->assertSame([$october->id], $this->listedIds($this->actingAs($this->alice)->get('/attendance')));
        $this->assertSame([$september->id], $this->listedIds($this->actingAs($this->alice)->get('/attendance?month=2026-09')));
        $this->assertSame([], $this->listedIds($this->actingAs($this->alice)->get('/attendance?month=2026-10&status=late')));
        $this->assertSame([$september->id], $this->listedIds($this->actingAs($this->alice)->get('/attendance?month=2026-09&status=late')));
        // A broken month falls back to the current one instead of failing.
        $this->assertSame([$october->id], $this->listedIds($this->actingAs($this->alice)->get('/attendance?month=nonsense')));
    }

    public function test_the_list_is_filtered_by_specific_date(): void
    {
        $day1 = $this->recordFor($this->alice, '2026-10-15');
        $day2 = $this->recordFor($this->alice, '2026-10-16');

        $this->assertEqualsCanonicalizing([$day1->id, $day2->id], $this->listedIds($this->actingAs($this->alice)->get('/attendance?month=2026-10')));
        $this->assertSame([$day1->id], $this->listedIds($this->actingAs($this->alice)->get('/attendance?date=2026-10-15')));
        $this->assertSame([$day2->id], $this->listedIds($this->actingAs($this->alice)->get('/attendance?date=2026-10-16')));
        $this->assertSame([], $this->listedIds($this->actingAs($this->alice)->get('/attendance?date=2026-10-17')));
    }

    public function test_the_summary_counts_the_filtered_records_and_hours(): void
    {
        $this->recordFor($this->alice, '2026-10-14', 'present');
        $this->recordFor($this->alice, '2026-10-15', 'late');
        $this->recordFor($this->alice, '2026-10-16', 'present');

        $this->actingAs($this->alice)->get('/attendance')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.by_status.present', 2)
                ->where('summary.by_status.late', 1)
                ->where('summary.worked_minutes', 3 * 480));
    }

    public function test_a_manager_can_add_a_record_with_a_reason_and_it_is_logged(): void
    {
        $this->actingAs($this->manager)->post('/attendance/records', $this->entry($this->alice))->assertSessionHasNoErrors();

        $record = AttendanceRecord::query()->firstOrFail();
        $this->assertSame($this->alice->employeeProfile->id, $record->employee_profile_id);
        $this->assertSame('manual', $record->source);
        $this->assertSame($this->manager->id, $record->recorded_by);
        $this->assertSame('2026-10-16 08:00:00', $record->check_in_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-16 16:30:00', $record->check_out_at->format('Y-m-d H:i:s'));

        $adjustment = $record->adjustments()->firstOrFail();
        $this->assertSame('created', $adjustment->action);
        $this->assertSame('Forgot to clock in', $adjustment->reason);
        $this->assertSame($this->manager->id, $adjustment->changed_by);
        $this->assertNull($adjustment->before);
        $this->assertSame('present', $adjustment->after['status']);
    }

    public function test_a_reason_is_required(): void
    {
        $this->actingAs($this->manager)->post('/attendance/records', $this->entry($this->alice, ['reason' => '']))->assertSessionHasErrors('reason');

        $this->assertSame(0, AttendanceRecord::query()->count());
    }

    public function test_the_entry_is_validated(): void
    {
        $post = fn (array $o) => $this->actingAs($this->manager)->post('/attendance/records', $this->entry($this->alice, $o));

        $post(['status' => 'on_the_moon'])->assertSessionHasErrors('status');
        $post(['work_date' => 'yesterday'])->assertSessionHasErrors('work_date');
        $post(['work_date' => '2026-10-20'])->assertSessionHasErrors('access'); // future
        $post(['check_out_at' => '2026-10-16T07:00:00Z'])->assertSessionHasErrors('access'); // before check-in
        $post(['check_in_at' => null, 'check_out_at' => '2026-10-16T16:00:00Z'])->assertSessionHasErrors('access');
        $post(['check_in_at' => '2026-10-19T12:00:00Z', 'work_date' => '2026-10-19'])->assertSessionHasErrors('access'); // later today

        $this->assertSame(0, AttendanceRecord::query()->count());
    }

    public function test_only_one_record_per_person_per_day(): void
    {
        $this->actingAs($this->manager)->post('/attendance/records', $this->entry($this->alice))->assertSessionHasNoErrors();
        $this->actingAs($this->manager)->post('/attendance/records', $this->entry($this->alice))->assertSessionHasErrors('access');

        $this->assertSame(1, AttendanceRecord::query()->count());
    }

    public function test_a_manager_cannot_add_records_outside_their_scope(): void
    {
        $this->actingAs($this->manager)->post('/attendance/records', $this->entry($this->bob))->assertForbidden();

        $this->assertSame(0, AttendanceRecord::query()->count());
    }

    public function test_nobody_can_add_a_record_for_themselves(): void
    {
        $this->actingAs($this->manager)->post('/attendance/records', $this->entry($this->manager))->assertSessionHasErrors('access');

        $this->assertSame(0, AttendanceRecord::query()->count());
    }

    public function test_people_without_the_manage_permission_cannot_add_or_correct(): void
    {
        $record = $this->recordFor($this->alice);

        $this->actingAs($this->alice)->get('/attendance/records/create')->assertForbidden();
        $this->actingAs($this->alice)->post('/attendance/records', $this->entry($this->bob))->assertForbidden();
        $this->actingAs($this->everyone)->get("/attendance/records/{$record->id}/edit")->assertForbidden();
        $this->actingAs($this->everyone)->put("/attendance/records/{$record->id}", ['status' => 'absent', 'reason' => 'x'])->assertForbidden();

        $this->assertSame('present', $record->fresh()->status);
    }

    public function test_a_manager_can_correct_a_record_and_the_history_keeps_both_versions(): void
    {
        $record = $this->recordFor($this->alice);

        $this->actingAs($this->manager)->put("/attendance/records/{$record->id}", [
            'status' => 'late',
            'check_in_at' => '2026-10-15T09:30:00Z',
            'check_out_at' => '2026-10-15T17:00:00Z',
            'note' => 'Bus strike',
            'reason' => 'Corrected after talking to Alice',
        ])->assertSessionHasNoErrors();

        $record->refresh();
        $this->assertSame('late', $record->status);
        $this->assertSame('2026-10-15 09:30:00', $record->check_in_at->format('Y-m-d H:i:s'));
        $this->assertSame('Bus strike', $record->note);
        $this->assertSame('2026-10-15', $record->work_date->toDateString(), 'the date never changes');
        $this->assertSame($this->alice->employeeProfile->id, $record->employee_profile_id, 'the person never changes');

        $adjustment = $record->adjustments()->firstOrFail();
        $this->assertSame('corrected', $adjustment->action);
        $this->assertSame('present', $adjustment->before['status']);
        $this->assertSame('late', $adjustment->after['status']);
        $this->assertSame('Corrected after talking to Alice', $adjustment->reason);
    }

    public function test_a_correction_needs_a_reason(): void
    {
        $record = $this->recordFor($this->alice);

        $this->actingAs($this->manager)->put("/attendance/records/{$record->id}", ['status' => 'absent'])->assertSessionHasErrors('reason');

        $this->assertSame('present', $record->fresh()->status);
        $this->assertSame(0, $record->adjustments()->count());
    }

    public function test_a_manager_cannot_correct_records_outside_their_scope_or_their_own(): void
    {
        $bobs = $this->recordFor($this->bob);
        $own = $this->recordFor($this->manager);
        $change = ['status' => 'absent', 'reason' => 'x'];

        $this->actingAs($this->manager)->get("/attendance/records/{$bobs->id}/edit")->assertForbidden();
        $this->actingAs($this->manager)->put("/attendance/records/{$bobs->id}", $change)->assertForbidden();
        $this->actingAs($this->manager)->get("/attendance/records/{$own->id}/edit")->assertForbidden();
        $this->actingAs($this->manager)->put("/attendance/records/{$own->id}", $change)->assertForbidden();

        $this->assertSame('present', $bobs->fresh()->status);
        $this->assertSame('present', $own->fresh()->status);
    }

    public function test_the_edit_page_shows_the_history_newest_first(): void
    {
        $record = $this->recordFor($this->alice);
        $this->actingAs($this->manager)->put("/attendance/records/{$record->id}", ['status' => 'late', 'reason' => 'first fix']);
        $this->actingAs($this->manager)->put("/attendance/records/{$record->id}", ['status' => 'remote', 'reason' => 'second fix']);

        $this->actingAs($this->manager)->get("/attendance/records/{$record->id}/edit")->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('attendance/form')
                ->where('employee.id', $this->alice->employeeProfile->id)
                ->where('adjustments.0.reason', 'second fix')
                ->where('adjustments.1.reason', 'first fix'));
    }

    public function test_the_create_page_only_offers_people_the_user_may_manage(): void
    {
        $ids = collect($this->actingAs($this->manager)->get('/attendance/records/create')->assertOk()->inertiaProps('employees'))->pluck('id')->all();

        $this->assertContains($this->alice->employeeProfile->id, $ids);
        $this->assertNotContains($this->bob->employeeProfile->id, $ids, 'outside the unit');
        $this->assertNotContains($this->manager->employeeProfile->id, $ids, 'not themselves');
    }

    public function test_archived_employees_keep_their_history_visible(): void
    {
        $record = $this->recordFor($this->alice);
        $this->alice->employeeProfile->delete();
        $this->flushAccess();

        $this->assertSame([$record->id], $this->listedIds($this->actingAs($this->everyone)->get('/attendance')));
    }

    public function test_deleting_an_employee_record_is_blocked_while_attendance_exists(): void
    {
        $this->recordFor($this->alice);

        $this->expectException(QueryException::class);
        EmployeeProfile::query()->whereKey($this->alice->employeeProfile->id)->forceDelete();
    }
}
