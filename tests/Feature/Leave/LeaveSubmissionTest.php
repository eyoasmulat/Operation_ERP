<?php

namespace Tests\Feature\Leave;

use App\Authorization\DataScope;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OrganizationalUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHrFixtures;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class LeaveSubmissionTest extends TestCase
{
    use CreatesHrFixtures, InteractsWithAccessControl, RefreshDatabase;

    private LeaveType $annual;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeHrTime();
        $this->syncPermissions();

        $this->annual = LeaveType::factory()->create(['name' => 'Annual', 'code' => 'ANNUAL', 'annual_days' => 10]);
        $this->employee = $this->staff(['leave.view', 'leave.request'], DataScope::Own, OrganizationalUnit::factory()->create());
    }

    protected function tearDown(): void
    {
        $this->unfreezeTime();
        parent::tearDown();
    }

    private function submit(array $overrides = [], ?User $user = null)
    {
        return $this->actingAs($user ?? $this->employee)->post('/leave', [
            'leave_type_id' => $this->annual->id,
            'start_date' => '2026-10-21',
            'end_date' => '2026-10-23',
            ...$overrides,
        ]);
    }

    public function test_an_employee_can_request_leave_and_it_waits_for_approval(): void
    {
        $response = $this->submit(['reason' => 'Family event']);

        $leave = LeaveRequest::query()->firstOrFail();
        $response->assertRedirect(route('leave.show', $leave));

        $this->assertSame($this->employee->employeeProfile->id, $leave->employee_profile_id);
        $this->assertSame('pending', $leave->status);
        $this->assertSame(3.0, $leave->days);
        $this->assertSame('2026-10-21', $leave->start_date->toDateString());
        $this->assertSame($this->employee->id, $leave->requested_by);
        $this->assertDatabaseHas('leave_request_events', ['leave_request_id' => $leave->id, 'action' => 'submitted', 'to_status' => 'pending', 'actor_id' => $this->employee->id]);
    }

    public function test_weekends_are_not_counted(): void
    {
        // Friday 23 Oct to Tuesday 27 Oct = Fri, Mon, Tue.
        $this->submit(['start_date' => '2026-10-23', 'end_date' => '2026-10-27']);

        $this->assertSame(3.0, LeaveRequest::query()->firstOrFail()->days);
    }

    public function test_a_period_with_no_working_days_is_refused(): void
    {
        $this->submit(['start_date' => '2026-10-24', 'end_date' => '2026-10-25'])->assertSessionHasErrors('access');

        $this->assertSame(0, LeaveRequest::query()->count());
    }

    public function test_a_half_day_counts_as_half_and_must_be_a_single_date(): void
    {
        $this->submit(['start_date' => '2026-10-21', 'end_date' => '2026-10-21', 'is_half_day' => true]);
        $this->assertSame(0.5, LeaveRequest::query()->firstOrFail()->days);

        $this->submit(['start_date' => '2026-10-26', 'end_date' => '2026-10-27', 'is_half_day' => true])->assertSessionHasErrors('access');
        $this->assertSame(1, LeaveRequest::query()->count());
    }

    public function test_a_type_can_forbid_half_days(): void
    {
        $this->annual->update(['allows_half_day' => false]);

        $this->submit(['end_date' => '2026-10-21', 'start_date' => '2026-10-21', 'is_half_day' => true])->assertSessionHasErrors('access');
        $this->assertSame(0, LeaveRequest::query()->count());
    }

    public function test_the_form_is_validated(): void
    {
        $this->actingAs($this->employee)->post('/leave', [])->assertSessionHasErrors(['leave_type_id', 'start_date', 'end_date']);
        $this->submit(['start_date' => '2026-10-23', 'end_date' => '2026-10-21'])->assertSessionHasErrors('end_date');
        $this->submit(['leave_type_id' => 99999])->assertSessionHasErrors('leave_type_id');
        $this->submit(['start_date' => '21/10/2026'])->assertSessionHasErrors('start_date');

        $this->assertSame(0, LeaveRequest::query()->count());
    }

    public function test_an_inactive_type_cannot_be_requested(): void
    {
        $this->annual->update(['is_active' => false]);

        $this->submit()->assertSessionHasErrors('leave_type_id');
        $this->assertSame(0, LeaveRequest::query()->count());
    }

    public function test_the_annual_allowance_cannot_be_exceeded(): void
    {
        $short = LeaveType::factory()->create(['annual_days' => 2]);

        $this->submit(['leave_type_id' => $short->id])->assertSessionHasErrors('access');
        $this->assertSame(0, LeaveRequest::query()->count());

        // Two days fit.
        $this->submit(['leave_type_id' => $short->id, 'end_date' => '2026-10-22']);
        $this->assertSame(1, LeaveRequest::query()->count());

        // Pending days already count against the balance.
        $this->submit(['leave_type_id' => $short->id, 'start_date' => '2026-10-26', 'end_date' => '2026-10-26'])->assertSessionHasErrors('access');
        $this->assertSame(1, LeaveRequest::query()->count());
    }

    public function test_a_type_without_an_allowance_has_no_limit(): void
    {
        $unlimited = LeaveType::factory()->create(['annual_days' => null]);

        $this->submit(['leave_type_id' => $unlimited->id, 'start_date' => '2026-10-21', 'end_date' => '2026-12-18']);

        $this->assertSame(1, LeaveRequest::query()->count());
    }

    public function test_overlapping_requests_are_refused_but_adjacent_and_cancelled_ones_are_fine(): void
    {
        $this->submit();
        $this->submit(['start_date' => '2026-10-23', 'end_date' => '2026-10-26'])->assertSessionHasErrors('access');
        $this->assertSame(1, LeaveRequest::query()->count());

        // The next working day is free.
        $this->submit(['start_date' => '2026-10-26', 'end_date' => '2026-10-26']);
        $this->assertSame(2, LeaveRequest::query()->count());

        // A cancelled request no longer blocks its dates.
        LeaveRequest::query()->where('start_date', '2026-10-21')->update(['status' => 'cancelled']);
        $this->submit(['start_date' => '2026-10-21', 'end_date' => '2026-10-22']);
        $this->assertSame(3, LeaveRequest::query()->count());
    }

    public function test_requests_cannot_start_too_far_in_the_past(): void
    {
        $this->submit(['start_date' => '2026-10-05', 'end_date' => '2026-10-05'])->assertSessionHasErrors('access');
        $this->assertSame(0, LeaveRequest::query()->count());

        // Wednesday 14 Oct is within the 7-day window.
        $this->submit(['start_date' => '2026-10-14', 'end_date' => '2026-10-14']);
        $this->assertSame(1, LeaveRequest::query()->count());
    }

    public function test_a_type_that_needs_no_approval_is_approved_at_once(): void
    {
        $free = LeaveType::factory()->create(['requires_approval' => false, 'annual_days' => null]);

        $this->submit(['leave_type_id' => $free->id]);

        $leave = LeaveRequest::query()->firstOrFail();
        $this->assertSame('approved', $leave->status);
        $this->assertDatabaseHas('leave_request_events', ['leave_request_id' => $leave->id, 'action' => 'auto_approved', 'to_status' => 'approved']);
    }

    public function test_someone_without_an_employee_record_cannot_request_leave(): void
    {
        $loginOnly = $this->userWithPermissions(['leave.view', 'leave.request'], DataScope::Own);

        $this->submit([], $loginOnly)->assertSessionHasErrors('access');
        $this->assertSame(0, LeaveRequest::query()->count());
    }

    public function test_an_archived_employee_cannot_request_leave(): void
    {
        $this->employee->employeeProfile->delete();
        $this->flushAccess();

        $this->submit([], User::query()->find($this->employee->id))->assertSessionHasErrors('access');
        $this->assertSame(0, LeaveRequest::query()->count());
    }

    public function test_requesting_needs_the_request_permission(): void
    {
        $viewerOnly = $this->staff(['leave.view'], DataScope::Own);

        $this->actingAs($viewerOnly)->get('/leave/create')->assertForbidden();
        $this->submit([], $viewerOnly)->assertForbidden();
        $this->assertSame(0, LeaveRequest::query()->count());
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/leave')->assertRedirect('/login');
        $this->post('/leave', [])->assertRedirect('/login');
    }
}
