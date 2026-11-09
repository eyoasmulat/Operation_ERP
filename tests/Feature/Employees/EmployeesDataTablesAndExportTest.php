<?php

namespace Tests\Feature\Employees;

use App\Authorization\DataScope;
use App\Jobs\Employees\ExportEmployeesJob;
use App\Models\EmployeeDocument;
use App\Models\EmployeeLifecycleTemplate;
use App\Models\EmployeeProfile;
use App\Models\EmployeeTrainingRecord;
use App\Models\OrganizationalUnit;
use App\Models\Permission;
use App\Models\ResourceShare;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class EmployeesDataTablesAndExportTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private User $admin;

    private OrganizationalUnit $unit;

    private EmployeeProfile $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();

        $this->unit = OrganizationalUnit::factory()->create(['name' => 'Engineering']);
        $this->admin = $this->staff(
            [
                'employees.view',
                'employees.create',
                'employees.update',
                'employees.delete',
                'employees.manage_lifecycle_templates',
                'employees.manage_training',
                'employees.view_documents',
                'access_sharing.manage',
            ],
            DataScope::All,
            $this->unit
        );

        $this->employee = EmployeeProfile::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'full_name' => 'Jane Developer',
            'work_email' => 'jane@example.com',
            'job_title' => 'Software Engineer',
            'employment_status' => 'active',
        ]);
    }

    private function staff(array $permissions, DataScope $scope, ?OrganizationalUnit $unit = null): User
    {
        $user = $this->userWithPermissions($permissions, $scope);
        EmployeeProfile::factory()->create(['user_id' => $user->id, 'organizational_unit_id' => $unit?->id]);
        $this->flushAccess();

        return $user;
    }

    public function test_employees_datatable_endpoint_returns_json(): void
    {
        $response = $this->actingAs($this->admin)
            ->getJson(route('employees.data', ['status' => 'active', 'search' => 'Jane Developer']));

        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);

        $data = $response->json('data');
        $this->assertNotEmpty($data);
        $this->assertStringContainsString('Jane Developer', $data[0]['full_name']);
    }

    public function test_employees_export_direct_csv_and_xlsx(): void
    {
        $csvResponse = $this->actingAs($this->admin)
            ->get(route('employees.export', ['format' => 'csv', 'status' => 'active']));

        $csvResponse->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('content-type'));

        $xlsxResponse = $this->actingAs($this->admin)
            ->get(route('employees.export', ['format' => 'xlsx', 'status' => 'active']));

        $xlsxResponse->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $xlsxResponse->headers->get('content-type'));
    }

    public function test_employees_export_queue_dispatches_job(): void
    {
        Queue::fake();

        $response = $this->actingAs($this->admin)
            ->get(route('employees.export', ['format' => 'csv', 'queue' => 1, 'status' => 'active']));

        $response->assertRedirect();
        Queue::assertPushed(ExportEmployeesJob::class);
    }

    public function test_lifecycle_templates_datatable_endpoint_returns_json(): void
    {
        EmployeeLifecycleTemplate::query()->create([
            'type' => 'onboarding',
            'name' => 'Standard Developer Onboarding',
            'code' => 'DEV_ONBOARD',
            'description' => 'Checklist for new software engineers',
            'is_active' => true,
            'is_default' => true,
        ]);

        $response = $this->actingAs($this->admin)
            ->getJson(route('employees.lifecycle-templates.data'));

        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);

        $data = $response->json('data');
        $this->assertNotEmpty($data);
        $this->assertStringContainsString('Standard Developer Onboarding', $data[0]['name']);
    }

    public function test_employee_shares_datatable_endpoint_returns_json(): void
    {
        $otherUser = User::factory()->create();
        $perm = Permission::query()->firstOrCreate(['name' => 'employees.view', 'guard_name' => 'web']);

        ResourceShare::query()->create([
            'shareable_type' => $this->employee->getMorphClass(),
            'shareable_id' => $this->employee->id,
            'grantee_type' => ResourceShare::GRANTEE_USER,
            'grantee_id' => $otherUser->id,
            'permission_id' => $perm->id,
            'created_by_id' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)
            ->getJson(route('employees.shares.data', $this->employee));

        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);

        $data = $response->json('data');
        $this->assertNotEmpty($data);
        $this->assertStringContainsString($otherUser->name, $data[0]['grantee']);
    }

    public function test_employee_training_and_documents_datatable_endpoints(): void
    {
        EmployeeTrainingRecord::query()->create([
            'employee_profile_id' => $this->employee->id,
            'kind' => 'qualification',
            'title' => 'AWS Certified Solutions Architect',
            'provider' => 'Amazon Web Services',
            'completed_on' => '2026-05-10',
        ]);

        EmployeeDocument::query()->create([
            'employee_profile_id' => $this->employee->id,
            'category' => 'contract',
            'title' => 'Employment Contract',
            'original_name' => 'contract.pdf',
            'disk' => 'local',
            'path' => 'documents/contract.pdf',
            'size' => 1024,
            'mime_type' => 'application/pdf',
            'uploaded_by_id' => $this->admin->id,
        ]);

        $trainingResponse = $this->actingAs($this->admin)
            ->getJson(route('employees.training.data', $this->employee));

        $trainingResponse->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);

        $this->assertStringContainsString('AWS Certified Solutions Architect', $trainingResponse->json('data')[0]['title']);

        $docsResponse = $this->actingAs($this->admin)
            ->getJson(route('employees.documents.data', $this->employee));

        $docsResponse->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);

        $this->assertStringContainsString('Employment Contract', $docsResponse->json('data')[0]['title']);
    }
}
