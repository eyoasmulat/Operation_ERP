<?php

namespace Tests\Feature\Leave;

use App\Authorization\DataScope;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Services\Leave\LeaveBalanceService;
use App\Services\Leave\LeaveService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesHrFixtures;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class LeaveApprovalTest extends TestCase
{
    use CreatesHrFixtures, InteractsWithAccessControl, RefreshDatabase;

    private OrganizationalUnit $unitA;

    private OrganizationalUnit $unitB;

    private LeaveType $type;

    private User $alice;   // unit A employee

    private User $bob;     // unit B employee

    private User $manager; // approves unit A

    private User $everyone; // approves everywhere

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeHrTime();
        $this->syncPermissions();

        $this->unitA = OrganizationalUnit::factory()->create();
        $this->unitB = OrganizationalUnit::factory()->create();
        $this->type = LeaveType::factory()->create(['annual_days' => 10]);

        $this->alice = $this->staff(['leave.view', 'leave.request'], DataScope::Own, $this->unitA);
        $this->bob = $this->staff(['leave.view', 'leave.request'], DataScope::Own, $this->unitB);
        $this->manager = $this->staff(['leave.view', 'leave.request', 'leave.approve'], DataScope::Unit, $this->unitA);
        $this->everyone = $this->staff(['leave.view', 'leave.approve'], DataScope::All);
    }

    protected function tearDown(): void
    {
        $this->unfreezeTime();
        parent::tearDown();
    }

    private function leave(User $user, array $overrides = []): LeaveRequest
    {
        return $this->leaveFor($user->employeeProfile, $this->type, $overrides);
    }

    /** @return list<int> */
    private function listedIds($response): array
    {
        return collect($response->inertiaProps('requests.data'))->pluck('id')->sort()->values()->all();
    }

    public function test_a_manager_can_approve_a_request_inside_their_scope(): void
    {
        $leave = $this->leave($this->alice);

        $this->actingAs($this->manager)->post("/leave/{$leave->id}/approve", ['comment' => 'Enjoy'])
            ->assertRedirect(route('leave.show', $leave));

        $leave->refresh();
        $this->assertSame('approved', $leave->status);
        $this->assertSame($this->manager->id, $leave->reviewed_by);
        $this->assertNotNull($leave->reviewed_at);
        $this->assertSame('Enjoy', $leave->review_comment);
        $this->assertDatabaseHas('leave_request_events', ['leave_request_id' => $leave->id, 'action' => 'approved', 'from_status' => 'pending', 'to_status' => 'approved', 'actor_id' => $this->manager->id]);
    }

    public function test_rejecting_needs_a_reason(): void
    {
        $leave = $this->leave($this->alice);

        $this->actingAs($this->manager)->post("/leave/{$leave->id}/reject", [])->assertSessionHasErrors('comment');
        $this->assertSame('pending', $leave->fresh()->status);

        $this->actingAs($this->manager)->post("/leave/{$leave->id}/reject", ['comment' => 'Team is short that week'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $leave->fresh()->status);
        $this->assertSame('Team is short that week', $leave->fresh()->review_comment);
        $this->assertDatabaseHas('leave_request_events', ['leave_request_id' => $leave->id, 'action' => 'rejected']);
    }

    public function test_a_manager_cannot_see_or_decide_requests_outside_their_scope(): void
    {
        $bobs = $this->leave($this->bob);

        $this->actingAs($this->manager)->get("/leave/{$bobs->id}")->assertForbidden();
        $this->actingAs($this->manager)->post("/leave/{$bobs->id}/approve")->assertForbidden();
        $this->actingAs($this->manager)->post("/leave/{$bobs->id}/reject", ['comment' => 'no'])->assertForbidden();

        $this->assertSame('pending', $bobs->fresh()->status);
    }

    public function test_someone_with_the_approve_permission_over_everyone_can_decide_anywhere(): void
    {
        $bobs = $this->leave($this->bob);

        $this->actingAs($this->everyone)->post("/leave/{$bobs->id}/approve")->assertSessionHasNoErrors();

        $this->assertSame('approved', $bobs->fresh()->status);
    }

    public function test_employees_cannot_decide_requests(): void
    {
        $alices = $this->leave($this->alice);

        $this->actingAs($this->alice)->post("/leave/{$alices->id}/approve")->assertForbidden();
        $this->actingAs($this->bob)->post("/leave/{$alices->id}/approve")->assertForbidden();
        $this->assertSame('pending', $alices->fresh()->status);
    }

    public function test_nobody_can_approve_or_reject_their_own_request(): void
    {
        $own = $this->leave($this->manager);

        $this->actingAs($this->manager)->post("/leave/{$own->id}/approve")->assertForbidden();
        $this->actingAs($this->manager)->post("/leave/{$own->id}/reject", ['comment' => 'x'])->assertForbidden();
        $this->assertSame('pending', $own->fresh()->status);

        // The service enforces it too, so no other caller can skip the rule.
        $this->expectException(DomainException::class);
        app(LeaveService::class)->approve($own, $this->manager);
    }

    public function test_a_decided_request_cannot_be_decided_again(): void
    {
        $leave = $this->leave($this->alice);

        $this->actingAs($this->manager)->post("/leave/{$leave->id}/approve")->assertSessionHasNoErrors();
        $this->actingAs($this->manager)->post("/leave/{$leave->id}/reject", ['comment' => 'changed my mind'])->assertForbidden();

        $this->assertSame('approved', $leave->fresh()->status);
        $this->assertSame(1, $leave->events()->count(), 'the rejected second attempt left no trace');
    }

    public function test_approval_checks_the_balance_again(): void
    {
        $leave = $this->leave($this->alice, ['days' => 3]);
        $this->type->update(['annual_days' => 2]);

        $this->actingAs($this->manager)->post("/leave/{$leave->id}/approve")->assertSessionHasErrors('access');

        $this->assertSame('pending', $leave->fresh()->status);
    }

    public function test_requests_of_archived_employees_can_be_rejected_but_not_approved(): void
    {
        $leave = $this->leave($this->alice);
        $this->alice->employeeProfile->delete();
        $this->flushAccess();

        $this->actingAs($this->manager)->post("/leave/{$leave->id}/approve")->assertSessionHasErrors('access');
        $this->assertSame('pending', $leave->fresh()->status);

        $this->actingAs($this->manager)->post("/leave/{$leave->id}/reject", ['comment' => 'Left the company'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $leave->fresh()->status);
    }

    public function test_the_owner_can_cancel_a_pending_request(): void
    {
        $leave = $this->leave($this->alice);

        $this->actingAs($this->alice)->post("/leave/{$leave->id}/cancel", ['reason' => 'Plans changed'])->assertRedirect(route('leave.show', $leave));

        $this->assertSame('cancelled', $leave->fresh()->status);
        $this->assertDatabaseHas('leave_request_events', ['leave_request_id' => $leave->id, 'action' => 'cancelled', 'comment' => 'Plans changed']);
    }

    public function test_approved_leave_can_be_cancelled_only_before_it_starts(): void
    {
        $future = $this->leave($this->alice, ['status' => 'approved']);
        $this->actingAs($this->alice)->post("/leave/{$future->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $future->fresh()->status);

        $started = $this->leave($this->alice, ['status' => 'approved', 'start_date' => '2026-10-19', 'end_date' => '2026-10-20', 'days' => 2]);
        $this->actingAs($this->alice)->post("/leave/{$started->id}/cancel")->assertForbidden();
        $this->assertSame('approved', $started->fresh()->status);
    }

    public function test_only_the_owner_can_cancel(): void
    {
        $leave = $this->leave($this->alice);

        $this->actingAs($this->manager)->post("/leave/{$leave->id}/cancel")->assertForbidden();
        $this->actingAs($this->everyone)->post("/leave/{$leave->id}/cancel")->assertForbidden();
        $this->actingAs($this->bob)->post("/leave/{$leave->id}/cancel")->assertForbidden();
        $this->assertSame('pending', $leave->fresh()->status);
    }

    public function test_cancelled_days_return_to_the_balance(): void
    {
        $leave = $this->leave($this->alice, ['days' => 3]);
        $balance = fn () => collect(app(LeaveBalanceService::class)->forEmployee($this->alice->employeeProfile, 2026))->firstWhere('leave_type_id', $this->type->id);

        $this->assertSame(7.0, $balance()['remaining']);

        $this->actingAs($this->alice)->post("/leave/{$leave->id}/cancel");

        $this->assertSame(10.0, $balance()['remaining']);
    }

    public function test_the_list_only_contains_requests_the_user_may_see(): void
    {
        $alices = $this->leave($this->alice);
        $bobs = $this->leave($this->bob);
        $managers = $this->leave($this->manager, ['start_date' => '2026-11-02', 'end_date' => '2026-11-02', 'days' => 1]);

        $this->assertSame([$alices->id], $this->listedIds($this->actingAs($this->alice)->get('/leave')->assertOk()));
        $this->assertSame([$bobs->id], $this->listedIds($this->actingAs($this->bob)->get('/leave')));
        $this->assertEqualsCanonicalizing([$alices->id, $managers->id], $this->listedIds($this->actingAs($this->manager)->get('/leave')));
        $this->assertEqualsCanonicalizing([$alices->id, $bobs->id, $managers->id], $this->listedIds($this->actingAs($this->everyone)->get('/leave')));
    }

    public function test_filters_never_reach_outside_the_users_scope(): void
    {
        $this->leave($this->alice);
        $bobs = $this->leave($this->bob);

        $this->assertSame([], $this->listedIds($this->actingAs($this->alice)->get("/leave?employee={$this->bob->employeeProfile->id}")));
        $this->assertSame([], $this->listedIds($this->actingAs($this->manager)->get("/leave?unit={$this->unitB->id}")));
        $this->assertSame([$bobs->id], $this->listedIds($this->actingAs($this->everyone)->get("/leave?unit={$this->unitB->id}&status=pending")));
        $this->assertSame([], $this->listedIds($this->actingAs($this->everyone)->get('/leave?status=approved')));
    }

    public function test_the_detail_page_tells_the_user_what_they_may_do(): void
    {
        $leave = $this->leave($this->alice);

        $this->actingAs($this->manager)->get("/leave/{$leave->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('leave/show')->where('can.decide', true)->where('can.cancel', false));

        $this->actingAs($this->alice)->get("/leave/{$leave->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('leave/show')->where('can.decide', false)->where('can.cancel', true));
    }

    public function test_balances_shown_for_another_person_need_access_to_that_person(): void
    {
        $this->leave($this->alice);
        $aliceId = $this->alice->employeeProfile->id;

        $this->actingAs($this->bob)->get("/leave?employee={$aliceId}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('balances.employee.id', $this->bob->employeeProfile->id));

        $this->actingAs($this->manager)->get("/leave?employee={$aliceId}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('balances.employee.id', $aliceId));
    }

    public function test_viewing_leave_needs_the_view_permission(): void
    {
        $nobody = User::factory()->create();
        $leave = $this->leave($this->alice);

        $this->actingAs($nobody)->get('/leave')->assertForbidden();
        $this->actingAs($nobody)->get("/leave/{$leave->id}")->assertForbidden();
    }

    public function test_every_status_change_is_in_the_history(): void
    {
        $this->actingAs($this->alice)->post('/leave', ['leave_type_id' => $this->type->id, 'start_date' => '2026-11-03', 'end_date' => '2026-11-03']);
        $leave = LeaveRequest::query()->where('start_date', '2026-11-03')->firstOrFail();

        $this->actingAs($this->manager)->post("/leave/{$leave->id}/approve");
        $this->actingAs($this->alice)->post("/leave/{$leave->id}/cancel");

        $this->assertSame(['submitted', 'approved', 'cancelled'], $leave->events()->pluck('action')->all());
    }
}
