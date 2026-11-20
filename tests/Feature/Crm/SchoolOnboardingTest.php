<?php

namespace Tests\Feature\Crm;

use App\Models\CrmSchool;
use App\Models\CrmSchoolChecklistItem;
use App\Models\CrmSchoolChecklistTemplate;
use App\Models\CrmSchoolStage;
use App\Models\EmployeeProfile;
use App\Models\Lookup;
use App\Models\OrganizationalUnit;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Task;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Crm\SchoolOnboardingService;
use App\Services\Tasks\TaskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SchoolOnboardingTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $implementer;

    private OrganizationalUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutExceptionHandling();

        $this->unit = OrganizationalUnit::query()->create([
            'name' => 'CRM & School Implementation',
            'code' => 'CRM-SCH',
            'type' => 'department',
            'is_active' => true,
        ]);

        $this->manager = User::factory()->create([
            'name' => 'Natnael Getachew',
            'email' => 'natnael.getachew@aittechworld.com',
        ]);

        $this->implementer = User::factory()->create([
            'name' => 'School Implementation Specialist',
            'email' => 'impl@aittechworld.com',
        ]);

        EmployeeProfile::query()->create([
            'user_id' => $this->manager->id,
            'employee_number' => 'EMP-SCH-001',
            'full_name' => 'Natnael Getachew',
            'work_email' => $this->manager->email,
            'organizational_unit_id' => $this->unit->id,
            'employment_status' => 'active',
            'start_date' => now()->subYear()->toDateString(),
        ]);

        EmployeeProfile::query()->create([
            'user_id' => $this->implementer->id,
            'employee_number' => 'EMP-SCH-002',
            'full_name' => 'School Implementer',
            'work_email' => $this->implementer->email,
            'organizational_unit_id' => $this->unit->id,
            'employment_status' => 'active',
            'start_date' => now()->subMonths(6)->toDateString(),
        ]);

        $role = Role::query()->create([
            'name' => 'CRM School Admin',
            'guard_name' => 'web',
            'data_scope' => 'all',
            'is_active' => true,
        ]);

        $permissionNames = [
            'crm_customers.view',
            'crm_customers.create',
            'crm_customers.update',
            'crm_customers.delete',
            'crm_customers.assign',
            'crm_organizations.view',
            'crm_organizations.create',
            'crm_organizations.update',
            'crm_contacts.view',
            'crm_contacts.create',
            'crm_contacts.update',
            'crm_tickets.view',
            'crm_tickets.create',
            'crm_tickets.update',
            'tickets.view',
            'tickets.create',
            'tickets.update',
            'tasks.view',
            'tasks.create',
            'tasks.update',
            'tasks.review',
            'tasks.approve',
        ];

        $permissionIds = [];
        foreach ($permissionNames as $name) {
            $perm = Permission::query()->firstOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['module' => strstr($name, '.', true) ?: 'crm', 'action' => substr(strrchr($name, '.') ?: '.view', 1)]
            );
            $permissionIds[] = $perm->id;
        }

        $role->permissions()->sync($permissionIds);
        $this->manager->assignRole($role);
        $this->implementer->assignRole($role);
    }

    public function test_creating_a_school_auto_creates_organization_contact_customer_and_eight_stage_checklist(): void
    {
        $schoolType = Lookup::query()->where('type', 'school_types')->first();

        $response = $this->actingAs($this->manager)->post('/crm/schools', [
            'name' => 'Gibson Youth Academy',
            'code' => 'GYA-001',
            'school_type_id' => $schoolType?->id,
            'bank_manager_branch_name' => 'CBE Bole Medhanialem Branch',
            'bank_manager_name' => 'Ato Kebede',
            'bank_manager_phone' => '+251911888888',
            'district_name' => 'East Addis District',
            'address' => 'Bole Atlas Road',
            'contact_name' => 'Dr. Gibson Principal',
            'contact_phone' => '+251911223344',
            'contact_email' => 'info@gibson.edu.et',
            'sales_owner_id' => $this->manager->id,
            'implementation_owner_id' => $this->implementer->id,
            'organizational_unit_id' => $this->unit->id,
            'branches' => [
                [
                    'name' => 'Bole Main Campus',
                    'student_count' => 1250,
                    'contact_name' => 'Ato Dawit',
                    'contact_phone' => '+251911000001',
                    'address' => 'Bole',
                    'is_main' => true,
                ],
                [
                    'name' => 'CMC Campus',
                    'student_count' => 850,
                    'contact_name' => 'W/ro Sara',
                    'contact_phone' => '+251911000002',
                    'address' => 'CMC',
                    'is_main' => false,
                ],
            ],
        ]);

        $school = CrmSchool::query()->firstOrFail();
        $response->assertRedirect(route('crm.schools.show', $school));

        $this->assertNotNull($school->organization_id);
        $this->assertNotNull($school->primary_contact_id);
        $this->assertNotNull($school->customer_id);
        $this->assertSame($school->organization_id, $school->customer->organization_id);
        $this->assertNull($school->customer->contact_id);
        $this->assertSame('Gibson Youth Academy', $school->organization->name);
        $this->assertSame('Gibson Youth Academy', $school->customer->displayName());
        $this->assertSame(2100, $school->total_student_count);
        $this->assertCount(2, $school->branches);

        // 12 stages with 63 total default checklist items
        $this->assertSame(63, $school->checklistItems()->count());

        $registeredItem = $school->checklistItems()
            ->where('stage_key', 'lead')
            ->where('title', 'School registered')
            ->firstOrFail();
        $this->assertSame('completed', $registeredItem->status);
    }

    public function test_assigning_checklist_item_creates_erp_task_and_syncs_completion_both_ways(): void
    {
        $this->actingAs($this->manager)->post('/crm/schools', [
            'name' => 'Sandford International School',
            'contact_name' => 'Admin Director',
            'contact_phone' => '+251911556677',
            'sales_owner_id' => $this->manager->id,
            'implementation_owner_id' => $this->implementer->id,
            'organizational_unit_id' => $this->unit->id,
        ]);

        $school = CrmSchool::query()->firstOrFail();
        /** @var CrmSchoolChecklistItem $item */
        $item = $school->checklistItems()
            ->where('stage_key', 'school_setup')
            ->where('title', 'School profile created')
            ->firstOrFail();

        // Assign checklist item to implementer -> auto-creates ERP Task
        $this->actingAs($this->manager)
            ->patch("/crm/schools/{$school->id}/checklist/{$item->id}", [
                'title' => $item->title,
                'status' => 'in_progress',
                'assigned_to_user_id' => $this->implementer->id,
            ])
            ->assertRedirect();

        $item->refresh();
        $this->assertNotNull($item->task_id);

        $task = Task::query()->findOrFail($item->task_id);
        $this->assertStringContainsString('Sandford International School', $task->title);

        // Toggle checklist item to completed -> ERP Task becomes Completed
        $this->actingAs($this->implementer)
            ->post("/crm/schools/{$school->id}/checklist/{$item->id}/toggle")
            ->assertRedirect();

        $item->refresh();
        $task->refresh();
        $this->assertSame('completed', $item->status);
        $this->assertSame('completed', $task->status);

        // Reverse sync: completing another linked task via TaskService marks its checklist item completed
        /** @var CrmSchoolChecklistItem $secondItem */
        $secondItem = $school->checklistItems()
            ->where('stage_key', 'school_setup')
            ->where('title', 'Academic year configured')
            ->firstOrFail();

        $this->actingAs($this->manager)
            ->patch("/crm/schools/{$school->id}/checklist/{$secondItem->id}", [
                'title' => $secondItem->title,
                'status' => 'in_progress',
                'assigned_to_user_id' => $this->implementer->id,
            ]);

        $secondItem->refresh();
        $secondTask = Task::query()->findOrFail($secondItem->task_id);
        $secondTask->forceFill(['status' => 'reviewed', 'reviewer_user_id' => $this->manager->id])->save();

        app(TaskService::class)->changeStatus($secondTask, 'completed', null, $this->manager);

        $secondItem->refresh();
        $this->assertSame('completed', $secondItem->status);
    }

    public function test_internal_kyc_send_receive_and_verification_updates_branches_and_advances_stage(): void
    {
        $this->actingAs($this->manager)->post('/crm/schools', [
            'name' => 'Hillside School',
            'contact_name' => 'Ato Yosef',
            'contact_phone' => '+251922334455',
            'sales_owner_id' => $this->manager->id,
            'organizational_unit_id' => $this->unit->id,
        ]);

        $school = CrmSchool::query()->firstOrFail();

        // Mark remaining lead checklist item completed so stage advances once KYC is verified
        $school->checklistItems()->where('stage_key', 'lead')->update([
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        // 1. Mark KYC requested/sent internally
        $this->actingAs($this->manager)
            ->post("/crm/schools/{$school->id}/kyc/send")
            ->assertRedirect();

        $school->refresh();
        $this->assertSame('sent', $school->kyc_status);

        // 2. Internal employee records KYC received & branches
        $this->actingAs($this->manager)
            ->post("/crm/schools/{$school->id}/kyc/submit", [
                'contact_name' => 'Ato Yosef Bekele',
                'contact_phone' => '+251922334455',
                'contact_email' => 'yosef@hillside.edu.et',
                'address' => 'Yeka Hills, Addis Ababa',
                'bank_manager_branch_name' => 'CBE Yeka Branch',
                'district_name' => 'North Addis District',
                'branches' => [
                    [
                        'name' => 'Yeka High School Campus',
                        'student_count' => 950,
                        'contact_name' => 'Ato Yosef',
                        'contact_phone' => '+251922334455',
                        'address' => 'Yeka',
                    ],
                    [
                        'name' => 'Elementary Wing',
                        'student_count' => 650,
                        'contact_name' => 'W/ro Martha',
                        'contact_phone' => '+251922334466',
                        'address' => 'CMC',
                    ],
                ],
            ])
            ->assertRedirect();

        $school->refresh();
        $this->assertSame('received', $school->kyc_status);
        $this->assertSame(1600, $school->total_student_count);

        // 3. Verify KYC internally
        $this->actingAs($this->manager)
            ->post("/crm/schools/{$school->id}/kyc/verify", [
                'notes' => 'Verified TIN, bank branch, and both campuses.',
            ])
            ->assertRedirect();

        $school->refresh();
        $this->assertSame('verified', $school->kyc_status);
        $this->assertSame('kickoff_meeting', $school->onboarding_stage);
    }

    public function test_school_support_tickets_dashboard_and_yajra_datatables_endpoints_work(): void
    {
        $ticketType = TicketType::query()->create([
            'name' => 'School Fee Support',
            'code' => 'SCH-SUP',
            'kind' => TicketType::KIND_ISSUE,
            'is_active' => true,
        ]);

        $this->actingAs($this->manager)->post('/crm/schools', [
            'name' => 'Bisrate Gabriel School',
            'contact_name' => 'Principal',
            'contact_phone' => '+251933445566',
            'sales_owner_id' => $this->manager->id,
            'organizational_unit_id' => $this->unit->id,
        ]);

        $school = CrmSchool::query()->firstOrFail();

        // Create ticket through existing CRM Tickets endpoint linked to $school->customer_id
        $this->actingAs($this->manager)
            ->post('/crm/tickets', [
                'title' => 'Telebirr merchant callback timeout',
                'description' => 'Parents report delay in receipt confirmation.',
                'ticket_type_id' => $ticketType->id,
                'priority' => 'high',
                'severity' => 'high',
                'channel' => 'phone',
                'customer_id' => $school->customer_id,
                'organizational_unit_id' => $this->unit->id,
            ])
            ->assertRedirect();

        $this->actingAs($this->manager)
            ->get("/crm/schools/{$school->id}/tickets")
            ->assertOk();

        $this->actingAs($this->manager)
            ->get('/crm/schools/dashboard')
            ->assertOk();

        $this->actingAs($this->manager)
            ->getJson('/crm/schools/data')
            ->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);

        $this->actingAs($this->manager)
            ->getJson('/crm/schools/kyc/data')
            ->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);
    }

    public function test_school_required_kyc_documents_checklist_and_upload_vault_sync(): void
    {
        Storage::fake('local');

        $this->actingAs($this->manager)->post('/crm/schools', [
            'name' => 'St. Joseph School',
            'contact_name' => 'Brother Director',
            'contact_phone' => '+251944556677',
            'sales_owner_id' => $this->manager->id,
            'organizational_unit_id' => $this->unit->id,
        ]);

        $school = CrmSchool::query()->firstOrFail();

        $service = app(SchoolOnboardingService::class);
        $checklist = $service->documentChecklistFor($school);

        // All 14 required school documents exist and start as "Not yet received."
        $this->assertCount(14, $checklist);
        $this->assertFalse($checklist[0]['is_received']);
        $this->assertSame('Not yet received.', $checklist[0]['status_label']);

        $tradeLicenseSlot = collect($checklist)->firstWhere('name', 'Renewed trade license');
        $this->assertNotNull($tradeLicenseSlot);

        $file = UploadedFile::fake()->create('st_joseph_trade_license_2026.pdf', 240, 'application/pdf');

        $this->actingAs($this->manager)
            ->post("/crm/schools/{$school->id}/documents", [
                'document_category_id' => $tradeLicenseSlot['category_id'],
                'file' => $file,
            ])
            ->assertRedirect();

        $updatedChecklist = $service->documentChecklistFor($school);
        $updatedSlot = collect($updatedChecklist)->firstWhere('name', 'Renewed trade license');

        $this->assertTrue($updatedSlot['is_received']);
        $this->assertSame('Received', $updatedSlot['status_label']);
        $this->assertSame('st_joseph_trade_license_2026.pdf', $updatedSlot['document']['original_filename']);

        $this->actingAs($this->manager)
            ->get("/crm/schools/{$school->id}/documents")
            ->assertOk();
    }

    public function test_dynamic_stages_checklist_templates_and_document_requirements_can_be_added_and_toggled(): void
    {
        $this->actingAs($this->manager)->post('/crm/schools', [
            'name' => 'Dynamic Template Academy',
            'contact_name' => 'Principal',
            'contact_phone' => '+251911009988',
            'sales_owner_id' => $this->manager->id,
            'organizational_unit_id' => $this->unit->id,
        ]);

        $school = CrmSchool::query()->firstOrFail();
        $this->assertSame(63, $school->checklistItems()->count());

        // 1. Visit stage categories, stage tasks, and template manager pages
        $this->actingAs($this->manager)
            ->get('/crm/schools/stage-categories')
            ->assertOk();

        $this->actingAs($this->manager)
            ->getJson('/crm/schools/stage-categories/data')
            ->assertOk()
            ->assertJsonPath('recordsTotal', 12);

        $this->actingAs($this->manager)
            ->get('/crm/schools/stage-tasks')
            ->assertOk();

        $this->actingAs($this->manager)
            ->getJson('/crm/schools/stage-tasks/data')
            ->assertOk()
            ->assertJsonPath('recordsTotal', 63);

        $this->actingAs($this->manager)
            ->get('/crm/schools/checklist-templates')
            ->assertOk();

        // 2. Add a new onboarding stage (Category)
        $this->actingAs($this->manager)
            ->post('/crm/schools/checklist-templates/stages', [
                'label' => 'Hardware & Biometrics',
                'position' => 13,
            ])
            ->assertRedirect();

        $newStage = CrmSchoolStage::query()
            ->where('code', 'hardware_biometrics')
            ->firstOrFail();

        // 3. Add a checklist template item under the new stage
        $this->actingAs($this->manager)
            ->post('/crm/schools/checklist-templates/items', [
                'stage_id' => $newStage->id,
                'group_name' => 'General',
                'title' => 'Install campus gate QR scanners',
                'default_due_days' => 14,
                'default_remind_days' => 2,
            ])
            ->assertRedirect();

        $newTemplate = CrmSchoolChecklistTemplate::query()
            ->where('stage_id', $newStage->id)
            ->firstOrFail();

        // Filter Stage Tasks DataTable by the new Stage Category
        $this->actingAs($this->manager)
            ->getJson('/crm/schools/stage-tasks/data?stage_id='.$newStage->id)
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1);

        // 4. Sync templates to existing schools -> school now has 64 checklist items
        $this->actingAs($this->manager)
            ->post('/crm/schools/checklist-templates/sync')
            ->assertRedirect();

        $this->assertSame(64, $school->checklistItems()->count());

        // 5. Deactivate the new checklist template -> untouched item is removed on sync
        $this->actingAs($this->manager)
            ->patch("/crm/schools/checklist-templates/items/{$newTemplate->id}", [
                'is_active' => false,
            ])
            ->assertRedirect();

        $this->actingAs($this->manager)
            ->post('/crm/schools/checklist-templates/sync')
            ->assertRedirect();

        $this->assertSame(63, $school->checklistItems()->count());

        // 6. Add a new required document & toggle active/inactive
        $this->actingAs($this->manager)
            ->post('/crm/schools/document-requirements', [
                'name' => 'Board resolution for fee collection account',
            ])
            ->assertRedirect();

        $newDocLookup = Lookup::query()
            ->where('type', 'school_document_types')
            ->where('name', 'Board resolution for fee collection account')
            ->firstOrFail();
        $this->assertTrue($newDocLookup->is_active);

        $this->actingAs($this->manager)
            ->post("/crm/schools/document-requirements/{$newDocLookup->id}/toggle")
            ->assertRedirect();

        $newDocLookup->refresh();
        $this->assertFalse($newDocLookup->is_active);
    }

    public function test_assigning_school_to_user_without_permission_fails_validation(): void
    {
        $unauthorizedUser = User::factory()->create([
            'name' => 'Regular Employee No CRM',
            'email' => 'regular@aittechworld.com',
        ]);

        $this->withExceptionHandling();

        $response = $this->actingAs($this->manager)->post('/crm/schools', [
            'name' => 'Addis Global Academy',
            'code' => 'AGA-001',
            'sales_owner_id' => $unauthorizedUser->id,
        ]);

        $response->assertSessionHasErrors('sales_owner_id');

        $response2 = $this->actingAs($this->manager)->post('/crm/schools', [
            'name' => 'Addis Global Academy 2',
            'code' => 'AGA-002',
            'implementation_owner_id' => $unauthorizedUser->id,
        ]);

        $response2->assertSessionHasErrors('implementation_owner_id');
    }

    public function test_assigning_school_checklist_task_to_user_without_permission_fails_validation(): void
    {
        $this->actingAs($this->manager)->post('/crm/schools', [
            'name' => 'Checklist Permission Test School',
            'code' => 'CPTS-001',
            'sales_owner_id' => $this->manager->id,
            'implementation_owner_id' => $this->implementer->id,
        ]);

        $school = CrmSchool::query()->where('code', 'CPTS-001')->firstOrFail();

        $unauthorizedUser = User::factory()->create([
            'name' => 'Regular Employee No CRM 2',
            'email' => 'regular2@aittechworld.com',
        ]);

        $this->withExceptionHandling();

        $response = $this->actingAs($this->manager)->post("/crm/schools/{$school->id}/checklist", [
            'stage_key' => 'mou_signed',
            'title' => 'Collect signed contract',
            'assigned_to_user_id' => $unauthorizedUser->id,
        ]);

        $response->assertSessionHasErrors('assigned_to_user_id');
    }

    public function test_kyc_verification_stage_does_not_block_advancing_while_other_stages_block(): void
    {
        $this->actingAs($this->manager)->post('/crm/schools', [
            'name' => 'Stage Progression Test School',
            'code' => 'SPTS-001',
            'sales_owner_id' => $this->manager->id,
            'implementation_owner_id' => $this->implementer->id,
        ]);

        $school = CrmSchool::query()->where('code', 'SPTS-001')->firstOrFail();

        // 1. Initially, lead stage has open items -> school must remain at 'lead'
        $this->assertSame('lead', $school->onboarding_stage);

        // 2. Mark all lead stage items complete, but keep kyc_verification items incomplete
        $school->checklistItems()->where('stage_key', 'lead')->update([
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        app(SchoolOnboardingService::class)->recalculateStageAndRollups($school);
        $school->refresh();

        // KYC does NOT block advancing -> school advances to kickoff_meeting
        $this->assertSame('kickoff_meeting', $school->onboarding_stage);

        // 3. Kickoff meeting DOES block -> cannot advance to next stage while kickoff items are open
        $school->checklistItems()->where('stage_key', 'kickoff_meeting')->limit(1)->update([
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        app(SchoolOnboardingService::class)->recalculateStageAndRollups($school);
        $school->refresh();

        // Still at kickoff_meeting because kickoff_meeting has remaining open items
        $this->assertSame('kickoff_meeting', $school->onboarding_stage);

        // 4. Once all kickoff_meeting items are completed, advances to next stage even with KYC still incomplete
        $school->checklistItems()->where('stage_key', 'kickoff_meeting')->update([
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        app(SchoolOnboardingService::class)->recalculateStageAndRollups($school);
        $school->refresh();

        // Advanced to school_setup while KYC items remain pending
        $this->assertSame('school_setup', $school->onboarding_stage);
        $this->assertTrue($school->checklistItems()->where('stage_key', 'kyc_verification')->where('status', '!=', 'completed')->exists());
    }

    public function test_completed_checklist_task_cannot_be_undone_or_edited(): void
    {
        $this->actingAs($this->manager)->post('/crm/schools', [
            'name' => 'Lock Task Test School',
            'code' => 'LTTS-001',
            'sales_owner_id' => $this->manager->id,
            'implementation_owner_id' => $this->implementer->id,
        ]);

        $school = CrmSchool::query()->where('code', 'LTTS-001')->firstOrFail();
        $item = $school->checklistItems()->where('status', 'pending')->firstOrFail();

        // 1. Mark completed
        $this->actingAs($this->manager)
            ->post("/crm/schools/{$school->id}/checklist/{$item->id}/toggle")
            ->assertRedirect();

        $item->refresh();
        $this->assertSame('completed', $item->status);

        // 2. Attempting to toggle again to make it undone must fail validation
        $this->withExceptionHandling();

        $responseToggle = $this->actingAs($this->manager)
            ->post("/crm/schools/{$school->id}/checklist/{$item->id}/toggle");
        $responseToggle->assertSessionHasErrors('status');

        $item->refresh();
        $this->assertSame('completed', $item->status);

        // 3. Attempting to edit a completed task must also fail validation
        $responseEdit = $this->actingAs($this->manager)
            ->patch("/crm/schools/{$school->id}/checklist/{$item->id}", [
                'title' => 'Tampered Title',
            ]);
        $responseEdit->assertSessionHasErrors('status');

        $item->refresh();
        $this->assertNotSame('Tampered Title', $item->title);
    }

    public function test_completed_overdue_task_remains_flagged_as_overdue(): void
    {
        $this->actingAs($this->manager)->post('/crm/schools', [
            'name' => 'Overdue Completion Test School',
            'code' => 'OCTS-001',
            'sales_owner_id' => $this->manager->id,
            'implementation_owner_id' => $this->implementer->id,
        ]);

        $school = CrmSchool::query()->where('code', 'OCTS-001')->firstOrFail();
        $item = $school->checklistItems()->where('status', 'pending')->firstOrFail();

        // Set due date in the past
        $item->update(['due_date' => now()->subDays(3)->toDateString()]);
        $item->refresh();

        $this->assertTrue($item->isOverdue());

        // Complete the overdue task
        $this->actingAs($this->manager)
            ->post("/crm/schools/{$school->id}/checklist/{$item->id}/toggle")
            ->assertRedirect();

        $item->refresh();
        $this->assertSame('completed', $item->status);

        // It remains flagged as an overdue task that was completed
        $this->assertTrue($item->isOverdue());
    }

    public function test_skipped_task_can_be_edited_and_allows_stage_progression(): void
    {
        $this->actingAs($this->manager)->post('/crm/schools', [
            'name' => 'Skipped Task Test School',
            'code' => 'STTS-001',
            'sales_owner_id' => $this->manager->id,
            'implementation_owner_id' => $this->implementer->id,
        ]);

        $school = CrmSchool::query()->where('code', 'STTS-001')->firstOrFail();
        $pendingItem = $school->checklistItems()->where('stage_key', 'lead')->where('status', 'pending')->firstOrFail();

        // Mark pending item as skipped
        $this->actingAs($this->manager)
            ->patch("/crm/schools/{$school->id}/checklist/{$pendingItem->id}", [
                'status' => 'skipped',
            ])
            ->assertRedirect();

        $pendingItem->refresh();
        $this->assertSame('skipped', $pendingItem->status);
        $this->assertSame($this->manager->id, $pendingItem->completed_by_user_id);
        $this->assertNotNull($pendingItem->completed_at);

        $originalSkippedAt = $pendingItem->completed_at->toIso8601String();

        // Audit log records who skipped it and when
        $this->assertDatabaseHas('activity_log', [
            'event' => 'crm_school.checklist_item_updated',
            'subject_id' => $school->id,
            'causer_id' => $this->manager->id,
        ]);

        // Skipped task CAN be edited at any time while preserving who skipped it and when
        $this->actingAs($this->implementer)
            ->patch("/crm/schools/{$school->id}/checklist/{$pendingItem->id}", [
                'title' => 'Updated Skipped Task Title',
            ])
            ->assertRedirect();

        $pendingItem->refresh();
        $this->assertSame('Updated Skipped Task Title', $pendingItem->title);
        $this->assertSame($this->manager->id, $pendingItem->completed_by_user_id);
        $this->assertSame($originalSkippedAt, $pendingItem->completed_at->toIso8601String());

        // School checklist view exposes skipped_by and skipped_at_formatted
        $this->actingAs($this->manager)
            ->get("/crm/schools/{$school->id}/checklist")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('checklistStages.0.items', function ($items) use ($pendingItem): bool {
                    $matched = collect($items)->firstWhere('id', $pendingItem->id);

                    return $matched !== null
                        && $matched['skipped_by'] === $this->manager->name
                        && ! empty($matched['skipped_at_formatted']);
                })
            );

        // Mark remaining pending items in lead stage as completed
        $school->checklistItems()->where('stage_key', 'lead')->where('status', 'pending')->update([
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        // Stage containing a mix of skipped and completed tasks advances without blocking
        app(SchoolOnboardingService::class)->recalculateStageAndRollups($school);
        $school->refresh();

        $this->assertSame('kickoff_meeting', $school->onboarding_stage);
    }

    public function test_checklist_task_due_date_cannot_be_edited_by_logged_in_user(): void
    {
        $this->withExceptionHandling();

        $this->actingAs($this->manager)->post('/crm/schools', [
            'name' => 'Locked Due Date School',
            'code' => 'LDDS-001',
            'sales_owner_id' => $this->manager->id,
            'implementation_owner_id' => $this->implementer->id,
        ]);

        $school = CrmSchool::query()->where('code', 'LDDS-001')->firstOrFail();
        $item = $school->checklistItems()->where('status', 'pending')->firstOrFail();

        $originalDueDate = now()->addDays(3)->toDateString();
        $item->update(['due_date' => $originalDueDate]);
        $item->refresh();

        // Attempting to change due_date is rejected with a validation error
        $this->actingAs($this->manager)
            ->patch("/crm/schools/{$school->id}/checklist/{$item->id}", [
                'due_date' => now()->addDays(10)->toDateString(),
            ])
            ->assertSessionHasErrors([
                'due_date' => 'Checklist task due dates cannot be edited.',
            ]);

        $item->refresh();
        $this->assertSame($originalDueDate, $item->due_date?->toDateString());

        // Attempting to clear due_date is also rejected
        $this->actingAs($this->manager)
            ->patch("/crm/schools/{$school->id}/checklist/{$item->id}", [
                'due_date' => null,
            ])
            ->assertSessionHasErrors([
                'due_date' => 'Checklist task due dates cannot be edited.',
            ]);

        $item->refresh();
        $this->assertSame($originalDueDate, $item->due_date?->toDateString());

        // Updating other fields without changing due_date succeeds
        $this->actingAs($this->manager)
            ->patch("/crm/schools/{$school->id}/checklist/{$item->id}", [
                'assigned_to_user_id' => $this->implementer->id,
                'remind_days_before' => 3,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertSame($this->implementer->id, $item->assigned_to_user_id);
        $this->assertSame(3, $item->remind_days_before);
        $this->assertSame($originalDueDate, $item->due_date?->toDateString());
    }
}
