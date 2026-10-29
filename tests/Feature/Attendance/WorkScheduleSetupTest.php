<?php

namespace Tests\Feature\Attendance;

use App\Authorization\DataScope;
use App\Models\AttendanceRecord;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Models\WorkSchedule;
use Database\Seeders\WorkScheduleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHrFixtures;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class WorkScheduleSetupTest extends TestCase
{
    use CreatesHrFixtures, InteractsWithAccessControl, RefreshDatabase;

    private User $employee;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeHrTime('2026-10-19 09:00:00');
        $this->syncPermissions();

        $this->employee = $this->staff(['attendance.view', 'attendance.record'], DataScope::Own, OrganizationalUnit::factory()->create());
        $this->admin = $this->staff(['attendance.view', 'attendance.manage_schedules'], DataScope::All);
    }

    protected function tearDown(): void
    {
        $this->unfreezeTime();
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function hours(array $o = []): array
    {
        return ['name' => 'Office hours', 'start_time' => '08:30', 'end_time' => '17:30', 'working_days' => [1, 2, 3, 4, 5], 'grace_minutes' => 15, 'timezone' => 'UTC', 'break_minutes' => 60, ...$o];
    }

    public function test_the_seeder_creates_a_default_that_requires_configuration_and_invents_no_hours(): void
    {
        config(['hr.attendance.default_schedule' => ['name' => 'Default schedule', 'start_time' => null, 'end_time' => null, 'grace_minutes' => null]]);

        $this->seed(WorkScheduleSeeder::class);

        $default = WorkSchedule::query()->where('is_default', true)->sole();
        $this->assertSame(WorkSchedule::REQUIRES_CONFIGURATION, $default->status);
        $this->assertNull($default->start_time);
        $this->assertNull($default->end_time);
        $this->assertNull($default->grace_minutes);
        $this->assertFalse($default->isUsable());
    }

    public function test_the_seeder_is_safe_to_run_again_and_never_overwrites_an_administrators_edits(): void
    {
        $this->seed(WorkScheduleSeeder::class);
        $default = WorkSchedule::query()->where('is_default', true)->sole();
        $default->update(['name' => 'Head office', 'start_time' => '07:00', 'end_time' => '15:00', 'grace_minutes' => 5, 'status' => WorkSchedule::ACTIVE]);

        $this->seed(WorkScheduleSeeder::class);
        $this->seed(WorkScheduleSeeder::class);

        $this->assertSame(1, WorkSchedule::query()->where('is_default', true)->count());
        $fresh = $default->fresh();
        $this->assertSame('Head office', $fresh->name);
        $this->assertSame('07:00', $fresh->startTime());
        $this->assertSame(WorkSchedule::ACTIVE, $fresh->status);
    }

    public function test_hours_are_only_filled_in_when_explicitly_supplied_through_configuration(): void
    {
        config(['hr.attendance.default_schedule' => ['name' => 'Default schedule', 'start_time' => '08:00', 'end_time' => '16:00', 'grace_minutes' => 10]]);

        $this->seed(WorkScheduleSeeder::class);

        $default = WorkSchedule::query()->where('is_default', true)->sole();
        $this->assertSame(WorkSchedule::ACTIVE, $default->status);
        $this->assertSame('08:00', $default->startTime());
        $this->assertSame(10, $default->grace_minutes);
    }

    public function test_the_database_allows_only_one_default_schedule(): void
    {
        WorkSchedule::factory()->default()->create();

        $this->expectException(QueryException::class);
        WorkSchedule::factory()->create(['key' => 'another', 'is_default' => true]);
    }

    public function test_attendance_is_blocked_until_the_default_schedule_is_configured_and_active(): void
    {
        // No schedule at all.
        $this->actingAs($this->employee)->post('/attendance/clock-in')->assertSessionHasErrors('access');

        // Created but not configured.
        $default = WorkSchedule::factory()->default()->requiringConfiguration()->create();
        $this->actingAs($this->employee)->post('/attendance/clock-in')->assertSessionHasErrors('access');
        $this->actingAs($this->employee)->post('/attendance/break/start')->assertSessionHasErrors('access');

        // Configured but switched off.
        $default->update(['start_time' => '08:30', 'end_time' => '17:30', 'grace_minutes' => 15, 'status' => WorkSchedule::INACTIVE]);
        $this->actingAs($this->employee)->post('/attendance/clock-in')->assertSessionHasErrors('access');

        $this->assertSame(0, AttendanceRecord::query()->count());

        $default->update(['status' => WorkSchedule::ACTIVE]);
        $this->actingAs($this->employee)->post('/attendance/clock-in')->assertSessionHasNoErrors();
        $this->assertSame(1, AttendanceRecord::query()->count());
    }

    public function test_the_today_card_explains_why_attendance_is_paused(): void
    {
        $this->actingAs($this->employee)->get('/attendance')->assertOk()
            ->assertInertia(fn ($page) => $page->where('today.can_clock_in', false)->whereNot('today.schedule_error', null));
    }

    public function test_an_administrator_configures_then_activates_the_default_schedule(): void
    {
        $default = WorkSchedule::factory()->default()->requiringConfiguration()->create();

        $this->actingAs($this->admin)->put("/attendance/schedules/{$default->id}", $this->hours(['name' => 'Default schedule']))->assertSessionHasNoErrors();
        $this->assertSame(WorkSchedule::INACTIVE, $default->fresh()->status, 'configured, but nobody is let in until it is activated');

        $this->actingAs($this->employee)->post('/attendance/clock-in')->assertSessionHasErrors('access');

        $this->actingAs($this->admin)->post("/attendance/schedules/{$default->id}/activate")->assertSessionHasNoErrors();
        $this->assertSame(WorkSchedule::ACTIVE, $default->fresh()->status);

        $this->actingAs($this->employee)->post('/attendance/clock-in')->assertSessionHasNoErrors();
        $this->assertSame(1, AttendanceRecord::query()->count());
    }

    public function test_an_incomplete_schedule_cannot_be_activated(): void
    {
        $default = WorkSchedule::factory()->default()->requiringConfiguration()->create();

        $this->actingAs($this->admin)->post("/attendance/schedules/{$default->id}/activate")->assertSessionHasErrors('access');

        $this->assertSame(WorkSchedule::REQUIRES_CONFIGURATION, $default->fresh()->status);
    }

    public function test_the_setup_screen_can_create_the_default_and_repeating_it_changes_nothing(): void
    {
        $this->actingAs($this->admin)->post('/attendance/schedules/initialize')->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/attendance/schedules/initialize')->assertSessionHasNoErrors();

        $this->assertSame(1, WorkSchedule::query()->count());
        $this->assertSame(WorkSchedule::REQUIRES_CONFIGURATION, WorkSchedule::query()->sole()->status);
    }

    public function test_an_administrator_can_create_more_schedules(): void
    {
        $this->actingAs($this->admin)->post('/attendance/schedules', $this->hours(['name' => 'Night shift', 'start_time' => '22:00', 'end_time' => '06:00']))->assertSessionHasNoErrors();

        $night = WorkSchedule::query()->where('name', 'Night shift')->sole();
        $this->assertTrue($night->isUsable());
        $this->assertTrue($night->crossesMidnight());
        $this->assertFalse($night->is_default);
    }

    public function test_schedule_values_are_validated(): void
    {
        $post = fn (array $o) => $this->actingAs($this->admin)->post('/attendance/schedules', $this->hours($o));

        $post(['end_time' => '08:30'])->assertSessionHasErrors('end_time');
        $post(['start_time' => '8am'])->assertSessionHasErrors('start_time');
        $post(['working_days' => []])->assertSessionHasErrors('working_days');
        $post(['working_days' => [0, 9]])->assertSessionHasErrors('working_days.0');
        $post(['grace_minutes' => -1])->assertSessionHasErrors('grace_minutes');
        $post(['timezone' => 'Mars/Olympus'])->assertSessionHasErrors('timezone');
        $post(['break_minutes' => 600])->assertSessionHasErrors('break_minutes');
        $post(['start_time' => '09:00', 'end_time' => '10:00', 'break_minutes' => 90])->assertSessionHasErrors('break_minutes');

        $this->assertSame(0, WorkSchedule::query()->count());
    }

    public function test_the_default_cannot_be_switched_off_and_a_schedule_in_use_cannot_either(): void
    {
        $default = $this->activeDefaultSchedule();
        $night = WorkSchedule::factory()->create();

        $this->actingAs($this->admin)->post("/attendance/schedules/{$default->id}/deactivate")->assertSessionHasErrors('access');
        $this->assertSame(WorkSchedule::ACTIVE, $default->fresh()->status);

        $this->actingAs($this->admin)->post("/attendance/schedules/{$night->id}/assignments", [
            'target' => 'employee', 'employee_profile_id' => $this->employee->employeeProfile->id, 'effective_from' => '2026-10-19',
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->post("/attendance/schedules/{$night->id}/deactivate")->assertSessionHasErrors('access');
        $this->assertSame(WorkSchedule::ACTIVE, $night->fresh()->status);
    }

    public function test_only_people_with_the_schedule_permission_can_manage_schedules(): void
    {
        $default = $this->activeDefaultSchedule();

        $this->actingAs($this->employee)->get('/attendance/schedules')->assertForbidden();
        $this->actingAs($this->employee)->post('/attendance/schedules', $this->hours())->assertForbidden();
        $this->actingAs($this->employee)->put("/attendance/schedules/{$default->id}", $this->hours())->assertForbidden();
        $this->actingAs($this->employee)->post("/attendance/schedules/{$default->id}/activate")->assertForbidden();
        $this->actingAs($this->admin)->get('/attendance/schedules')->assertOk();
    }

    public function test_the_schedule_tables_list_the_default_first_and_are_for_schedule_managers_only(): void
    {
        $this->activeDefaultSchedule();
        $this->actingAs($this->admin)->post('/attendance/schedules', $this->hours(['name' => 'Night shift', 'start_time' => '22:00', 'end_time' => '06:00', 'working_days' => [1, 2, 3, 4, 5, 6]]))->assertSessionHasNoErrors();

        $this->actingAs($this->employee)->getJson('/attendance/schedules/data')->assertForbidden();
        $this->actingAs($this->employee)->getJson('/attendance/schedules/assignments/data')->assertForbidden();

        $rows = $this->actingAs($this->admin)->getJson('/attendance/schedules/data')->assertOk()->json('data');

        $this->assertCount(2, $rows);
        $this->assertStringContainsString('Default', $rows[0]['schedule']);
        $this->assertStringContainsString('crosses midnight', $rows[1]['hours']);
        $this->assertStringContainsString('Mon–Sat', $rows[1]['days']);

        // The default schedule can never be switched off, so no such button is offered for it.
        $this->assertStringNotContainsString('/deactivate', $rows[0]['actions']);

        // The default is listed as the first "assignment" so the page shows the whole chain.
        $assignments = $this->actingAs($this->admin)->getJson('/attendance/schedules/assignments/data')->assertOk()->json('data');
        $this->assertCount(1, $assignments);
        $this->assertStringContainsString('Default', $assignments[0]['type']);
    }
}
