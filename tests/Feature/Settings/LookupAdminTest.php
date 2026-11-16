<?php

namespace Tests\Feature\Settings;

use App\Authorization\DataScope;
use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Lookup;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Status;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Crm\LeadResponseTrackingService;
use App\Support\StatusTones;
use Database\Seeders\CrmReferenceSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class LookupAdminTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->seed(LookupSeeder::class);
        $this->seed(CrmReferenceSeeder::class);
    }

    private function admin(): User
    {
        return $this->userWithPermissions(
            [
                'crm_settings.view',
                'crm_settings.manage',
                'system_settings.view',
                'system_settings.update',
                'workflow.view',
                'workflow.manage',
                'crm_organizations.view',
                'crm_organizations.create',
                'crm_organizations.update',
                'crm_organizations.delete',
                'crm_leads.view',
                'crm_customers.view',
                'crm_opportunities.view',
                'crm_activities.view',
                'tasks.view',
                'projects.view',
                'tickets.view',
                'attendance.view',
                'weekly_plans.view',
            ],
            DataScope::All
        );
    }

    public function test_guests_cannot_access_lookups_settings(): void
    {
        $this->get('/settings/lookups')->assertRedirect('/login');
        $this->post('/settings/lookups/lead_statuses', ['name' => 'Demo'])->assertRedirect('/login');
    }

    public function test_authorized_user_can_view_lookup_admin_page(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->get('/settings/lookups/lead_statuses');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('settings/lookups/index')
            ->has('types')
            ->has('colorPalette')
            ->where('type', 'lead_statuses')
        );
    }

    public function test_admin_can_create_lookup_with_auto_assigned_color_and_position(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post('/settings/lookups/industries', [
            'name' => 'Aerospace & Defense',
            'code' => 'aerospace_defense',
            'description' => 'Aviation and defense manufacturing',
            // color intentionally omitted to test auto-assignment
        ]);

        $response->assertRedirect();

        $created = Lookup::query()
            ->where('type', 'industries')
            ->where('code', 'aerospace_defense')
            ->firstOrFail();

        $this->assertSame('Aerospace & Defense', $created->name);
        $this->assertSame('Aviation and defense manufacturing', $created->description);
        $this->assertNotEmpty($created->color);
        $this->assertTrue($created->is_active);
        $this->assertGreaterThan(0, $created->position);
    }

    public function test_admin_can_update_lookup_and_flushes_cache(): void
    {
        $admin = $this->admin();

        $item = Lookup::query()->where('type', 'lead_statuses')->where('code', 'qualified')->firstOrFail();

        // Warm runtime cache
        $this->assertContains('qualified', Lookup::valuesFor('lead_statuses'));

        $response = $this->actingAs($admin)->patch("/settings/lookups/lead_statuses/{$item->id}", [
            'name' => 'Highly Qualified Lead',
            'color' => 'purple',
            'is_terminal' => true,
            'is_converted' => false,
        ]);

        $response->assertRedirect();

        $item->refresh();
        $this->assertSame('Highly Qualified Lead', $item->name);
        $this->assertSame('purple', $item->color);
        $this->assertTrue($item->is_terminal);

        // Cache was flushed
        $map = Lookup::mapFor('lead_statuses');
        $this->assertSame('Highly Qualified Lead', $map['qualified']);
        $this->assertContains('qualified', Lookup::terminalCodesFor('lead_statuses'));
    }

    public function test_admin_can_toggle_lookup_active_state(): void
    {
        $admin = $this->admin();

        $item = Lookup::query()->where('type', 'closed_lost_reasons')->where('code', 'budget_constraints')->firstOrFail();
        $this->assertTrue($item->is_active);

        $response = $this->actingAs($admin)->patch("/settings/lookups/closed_lost_reasons/{$item->id}/toggle");
        $response->assertRedirect();

        $item->refresh();
        $this->assertFalse($item->is_active);

        // Deactivated item is excluded from optionsFor() and valuesFor()
        $this->assertNotContains('budget_constraints', Lookup::valuesFor('closed_lost_reasons'));
    }

    public function test_admin_can_reorder_lookups(): void
    {
        $admin = $this->admin();

        $items = Lookup::query()->where('type', 'customer_account_statuses')->orderBy('position')->get();
        $this->assertCount(2, $items);

        $reversedIds = [$items[1]->id, $items[0]->id];

        $response = $this->actingAs($admin)->patch('/settings/lookups/customer_account_statuses/reorder', [
            'ids' => $reversedIds,
        ]);

        $response->assertRedirect();

        $items[0]->refresh();
        $items[1]->refresh();

        $this->assertSame(0, $items[1]->position);
        $this->assertSame(1, $items[0]->position);
    }

    public function test_validation_prevents_duplicate_lookup_code_within_same_type(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post('/settings/lookups/lead_statuses', [
            'name' => 'Another New Status',
            'code' => 'new', // already exists in lead_statuses
            'color' => 'blue',
        ]);

        $response->assertSessionHasErrors(['code']);
    }

    public function test_lead_source_crud_via_lookup_controller_and_preserves_lead_relation(): void
    {
        $admin = $this->admin();

        // 1. Create a lead source
        $response = $this->actingAs($admin)->post('/settings/lookups/lead_sources', [
            'name' => 'Podcast Sponsorship',
            'code' => 'podcast_sponsor',
            'description' => 'Ads run on tech podcasts',
            'color' => 'indigo',
        ]);

        $response->assertRedirect();

        $source = LeadSource::query()->where('code', 'podcast_sponsor')->firstOrFail();
        $this->assertSame('Podcast Sponsorship', $source->name);
        $this->assertSame('indigo', $source->color);

        // 2. Associate a lead with this source
        $lead = Lead::factory()->create([
            'source_id' => $source->id,
            'owner_id' => $admin->id,
        ]);

        $this->assertSame($source->id, $lead->source_id);
        $this->assertSame('Podcast Sponsorship', $lead->source->name);

        // 3. Update lead source
        $this->actingAs($admin)->patch("/settings/lookups/lead_sources/{$source->id}", [
            'name' => 'Podcast Ads & Sponsors',
            'color' => 'purple',
        ])->assertRedirect();

        $source->refresh();
        $this->assertSame('Podcast Ads & Sponsors', $source->name);
        $this->assertSame('purple', $source->color);

        // 4. Toggle lead source
        $this->actingAs($admin)->patch("/settings/lookups/lead_sources/{$source->id}/toggle")->assertRedirect();
        $source->refresh();
        $this->assertFalse($source->is_active);
    }

    public function test_dynamic_status_tones_reads_from_database_and_flushes_cache(): void
    {
        // 1. Initial color for 'new' in CRM lead status is 'blue'
        $tone = StatusTones::for('crm_lead', 'new');
        $this->assertSame('blue', $tone);
        $this->assertSame('#2563EB', StatusTones::hex($tone));

        // 2. Update the color in database
        $lookup = Lookup::query()->where('type', 'lead_statuses')->where('code', 'new')->firstOrFail();
        $lookup->color = 'teal';
        $lookup->save(); // flushes StatusTones cache automatically via booted()

        // 3. Immediate reflection
        $newTone = StatusTones::for('crm_lead', 'new');
        $this->assertSame('teal', $newTone);
        $this->assertSame('#0D9488', StatusTones::hex($newTone));

        // 4. Safe fallback for unknown domain/status
        $fallback = StatusTones::for('unknown_domain', 'totally_unknown_key');
        $this->assertSame('slate', $fallback);
        $this->assertSame('#64748B', StatusTones::hex($fallback));
    }

    public function test_lead_response_tracking_respects_lookup_counts_as_lead_response_flag(): void
    {
        $admin = $this->admin();
        $service = app(LeadResponseTrackingService::class);

        $lead = Lead::factory()->create([
            'status' => 'new',
            'owner_id' => $admin->id,
            'first_response_at' => null,
            'last_contacted_at' => null,
        ]);

        $this->assertNull($lead->first_response_at);
        $this->assertNull($lead->last_contacted_at);

        // 1. Create a task activity (lookup for 'task' has counts_as_lead_response = false)
        $taskActivity = Activity::factory()->create([
            'type' => ActivityType::Task,
            'subject' => 'Internal prep task',
            'status' => ActivityStatus::Open,
            'related_type' => CrmEntityType::Lead,
            'related_id' => $lead->id,
            'owner_id' => $admin->id,
        ]);

        $service->recordFromActivity($taskActivity, $admin);

        $lead->refresh();
        $this->assertNull($lead->first_response_at, 'Task must not count as human first response');

        // 2. Create a call activity (lookup for 'call' has counts_as_lead_response = true)
        $callActivity = Activity::factory()->create([
            'type' => ActivityType::Call,
            'subject' => 'Discovery Call with Bob',
            'status' => ActivityStatus::Completed,
            'related_type' => CrmEntityType::Lead,
            'related_id' => $lead->id,
            'owner_id' => $admin->id,
            'outcome' => 'Spoke with prospect, interested in enterprise plan.',
            'duration_minutes' => 25,
            'location' => 'Zoom',
        ]);

        $service->recordFromActivity($callActivity, $admin);

        $lead->refresh();
        $this->assertNotNull($lead->first_response_at, 'Call must record first human response');
        $this->assertNotNull($lead->last_contacted_at);
        $this->assertSame('call', $lead->first_response_channel);
        $this->assertSame($admin->id, $lead->first_response_by);
    }

    public function test_activity_creation_persists_outcome_duration_minutes_and_location(): void
    {
        $admin = $this->admin();

        $activity = Activity::factory()->create([
            'type' => ActivityType::Meeting,
            'subject' => 'Product Demo',
            'status' => ActivityStatus::Completed,
            'outcome' => 'Client approved proposal, moving forward with contract.',
            'duration_minutes' => 45,
            'location' => 'HQ Conference Room B',
            'owner_id' => $admin->id,
        ]);

        $this->assertSame('Client approved proposal, moving forward with contract.', $activity->outcome);
        $this->assertSame(45, $activity->duration_minutes);
        $this->assertSame('HQ Conference Room B', $activity->location);
    }

    public function test_workflow_status_lifecycle_store_update_toggle_reorder(): void
    {
        $admin = $this->admin();

        // 1. Store a new status on task workflow
        $response = $this->actingAs($admin)->post('/workflow/task/statuses', [
            'key' => 'peer_review',
            'label' => 'Peer Review',
            'color' => 'indigo',
            'is_terminal' => false,
            'is_closed' => false,
            'requires_reason' => true,
            'gates_dependencies' => true,
        ]);

        $response->assertRedirect();

        $status = Status::query()->where('type', 'task')->where('key', 'peer_review')->firstOrFail();
        $this->assertSame('Peer Review', $status->label);
        $this->assertSame('indigo', $status->color);
        $this->assertTrue($status->requires_reason);
        $this->assertTrue($status->gates_dependencies);
        $this->assertTrue($status->is_active);

        // Check helper method
        $this->assertContains('peer_review', Status::reasonRequiredKeys('task'));
        $this->assertContains('peer_review', Status::gatedKeys('task'));

        // 2. Update status flags and color
        $this->actingAs($admin)->patch('/workflow/task/statuses/peer_review', [
            'label' => 'Code & Peer Review',
            'color' => 'cyan',
            'is_terminal' => false,
            'is_closed' => false,
            'requires_reason' => false,
            'gates_dependencies' => true,
        ])->assertRedirect();

        $status->refresh();
        $this->assertSame('Code & Peer Review', $status->label);
        $this->assertSame('cyan', $status->color);
        $this->assertFalse($status->requires_reason);

        // Cache was flushed
        $this->assertNotContains('peer_review', Status::reasonRequiredKeys('task'));

        // 3. Toggle active state
        $this->actingAs($admin)->patch('/workflow/task/statuses/peer_review/toggle')->assertRedirect();
        $status->refresh();
        $this->assertFalse($status->is_active);

        // 4. Reorder statuses
        $allStatuses = Status::query()->where('type', 'task')->orderBy('sort_order')->pluck('key')->all();
        $reversed = array_reverse($allStatuses);

        $this->actingAs($admin)->patch('/workflow/task/statuses/reorder', [
            'keys' => $reversed,
        ])->assertRedirect();

        $firstStatus = Status::query()->where('type', 'task')->where('key', $reversed[0])->firstOrFail();
        $this->assertSame(0, $firstStatus->sort_order);
    }

    public function test_status_closed_keys_and_model_is_closed(): void
    {
        // 1. Task closedKeys
        $closedTaskKeys = Status::closedKeys('task');
        $this->assertContains('completed', $closedTaskKeys);
        $this->assertContains('cancelled', $closedTaskKeys);

        $task = new Task(['status' => 'completed']);
        $this->assertTrue($task->isClosed());

        $openTask = new Task(['status' => 'in_progress']);
        $this->assertFalse($openTask->isClosed());

        // 2. Project closedKeys
        $closedProjectKeys = Status::closedKeys('project');
        $this->assertContains('completed', $closedProjectKeys);
        $this->assertContains('cancelled', $closedProjectKeys);

        $project = new Project(['status' => 'completed']);
        $this->assertTrue($project->isClosed());

        $activeProject = new Project(['status' => 'active']);
        $this->assertFalse($activeProject->isClosed());

        // 3. Ticket closedKeys
        $closedTicketKeys = Status::closedKeys('ticket');
        $this->assertContains('closed', $closedTicketKeys);

        $ticket = new Ticket(['status' => 'closed']);
        $this->assertTrue($ticket->isClosed());
    }

    public function test_organization_create_with_lookup_industry_id_synchronizes_text_column(): void
    {
        $admin = $this->admin();

        $techLookup = Lookup::query()->where('type', 'industries')->where('code', 'technology')->firstOrFail();

        $response = $this->actingAs($admin)->post('/crm/organizations', [
            'name' => 'Acme Technologies',
            'industry_id' => $techLookup->id,
            'email' => 'contact@acme.com',
        ]);

        $response->assertRedirect();

        $org = Organization::query()->where('name', 'Acme Technologies')->firstOrFail();
        $this->assertSame($techLookup->id, $org->industry_id);
        $this->assertSame('Technology', $org->industry);
    }

    public function test_organization_update_with_lookup_industry_id_synchronizes_text_column(): void
    {
        $admin = $this->admin();

        $financeLookup = Lookup::query()->where('type', 'industries')->where('code', 'finance')->firstOrFail();

        $org = Organization::factory()->create([
            'owner_id' => $admin->id,
            'name' => 'Apex Financials',
            'industry' => null,
            'industry_id' => null,
        ]);

        $response = $this->actingAs($admin)->put("/crm/organizations/{$org->id}", [
            'name' => 'Apex Financials Corp',
            'industry_id' => $financeLookup->id,
            'owner_id' => $admin->id,
        ]);

        $response->assertRedirect();

        $org->refresh();
        $this->assertSame($financeLookup->id, $org->industry_id);
        $this->assertSame('Finance', $org->industry);
    }

    public function test_organization_index_passes_configured_industries_from_lookup(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->get('/crm/organizations');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('crm/organizations/index')
            ->has('industries')
            ->where('industries', fn ($industries) => in_array('Technology', $industries->all(), true) && in_array('Finance', $industries->all(), true))
        );
    }

    public function test_nested_crm_module_routes_render_module_lookups(): void
    {
        $admin = $this->admin();

        $routes = [
            '/crm/leads/sources' => 'lead_sources',
            '/crm/leads/statuses' => 'lead_statuses',
            '/crm/organizations/types' => 'organization_types',
            '/crm/organizations/industries' => 'industries',
            '/crm/customers/statuses' => 'customer_account_statuses',
            '/crm/customers/document-categories' => 'document_categories',
            '/crm/opportunities/lost-reasons' => 'closed_lost_reasons',
            '/crm/activities/types' => 'activity_types',
            '/crm/activities/statuses' => 'activity_statuses',
        ];

        foreach ($routes as $url => $expectedType) {
            $response = $this->actingAs($admin)->get($url);
            $response->assertOk();
            $response->assertInertia(fn ($page) => $page
                ->component('settings/lookups/index')
                ->where('type', $expectedType)
                ->has('moduleContext')
                ->where('moduleContext.entity', fn ($e) => ! empty($e))
            );
        }

        // Pipeline stages route
        $stageResponse = $this->actingAs($admin)->get('/crm/opportunities/stages');
        $stageResponse->assertOk();
        $stageResponse->assertInertia(fn ($page) => $page->component('crm/settings/pipeline-stages'));
    }

    public function test_nested_operations_and_hr_routes_render_module_lookups(): void
    {
        $admin = $this->admin();

        $routes = [
            '/tasks/priorities' => 'priorities',
            '/projects/risk-categories' => 'risk_categories',
            '/tickets/priorities' => 'ticket_priorities',
            '/tickets/severities' => 'ticket_severities',
            '/weekly-plans/commitment-statuses' => 'commitment_statuses',
            '/attendance/statuses' => 'attendance_statuses',
        ];

        foreach ($routes as $url => $expectedType) {
            $response = $this->actingAs($admin)->get($url);
            $response->assertOk();
            $response->assertInertia(fn ($page) => $page
                ->component('settings/lookups/index')
                ->where('type', $expectedType)
                ->has('moduleContext')
                ->where('moduleContext.module', fn ($m) => in_array($m, ['operations', 'hr'], true))
            );
        }
    }

    public function test_customer_nested_sub_page_routes_render_customer_show_with_active_section(): void
    {
        $admin = $this->admin();
        $customer = Customer::factory()->create(['owner_id' => $admin->id]);

        $sections = ['overview', 'commercial', 'documents', 'tickets'];

        foreach ($sections as $section) {
            $url = $section === 'overview'
                ? "/crm/customers/{$customer->id}"
                : "/crm/customers/{$customer->id}/{$section}";

            $response = $this->actingAs($admin)->get($url);
            $response->assertOk();
            $response->assertInertia(fn ($page) => $page
                ->component('crm/customers/show')
                ->where('section', $section)
                ->where('customer.id', $customer->id)
            );
        }
    }

    public function test_project_nested_sub_page_routes_render_project_show_with_active_section(): void
    {
        $admin = $this->admin();
        $project = Project::factory()->create(['owner_user_id' => $admin->id]);

        $sections = ['tasks', 'plan', 'tickets', 'weekly-plans', 'meetings', 'risks', 'files', 'activity'];

        foreach ($sections as $section) {
            $response = $this->actingAs($admin)->get("/projects/{$project->id}/{$section}");
            $response->assertOk();
            $response->assertInertia(fn ($page) => $page
                ->component('projects/show')
                ->where('section', $section)
                ->where('project.id', $project->id)
            );
        }
    }
}
