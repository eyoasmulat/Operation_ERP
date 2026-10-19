<?php

namespace Tests\Feature\Employees;

use App\Models\EmployeeProfile;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_employee_record_can_exist_without_a_login(): void
    {
        $profile = EmployeeProfile::factory()->create();

        $this->assertNull($profile->user_id);
        $this->assertNull($profile->user);
    }

    public function test_a_login_belongs_to_at_most_one_employee_record(): void
    {
        $user = User::factory()->create();
        EmployeeProfile::factory()->create(['user_id' => $user->id]);

        $this->assertSame($user->id, $user->employeeProfile->user_id);

        $this->expectException(QueryException::class);

        EmployeeProfile::factory()->create(['user_id' => $user->id]);
    }

    public function test_deleting_a_login_never_deletes_the_employee_record(): void
    {
        $user = User::factory()->create();
        $profile = EmployeeProfile::factory()->create(['user_id' => $user->id]);

        $user->delete();

        $this->assertNotNull($profile->fresh());
        $this->assertNull($profile->fresh()->user_id);
    }

    public function test_archived_employee_records_are_kept(): void
    {
        $profile = EmployeeProfile::factory()->create();

        $profile->delete();

        $this->assertSoftDeleted('employee_profiles', ['id' => $profile->id]);
        $this->assertNotNull(EmployeeProfile::withTrashed()->find($profile->id));
    }
}
