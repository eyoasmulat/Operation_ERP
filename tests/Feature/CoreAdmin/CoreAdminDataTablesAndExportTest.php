<?php

namespace Tests\Feature\CoreAdmin;

use App\Authorization\DataScope;
use App\Models\BusinessDocument;
use App\Models\DocumentCategory;
use App\Models\DocumentType;
use App\Models\OrganizationalUnit;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class CoreAdminDataTablesAndExportTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const PERMISSIONS = [
        'documents.view', 'documents.upload', 'documents.manage_types',
        'accounts.view', 'accounts.create', 'accounts.deactivate',
        'organizational_units.view', 'organizational_units.create', 'organizational_units.update',
        'roles.view', 'roles.create', 'roles.update', 'roles.assign',
        'audit_logs.view', 'audit_logs.view_sensitive',
    ];

    private User $admin;

    private OrganizationalUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->syncPermissions();
        Storage::fake('local');

        $this->unit = OrganizationalUnit::factory()->create();
        $this->admin = $this->userWithPermissions(self::PERMISSIONS, DataScope::All);
    }

    public function test_business_documents_datatable_and_export(): void
    {
        $type = DocumentType::query()->first() ?? DocumentType::create([
            'name' => 'Policy',
            'slug' => 'policy',
            'is_active' => true,
        ]);

        $cat = DocumentCategory::query()->first() ?? DocumentCategory::create([
            'name' => 'HR',
            'slug' => 'hr',
            'is_active' => true,
        ]);

        $docA = BusinessDocument::factory()->create([
            'document_number' => 'DOC-001',
            'title' => 'Information Security Policy 2026',
            'status' => 'published',
            'owner_id' => $this->admin->id,
            'organizational_unit_id' => $this->unit->id,
        ]);

        BusinessDocument::factory()->create([
            'document_number' => 'DOC-002',
            'title' => 'Leave Guidelines',
            'status' => 'draft',
            'owner_id' => $this->admin->id,
            'organizational_unit_id' => $this->unit->id,
        ]);

        // DataTable search & actions
        $response = $this->actingAs($this->admin)->getJson(route('documents.data', [
            'search' => ['value' => 'Security Policy'],
        ]));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('Information Security Policy', $data[0]['title']);
        $this->assertStringContainsString('/documents/'.$docA->id, $data[0]['actions']);

        // CSV export
        $csvResponse = $this->actingAs($this->admin)->get(route('documents.export', [
            'format' => 'csv',
            'status' => 'published',
        ]));
        $csvResponse->assertOk();
        $csvResponse->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // XLSX export
        $xlsxResponse = $this->actingAs($this->admin)->get(route('documents.export', [
            'format' => 'xlsx',
        ]));
        $xlsxResponse->assertOk();
        $xlsxResponse->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_accounts_datatable_and_export(): void
    {
        $userA = User::factory()->create([
            'name' => 'Alice Wonder',
            'email' => 'alice@wonderland.test',
        ]);

        User::factory()->create([
            'name' => 'Bob Builder',
            'email' => 'bob@builder.test',
        ]);

        // DataTable search
        $response = $this->actingAs($this->admin)->getJson(route('accounts.data', [
            'search' => ['value' => 'Alice'],
        ]));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('Alice Wonder', $data[0]['name']);

        // CSV export
        $csvResponse = $this->actingAs($this->admin)->get(route('accounts.export', [
            'format' => 'csv',
        ]));
        $csvResponse->assertOk();
        $csvResponse->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // XLSX export
        $xlsxResponse = $this->actingAs($this->admin)->get(route('accounts.export', [
            'format' => 'xlsx',
        ]));
        $xlsxResponse->assertOk();
        $xlsxResponse->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_organizational_units_datatable_and_export(): void
    {
        $response = $this->actingAs($this->admin)->getJson(route('organization.units.data'));
        $response->assertOk();

        // CSV export
        $csvResponse = $this->actingAs($this->admin)->get(route('organization.units.export', [
            'format' => 'csv',
        ]));
        $csvResponse->assertOk();
        $csvResponse->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // XLSX export
        $xlsxResponse = $this->actingAs($this->admin)->get(route('organization.units.export', [
            'format' => 'xlsx',
        ]));
        $xlsxResponse->assertOk();
        $xlsxResponse->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_roles_datatable_and_export(): void
    {
        $role = Role::create([
            'name' => 'Financial Auditor',
            'data_scope' => DataScope::All,
            'is_active' => true,
        ]);

        // DataTable search
        $response = $this->actingAs($this->admin)->getJson(route('access.roles.data', [
            'search' => ['value' => 'Auditor'],
        ]));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('Financial Auditor', $data[0]['name']);

        // CSV export
        $csvResponse = $this->actingAs($this->admin)->get(route('access.roles.export', [
            'format' => 'csv',
        ]));
        $csvResponse->assertOk();
        $csvResponse->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // XLSX export
        $xlsxResponse = $this->actingAs($this->admin)->get(route('access.roles.export', [
            'format' => 'xlsx',
        ]));
        $xlsxResponse->assertOk();
        $xlsxResponse->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_user_access_datatable_and_export(): void
    {
        $user = User::factory()->create([
            'name' => 'Charlie Chaplin',
            'email' => 'charlie@silent.test',
        ]);

        // DataTable search
        $response = $this->actingAs($this->admin)->getJson(route('access.users.data', [
            'search' => ['value' => 'Charlie'],
        ]));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('Charlie Chaplin', $data[0]['name']);

        // CSV export
        $csvResponse = $this->actingAs($this->admin)->get(route('access.users.export', [
            'format' => 'csv',
        ]));
        $csvResponse->assertOk();
        $csvResponse->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // XLSX export
        $xlsxResponse = $this->actingAs($this->admin)->get(route('access.users.export', [
            'format' => 'xlsx',
        ]));
        $xlsxResponse->assertOk();
        $xlsxResponse->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_access_review_datatable(): void
    {
        $response = $this->actingAs($this->admin)->getJson(route('audit.access-review.data', [
            'from' => now()->subDays(7)->toDateString(),
            'to' => now()->toDateString(),
        ]));

        $response->assertOk();
    }
}
