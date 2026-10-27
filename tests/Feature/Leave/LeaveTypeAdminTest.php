<?php

namespace Tests\Feature\Leave;

use App\Authorization\DataScope;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class LeaveTypeAdminTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->admin = $this->userWithPermissions(['leave.manage_types'], DataScope::All);
    }

    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Annual leave',
            'code' => 'annual',
            'description' => 'Yearly holiday',
            'annual_days' => 21,
            'requires_approval' => true,
            'allows_half_day' => true,
            'day_counting' => 'working_days',
            'requires_document' => false,
            ...$overrides,
        ];
    }

    public function test_leave_types_can_be_created_and_the_code_is_normalised(): void
    {
        $this->actingAs($this->admin)->post('/leave/types', $this->payload())->assertRedirect(route('leave.types.index'));

        $type = LeaveType::query()->firstOrFail();
        $this->assertSame('ANNUAL', $type->code);
        $this->assertSame(21.0, $type->annual_days);
        $this->assertTrue($type->is_active);
        $this->assertTrue($type->requires_approval);
        $this->assertSame('working_days', $type->day_counting);
        $this->assertFalse($type->requires_document);
    }

    public function test_a_type_can_have_no_allowance(): void
    {
        $this->actingAs($this->admin)->post('/leave/types', $this->payload(['name' => 'Unpaid', 'code' => 'UNPAID', 'annual_days' => null, 'requires_approval' => false]))
            ->assertSessionHasNoErrors();

        $type = LeaveType::query()->where('code', 'UNPAID')->firstOrFail();
        $this->assertNull($type->annual_days);
        $this->assertFalse($type->requires_approval);
    }

    public function test_the_form_is_validated(): void
    {
        $this->actingAs($this->admin)->post('/leave/types', [])->assertSessionHasErrors(['name', 'code', 'requires_approval', 'allows_half_day', 'day_counting', 'requires_document']);
        $this->actingAs($this->admin)->post('/leave/types', $this->payload(['annual_days' => 10.3]))->assertSessionHasErrors('annual_days');
        $this->actingAs($this->admin)->post('/leave/types', $this->payload(['annual_days' => -1]))->assertSessionHasErrors('annual_days');
        $this->actingAs($this->admin)->post('/leave/types', $this->payload(['code' => 'bad code!']))->assertSessionHasErrors('code');

        $this->assertSame(0, LeaveType::query()->count());
    }

    public function test_half_days_are_allowed_in_the_allowance(): void
    {
        $this->actingAs($this->admin)->post('/leave/types', $this->payload(['annual_days' => 10.5]))->assertSessionHasNoErrors();

        $this->assertSame(10.5, LeaveType::query()->firstOrFail()->annual_days);
    }

    public function test_name_and_code_must_be_unique(): void
    {
        LeaveType::factory()->create(['name' => 'Annual leave', 'code' => 'ANNUAL']);

        $this->actingAs($this->admin)->post('/leave/types', $this->payload())->assertSessionHasErrors(['name', 'code']);
        $this->assertSame(1, LeaveType::query()->count());
    }

    public function test_a_type_can_be_edited_without_clashing_with_itself(): void
    {
        $type = LeaveType::factory()->create(['name' => 'Annual leave', 'code' => 'ANNUAL', 'annual_days' => 10]);

        $this->actingAs($this->admin)->put("/leave/types/{$type->id}", $this->payload(['annual_days' => 25, 'allows_half_day' => false]))
            ->assertRedirect(route('leave.types.index'));

        $type->refresh();
        $this->assertSame(25.0, $type->annual_days);
        $this->assertFalse($type->allows_half_day);
    }

    public function test_types_are_deactivated_not_deleted(): void
    {
        $type = LeaveType::factory()->create();

        $this->actingAs($this->admin)->post("/leave/types/{$type->id}/deactivate")->assertSessionHasNoErrors();
        $this->assertFalse($type->fresh()->is_active);

        $this->actingAs($this->admin)->post("/leave/types/{$type->id}/activate");
        $this->assertTrue($type->fresh()->is_active);
        $this->assertSame(1, LeaveType::query()->count());
    }

    public function test_the_list_page_shows_inactive_types_too(): void
    {
        LeaveType::factory()->create(['is_active' => false]);
        LeaveType::factory()->create();

        $this->actingAs($this->admin)->get('/leave/types')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('leave/types/index')->where('stats.total', 2)->where('stats.active', 1));
    }

    public function test_everything_needs_the_manage_types_permission(): void
    {
        $type = LeaveType::factory()->create();
        $other = $this->userWithPermissions(['leave.view', 'leave.request', 'leave.approve'], DataScope::All);

        $this->actingAs($other)->get('/leave/types')->assertForbidden();
        $this->actingAs($other)->post('/leave/types', $this->payload())->assertForbidden();
        $this->actingAs($other)->put("/leave/types/{$type->id}", $this->payload())->assertForbidden();
        $this->actingAs($other)->post("/leave/types/{$type->id}/deactivate")->assertForbidden();

        $this->assertTrue($type->fresh()->is_active);
        $this->assertSame(1, LeaveType::query()->count());
    }
}
