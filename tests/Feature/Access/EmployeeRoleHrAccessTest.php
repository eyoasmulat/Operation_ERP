<?php

namespace Tests\Feature\Access;

use App\Authorization\AccessResolver;
use App\Models\AttendanceRecord;
use App\Models\EmployeeProfile;
use App\Models\LeaveType;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHrFixtures;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The catalog Employee role must reach the personal HR pages (Attendance and Leave)
 * while staying scoped to its own records and outside every management action.
 */
class EmployeeRoleHrAccessTest extends TestCase
{
    use CreatesHrFixtures, InteractsWithAccessControl, RefreshDatabase;

    private User $employee;

    private LeaveType $leaveType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeHrTime(); // 2026-10-19
        $this->syncPermissions();
        $this->seed(RoleCatalogSeeder::class);
        $this->activeDefaultSchedule();

        $this->employee = User::factory()->create();
        $this->employee->assignRole(Role::query()->where('name', 'Employee')->firstOrFail());
        EmployeeProfile::factory()->create(['user_id' => $this->employee->id]);
        $this->flushAccess();

        $this->leaveType = LeaveType::factory()->create(['annual_days' => 10]);
    }

    protected function tearDown(): void
    {
        $this->unfreezeTime();
        parent::tearDown();
    }

    public function test_employee_role_opens_the_attendance_and_leave_pages(): void
    {
        $this->actingAs($this->employee)->get('/attendance')->assertOk();
        $this->actingAs($this->employee)->get('/leave')->assertOk();
    }

    public function test_employee_role_receives_the_view_permissions_that_open_the_menus(): void
    {
        $granted = app(AccessResolver::class)->grantedPermissionNames($this->employee);

        $this->assertContains('attendance.view', $granted);
        $this->assertContains('leave.view', $granted);

        // Viewing is personal; management stays with the HR roles.
        $this->assertNotContains('attendance.manage', $granted);
        $this->assertNotContains('attendance.manage_schedules', $granted);
        $this->assertNotContains('leave.approve', $granted);
        $this->assertNotContains('leave.manage_types', $granted);
    }

    public function test_attendance_and_leave_lists_stay_scoped_to_the_employees_own_records(): void
    {
        $colleague = User::factory()->create();
        EmployeeProfile::factory()->create(['user_id' => $colleague->id]);

        $this->recordFor($this->employee, '2026-10-15');
        $this->recordFor($colleague, '2026-10-15');

        $attendance = $this->actingAs($this->employee)
            ->getJson('/attendance/data?'.$this->tableQuery($this->attendanceColumns(), extra: ['month' => '2026-10']))
            ->assertOk()
            ->json('data');
        $this->assertCount(1, $attendance);

        $this->leaveFor($this->employee->employeeProfile, $this->leaveType);
        $this->leaveFor($colleague->employeeProfile, $this->leaveType);

        $leave = $this->actingAs($this->employee)
            ->getJson('/leave/data?'.$this->tableQuery($this->leaveColumns()))
            ->assertOk()
            ->json('data');
        $this->assertCount(1, $leave);
    }

    public function test_management_pages_stay_closed_for_the_employee_role(): void
    {
        $this->actingAs($this->employee)->get('/leave/types')->assertForbidden();
        $this->actingAs($this->employee)->get('/attendance/schedules')->assertForbidden();
    }

    /** @param array<string, mixed> $overrides */
    private function recordFor(User $user, string $date, array $overrides = []): AttendanceRecord
    {
        return AttendanceRecord::query()->create($overrides + [
            'employee_profile_id' => $user->employeeProfile->id,
            'work_date' => $date,
            'check_in_at' => "{$date} 08:00:00",
            'check_out_at' => "{$date} 16:00:00",
            'status' => 'present',
            'source' => 'clock',
        ]);
    }

    /**
     * The query string jQuery DataTables sends in server-side mode.
     *
     * @param  list<array{0: string, 1?: bool, 2?: bool}>  $columns  [name, searchable = true, orderable = true]
     * @param  array<string, string>  $extra
     */
    private function tableQuery(array $columns, array $extra = []): string
    {
        return http_build_query([
            'draw' => 1,
            'start' => 0,
            'length' => 50,
            'columns' => array_map(fn (array $c) => [
                'data' => $c[0],
                'name' => $c[0],
                'searchable' => ($c[1] ?? true) ? 'true' : 'false',
                'orderable' => ($c[2] ?? true) ? 'true' : 'false',
                'search' => ['value' => '', 'regex' => 'false'],
            ], $columns),
            'search' => ['value' => '', 'regex' => 'false'],
        ] + $extra);
    }

    /** @return list<array{0: string, 1?: bool, 2?: bool}> */
    private function attendanceColumns(): array
    {
        return [['work_date'], ['employee'], ['status', false], ['check_in_at', false], ['check_out_at', false], ['break_minutes', false, false], ['worked_minutes', false, false], ['late_minutes', false], ['schedule', false, false], ['source', false], ['actions', false, false]];
    }

    /** @return list<array{0: string, 1?: bool, 2?: bool}> */
    private function leaveColumns(): array
    {
        return [['employee'], ['type'], ['start_date'], ['end_date'], ['days'], ['status'], ['actions', false, false], ['cal', false, false]];
    }
}
