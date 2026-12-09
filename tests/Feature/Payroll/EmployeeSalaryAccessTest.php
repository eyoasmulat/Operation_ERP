<?php

namespace Tests\Feature\Payroll;

use App\Authorization\DataScope;
use App\Models\EmployeeProfile;
use App\Models\EmployeeSalary;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHrFixtures;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class EmployeeSalaryAccessTest extends TestCase
{
    use CreatesHrFixtures, InteractsWithAccessControl, RefreshDatabase;

    private User $admin;

    private User $employee;

    private User $colleague;

    private User $unauthorized;

    private EmployeeProfile $employeeProfile;

    private EmployeeSalary $employeeSalary;

    private EmployeeSalary $colleagueSalary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeHrTime();
        $this->syncPermissions();

        $this->admin = $this->staff(
            ['payroll.view', 'payroll.manage_salaries'],
            DataScope::All
        );

        $this->employee = $this->staff(
            ['payroll.view'],
            DataScope::Own
        );

        $this->colleague = $this->staff(
            ['payroll.view'],
            DataScope::Own
        );

        $this->unauthorized = $this->staff(
            [],
            DataScope::Own
        );

        $this->employeeProfile = $this->employee->employeeProfile;

        $this->employeeSalary = $this->createSalary(
            $this->employee->employeeProfile,
            5000
        );

        $this->colleagueSalary = $this->createSalary(
            $this->colleague->employeeProfile,
            7000
        );

        $this->flushAccess();
    }

    protected function tearDown(): void
    {
        $this->unfreezeTime();

        parent::tearDown();
    }

    public function test_admin_can_view_all_employee_salary_profiles(): void
    {
        $this->actingAs($this->admin)
            ->get('/hr/payroll/employee-salaries')
            ->assertOk();

        $response = $this->actingAs($this->admin)
            ->getJson('/hr/payroll/employee-salaries/data')
            ->assertOk();

        $response->assertJsonCount(2, 'data');
        $response->assertJsonFragment([
            'basic_salary' => '5,000.00',
        ]);
        $response->assertJsonFragment([
            'basic_salary' => '7,000.00',
        ]);
    }

    public function test_employee_can_only_view_their_own_salary_profile(): void
    {
        $this->actingAs($this->employee)
            ->get('/hr/payroll/employee-salaries')
            ->assertOk();

        $response = $this->actingAs($this->employee)
            ->getJson('/hr/payroll/employee-salaries/data')
            ->assertOk();

        $response->assertJsonCount(1, 'data');

        $response->assertJsonFragment([
            'basic_salary' => '5,000.00',
        ]);

        $response->assertJsonMissing([
            'basic_salary' => '7,000.00',
        ]);
    }

    public function test_employee_cannot_create_or_update_salary_profiles(): void
    {
        $this->actingAs($this->employee)
            ->post('/hr/payroll/employee-salaries', [
                'employee_profile_id' => $this->employeeProfile->id,
                'basic_salary' => 9000,
                'currency_code' => 'ETB',
                'effective_from' => '2026-11-01',
                'status' => 'active',
            ])
            ->assertForbidden();

        $this->actingAs($this->employee)
            ->put(
                '/hr/payroll/employee-salaries/'.$this->employeeSalary->id,
                [
                    'employee_profile_id' => $this->employeeProfile->id,
                    'basic_salary' => 9000,
                    'currency_code' => 'ETB',
                    'effective_from' => '2026-11-01',
                    'status' => 'active',
                ]
            )
            ->assertForbidden();
    }

    public function test_user_without_payroll_view_cannot_access_salary_pages_or_data(): void
    {
        $this->actingAs($this->unauthorized)
            ->get('/hr/payroll/employee-salaries')
            ->assertForbidden();

        $this->actingAs($this->unauthorized)
            ->getJson('/hr/payroll/employee-salaries/data')
            ->assertForbidden();
    }

    public function test_employee_cannot_update_another_employees_salary(): void
    {
        $this->actingAs($this->employee)
            ->put(
                '/hr/payroll/employee-salaries/'.$this->colleagueSalary->id,
                [
                    'employee_profile_id' => $this->colleague->employeeProfile->id,
                    'basic_salary' => 12000,
                    'currency_code' => 'ETB',
                    'effective_from' => '2026-11-01',
                    'status' => 'active',
                ]
            )
            ->assertForbidden();
    }

    private function createSalary(
        EmployeeProfile $employee,
        float $amount
    ): EmployeeSalary {
        return EmployeeSalary::query()->create([
            'employee_profile_id' => $employee->id,
            'basic_salary' => $amount,
            'currency_code' => 'ETB',
            'effective_from' => '2026-01-01',
            'effective_to' => null,
            'status' => 'active',
            'notes' => 'Payroll access test',
        ]);
    }
}

