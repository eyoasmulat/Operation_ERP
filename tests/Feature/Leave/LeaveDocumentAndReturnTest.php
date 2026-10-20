<?php

namespace Tests\Feature\Leave;

use App\Authorization\DataScope;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Leave\LeaveBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Tests\Concerns\CreatesHrFixtures;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class LeaveDocumentAndReturnTest extends TestCase
{
    use CreatesHrFixtures, InteractsWithAccessControl, RefreshDatabase;

    private LeaveType $type;

    private User $alice;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeHrTime();
        $this->syncPermissions();
        Storage::fake('local');

        $unit = OrganizationalUnit::factory()->create();
        $this->type = LeaveType::factory()->create(['annual_days' => 10, 'requires_document' => false]);
        $this->alice = $this->staff(['leave.view', 'leave.request'], DataScope::Own, $unit);
        $this->manager = $this->staff(['leave.view', 'leave.request', 'leave.approve'], DataScope::Unit, $unit);
    }

    protected function tearDown(): void
    {
        $this->unfreezeTime();
        parent::tearDown();
    }

    private function balance(): array
    {
        return collect(app(LeaveBalanceService::class)->forEmployee($this->alice->employeeProfile, 2026))
            ->firstWhere('leave_type_id', $this->type->id);
    }

    public function test_a_required_document_must_be_attached(): void
    {
        $this->type->update(['requires_document' => true]);

        $this->actingAs($this->alice)->post('/leave', [
            'leave_type_id' => $this->type->id,
            'start_date' => '2026-10-21',
            'end_date' => '2026-10-21',
        ])->assertSessionHasErrors('attachment');

        $this->assertSame(0, LeaveRequest::query()->count());
    }

    public function test_a_supporting_document_is_stored_and_downloadable_by_viewers(): void
    {
        $this->type->update(['requires_document' => true]);
        $file = UploadedFile::fake()->create('note.pdf', 100, 'application/pdf');

        $this->actingAs($this->alice)->post('/leave', [
            'leave_type_id' => $this->type->id,
            'start_date' => '2026-10-21',
            'end_date' => '2026-10-21',
            'attachment' => $file,
        ])->assertSessionHasNoErrors();

        $leave = LeaveRequest::query()->firstOrFail();
        $this->assertSame('note.pdf', $leave->attachment_original_name);
        Storage::disk('local')->assertExists($leave->attachment_path);

        $this->actingAs($this->alice)->get(route('leave.attachment', $leave))->assertOk();
        $this->actingAs($this->manager)->get(route('leave.attachment', $leave))->assertOk();

        $outsider = $this->staff(['leave.view', 'leave.request'], DataScope::Own, OrganizationalUnit::factory()->create());
        $this->actingAs($outsider)->get(route('leave.attachment', $leave))->assertForbidden();
    }

    public function test_early_return_shortens_leave_and_restores_unused_days(): void
    {
        $leave = $this->leaveFor($this->alice->employeeProfile, $this->type, [
            'status' => LeaveRequest::APPROVED,
            'start_date' => '2026-10-19',
            'end_date' => '2026-10-23',
            'days' => 5,
        ]);

        $this->assertSame(5.0, $this->balance()['used']);
        $this->assertSame(5.0, $this->balance()['remaining']);

        $this->actingAs($this->alice)->post(route('leave.return', $leave), [
            'return_date' => '2026-10-21',
            'note' => 'Back early',
        ])->assertRedirect(route('leave.show', $leave));

        $leave->refresh();
        $this->assertSame('2026-10-21', $leave->end_date->toDateString());
        $this->assertSame('2026-10-21', $leave->actual_return_date->toDateString());
        $this->assertSame(3.0, $leave->days);
        $this->assertSame(3.0, $this->balance()['used']);
        $this->assertSame(7.0, $this->balance()['remaining']);
        $this->assertDatabaseHas('leave_request_events', [
            'leave_request_id' => $leave->id,
            'action' => 'returned',
            'comment' => 'Back early',
        ]);
    }

    public function test_a_manager_can_record_a_return_inside_their_scope(): void
    {
        $leave = $this->leaveFor($this->alice->employeeProfile, $this->type, [
            'status' => LeaveRequest::APPROVED,
            'start_date' => '2026-10-19',
            'end_date' => '2026-10-22',
            'days' => 4,
        ]);

        $this->actingAs($this->manager)->post(route('leave.return', $leave), [
            'return_date' => '2026-10-20',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2.0, $leave->fresh()->days);
    }

    public function test_return_cannot_be_recorded_twice_or_outside_the_range(): void
    {
        $leave = $this->leaveFor($this->alice->employeeProfile, $this->type, [
            'status' => LeaveRequest::APPROVED,
            'start_date' => '2026-10-19',
            'end_date' => '2026-10-22',
            'days' => 4,
        ]);

        $this->actingAs($this->alice)->post(route('leave.return', $leave), ['return_date' => '2026-10-18'])->assertSessionHasErrors('access');
        $this->actingAs($this->alice)->post(route('leave.return', $leave), ['return_date' => '2026-10-23'])->assertSessionHasErrors('access');

        $this->actingAs($this->alice)->post(route('leave.return', $leave), ['return_date' => '2026-10-20'])->assertSessionHasNoErrors();
        $this->actingAs($this->alice)->post(route('leave.return', $leave), ['return_date' => '2026-10-20'])->assertForbidden();
    }

    public function test_rejected_and_cancelled_requests_do_not_reduce_the_balance(): void
    {
        $pending = $this->leaveFor($this->alice->employeeProfile, $this->type, [
            'status' => LeaveRequest::PENDING,
            'start_date' => '2026-10-21',
            'end_date' => '2026-10-22',
            'days' => 2,
        ]);
        $this->assertSame(2.0, $this->balance()['pending']);
        $this->assertSame(8.0, $this->balance()['remaining']);

        $this->actingAs($this->manager)->post(route('leave.reject', $pending), ['comment' => 'Busy week']);
        $this->assertSame(0.0, $this->balance()['pending']);
        $this->assertSame(10.0, $this->balance()['remaining']);

        $approved = $this->leaveFor($this->alice->employeeProfile, $this->type, [
            'status' => LeaveRequest::APPROVED,
            'start_date' => '2026-11-02',
            'end_date' => '2026-11-03',
            'days' => 2,
        ]);
        $this->assertSame(8.0, $this->balance()['remaining']);

        $this->actingAs($this->alice)->post(route('leave.cancel', $approved));
        $this->assertSame(10.0, $this->balance()['remaining']);
    }

    public function test_approving_the_same_request_twice_is_blocked(): void
    {
        $leave = $this->leaveFor($this->alice->employeeProfile, $this->type);

        $this->actingAs($this->manager)->post(route('leave.approve', $leave))->assertSessionHasNoErrors();
        $this->actingAs($this->manager)->post(route('leave.approve', $leave))->assertForbidden();
        $this->assertSame(1, $leave->events()->where('action', 'approved')->count());
    }

    public function test_decisions_are_reported_to_the_audit_trail(): void
    {
        $audit = Mockery::mock(AuditTrail::class);
        $audit->shouldReceive('record')->atLeast()->once();
        $this->app->instance(AuditTrail::class, $audit);

        $leave = $this->leaveFor($this->alice->employeeProfile, $this->type);
        $this->actingAs($this->manager)->post(route('leave.approve', $leave))->assertSessionHasNoErrors();
    }

    public function test_the_detail_page_exposes_return_when_leave_has_started(): void
    {
        $leave = $this->leaveFor($this->alice->employeeProfile, $this->type, [
            'status' => LeaveRequest::APPROVED,
            'start_date' => '2026-10-19',
            'end_date' => '2026-10-22',
            'days' => 4,
        ]);

        $this->actingAs($this->alice)->get(route('leave.show', $leave))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.cancel', false)
                ->where('can.record_return', true));
    }
}
