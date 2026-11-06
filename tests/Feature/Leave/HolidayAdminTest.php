<?php

namespace Tests\Feature\Leave;

use App\Authorization\DataScope;
use App\Models\Holiday;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class HolidayAdminTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private User $admin;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->admin = $this->userWithPermissions(['leave.manage_types'], DataScope::All);
        $this->employee = $this->userWithPermissions(['leave.view', 'leave.request'], DataScope::Own);
    }

    public function test_an_administrator_can_add_and_remove_holidays(): void
    {
        $this->actingAs($this->admin)->post('/leave/holidays', [
            'date' => '2026-12-25',
            'name' => 'Christmas',
        ])->assertRedirect(route('leave.holidays.index'));

        $holiday = Holiday::query()->firstOrFail();
        $this->assertSame('2026-12-25', $holiday->date->toDateString());
        $this->assertSame('Christmas', $holiday->name);

        $this->actingAs($this->admin)->get('/leave/holidays')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('leave/holidays/index')->has('holidays', 1));

        $this->actingAs($this->admin)->delete("/leave/holidays/{$holiday->id}")
            ->assertRedirect(route('leave.holidays.index'));

        $this->assertSame(0, Holiday::query()->count());
    }

    public function test_holiday_dates_must_be_unique_and_validated(): void
    {
        Holiday::factory()->create(['date' => '2026-12-25', 'name' => 'Christmas']);

        $this->actingAs($this->admin)->post('/leave/holidays', [])->assertSessionHasErrors(['date', 'name']);
        $this->actingAs($this->admin)->post('/leave/holidays', [
            'date' => '2026-12-25',
            'name' => 'Again',
        ])->assertSessionHasErrors('date');

        $this->assertSame(1, Holiday::query()->count());
    }

    public function test_managing_holidays_needs_the_manage_types_permission(): void
    {
        $this->actingAs($this->employee)->get('/leave/holidays')->assertForbidden();
        $this->actingAs($this->employee)->post('/leave/holidays', [
            'date' => '2026-01-01',
            'name' => 'New Year',
        ])->assertForbidden();
    }

    public function test_index_lists_unique_sorted_years_with_multiple_holidays(): void
    {
        Holiday::factory()->create(['date' => '2024-01-01', 'name' => 'New Year 2024']);
        Holiday::factory()->create(['date' => '2025-05-01', 'name' => 'Labor Day 2025']);
        Holiday::factory()->create(['date' => '2025-12-25', 'name' => 'Christmas 2025']);

        $response = $this->actingAs($this->admin)->get('/leave/holidays');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('leave/holidays/index')
            ->has('years', 3)
            ->where('years', [2024, 2025, (int) now()->year])
        );
    }
}
