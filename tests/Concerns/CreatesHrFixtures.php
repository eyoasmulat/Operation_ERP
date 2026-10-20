<?php

namespace Tests\Concerns;

use App\Authorization\DataScope;
use App\Models\EmployeeProfile;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Support\Carbon;

trait CreatesHrFixtures
{
    protected function freezeHrTime(string $at = '2026-10-19 10:00:00'): void
    {
        config(['hr.timezone' => 'UTC']);
        Carbon::setTestNow($at);
    }

    /**
     * The hours below exist only in tests. The application has no built-in working hours: attendance
     * only runs once a schedule row like this one exists in the database.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function activeDefaultSchedule(array $overrides = []): WorkSchedule
    {
        return WorkSchedule::factory()->default()->create([
            'start_time' => '08:30',
            'end_time' => '17:30',
            'grace_minutes' => 15,
            'timezone' => 'UTC',
            'break_minutes' => 60,
            ...$overrides,
        ]);
    }

    protected function unfreezeTime(): void
    {
        Carbon::setTestNow();
    }

    /**
     * A person with one role (these permissions, this data scope) and their own employee record.
     *
     * @param  list<string>  $permissions
     */
    protected function staff(array $permissions, DataScope $scope, ?OrganizationalUnit $unit = null): User
    {
        $user = $this->userWithPermissions($permissions, $scope);
        EmployeeProfile::factory()->create(['user_id' => $user->id, 'organizational_unit_id' => $unit?->id]);
        $this->flushAccess();

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function leaveFor(EmployeeProfile $employee, LeaveType $type, array $overrides = []): LeaveRequest
    {
        return LeaveRequest::query()->create([
            'employee_profile_id' => $employee->id,
            'leave_type_id' => $type->id,
            'start_date' => '2026-10-21',
            'end_date' => '2026-10-23',
            'is_half_day' => false,
            'days' => 3,
            'status' => LeaveRequest::PENDING,
            ...$overrides,
        ]);
    }
}
