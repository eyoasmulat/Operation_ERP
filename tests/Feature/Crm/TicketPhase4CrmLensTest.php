<?php

namespace Tests\Feature\Crm;

use App\Models\Customer;
use App\Models\Organization;
use App\Models\OrganizationalUnit;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketCategory;
use App\Models\TicketType;
use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Crm\CrmTicketService;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class TicketPhase4CrmLensTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private OrganizationalUnit $unit;

    private TicketType $opsIssueType;

    private TicketCategory $refrigCategory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->seed(LookupSeeder::class);

        $this->unit = OrganizationalUnit::factory()->create();
        $this->opsIssueType = TicketType::query()->where('code', 'OPS_ISSUE')->firstOrFail();
        $this->refrigCategory = TicketCategory::query()->create([
            'code' => 'REFRIG_MAINT',
            'name' => 'Refrigerator Maintenance',
            'scope' => 'all',
            'color' => 'blue',
        ]);
    }

    private function crmUser(): User
    {
        $user = $this->userWithPermissions([
            'tickets.view',
            'tickets.create',
            'tickets.update',
            'tickets.change_status',
            'tickets.assign',
            'crm_customers.view',
            'crm_contacts.view',
            'crm_organizations.view',
        ]);
        $user->update(['organizational_unit_id' => $this->unit->id]);

        return $user;
    }

    public function test_crm_tickets_index_exposes_unified_categories_fields_organizations_and_dynamic_lookups(): void
    {
        $user = $this->crmUser();
        Organization::factory()->create(['name' => 'Alpha Cold Chain']);

        $response = $this->actingAs($user)->get('/crm/tickets');

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('crm/tickets/index')
            ->has('categories')
            ->has('organizations')
            ->has('priorities')
            ->has('severities')
        );
    }

    public function test_crm_ticket_store_persists_organization_categories_assignees_and_attachments(): void
    {
        Storage::fake('local');

        $user = $this->crmUser();
        $assignee = $this->userWithPermissions(['tickets.view']);
        $assignee->update(['organizational_unit_id' => $this->unit->id]);
        $organization = Organization::factory()->create(['name' => 'Acme Retail Co']);

        $response = $this->actingAs($user)->post('/crm/tickets', [
            'title' => 'Freezer unit failure at Acme Retail',
            'description' => 'Compressor stopped cooling.',
            'ticket_type_id' => $this->opsIssueType->id,
            'priority' => 'high',
            'severity' => 'high',
            'channel' => 'phone',
            'organization_id' => $organization->id,
            'ticket_category_id' => $this->refrigCategory->id,
            'assignee_ids' => [$assignee->id],
            'attachments' => [
                UploadedFile::fake()->create('freezer-photo.jpg', 64, 'image/jpeg'),
            ],
        ]);

        $response->assertSessionHasNoErrors();
        $ticket = Ticket::query()->where('title', 'Freezer unit failure at Acme Retail')->firstOrFail();

        $response->assertRedirect(route('crm.tickets.show', $ticket));

        $this->assertDatabaseHas('crm_ticket_meta', [
            'ticket_id' => $ticket->id,
            'organization_id' => $organization->id,
            'channel' => 'phone',
        ]);

        $this->assertSame($this->refrigCategory->id, $ticket->ticket_category_id);

        $this->assertDatabaseHas('ticket_assignees', [
            'ticket_id' => $ticket->id,
            'user_id' => $assignee->id,
        ]);

        $attachment = TicketAttachment::query()->where('ticket_id', $ticket->id)->first();
        $this->assertNotNull($attachment);
        Storage::disk('local')->assertExists($attachment->path);
    }

    public function test_crm_tickets_index_hides_directory_props_for_restricted_ticket_viewer(): void
    {
        $restricted = $this->userWithPermissions(['tickets.view']);
        $restricted->update(['organizational_unit_id' => $this->unit->id]);

        $fullUser = $this->crmUser();
        $organization = Organization::factory()->create(['name' => 'Visible To Full User']);
        Customer::factory()->create(['organization_id' => $organization->id]);

        $this->actingAs($restricted)
            ->get('/crm/tickets')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('crm/tickets/index')
                ->where('customers', [])
                ->where('organizations', [])
                ->where('users', [])
            );

        $this->actingAs($fullUser)
            ->get('/crm/tickets')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('crm/tickets/index')
                ->has('customers', 1)
                ->has('organizations', 1)
                ->has('users')
            );
    }

    public function test_crm_ticket_store_infers_organization_from_customer_when_omitted(): void
    {
        $user = $this->crmUser();
        $organization = Organization::factory()->create(['name' => 'Inferred Org']);
        $customer = Customer::factory()->create(['organization_id' => $organization->id]);

        $this->actingAs($user)->post('/crm/tickets', [
            'title' => 'Customer portal issue',
            'ticket_type_id' => $this->opsIssueType->id,
            'priority' => 'medium',
            'severity' => 'low',
            'channel' => 'email',
            'customer_id' => $customer->id,
        ])->assertRedirect();

        $ticket = Ticket::query()->where('title', 'Customer portal issue')->firstOrFail();

        $this->assertDatabaseHas('crm_ticket_meta', [
            'ticket_id' => $ticket->id,
            'organization_id' => $organization->id,
            'channel' => 'email',
        ]);
    }

    public function test_crm_tickets_data_filters_by_category_and_organization_and_includes_quick_view_action(): void
    {
        $user = $this->crmUser();
        $orgA = Organization::factory()->create(['name' => 'Org Alpha']);
        $orgB = Organization::factory()->create(['name' => 'Org Beta']);
        $otherCategory = TicketCategory::query()->create([
            'code' => 'OTHER_CAT',
            'name' => 'Other Category',
            'scope' => 'all',
            'color' => 'slate',
        ]);

        $this->actingAs($user)->post('/crm/tickets', [
            'title' => 'Alpha Refrig Ticket',
            'ticket_type_id' => $this->opsIssueType->id,
            'priority' => 'high',
            'severity' => 'high',
            'channel' => 'portal',
            'organization_id' => $orgA->id,
            'ticket_category_id' => $this->refrigCategory->id,
        ])->assertRedirect();

        $this->actingAs($user)->post('/crm/tickets', [
            'title' => 'Beta Other Ticket',
            'ticket_type_id' => $this->opsIssueType->id,
            'priority' => 'low',
            'severity' => 'low',
            'channel' => 'portal',
            'organization_id' => $orgB->id,
            'ticket_category_id' => $otherCategory->id,
        ])->assertRedirect();

        $response = $this->actingAs($user)->getJson('/crm/tickets/data?category='.$this->refrigCategory->id.'&organization_id='.$orgA->id);

        $response->assertOk();
        $rows = $response->json('data');
        $this->assertCount(1, $rows);
        $this->assertStringContainsString('Alpha Refrig Ticket', $rows[0]['ticket_number']);
        $this->assertStringContainsString('data-action="quick-view"', $rows[0]['actions']);
    }

    public function test_crm_ticket_show_returns_unified_categories_assignees_attachments_and_organization(): void
    {
        Storage::fake('local');

        $user = $this->crmUser();
        $assignee = $this->userWithPermissions(['tickets.view']);
        $assignee->update(['organizational_unit_id' => $this->unit->id]);
        $organization = Organization::factory()->create(['name' => 'Show Test Org']);

        $this->actingAs($user)->post('/crm/tickets', [
            'title' => 'Show Payload Verification',
            'ticket_type_id' => $this->opsIssueType->id,
            'priority' => 'critical',
            'severity' => 'critical',
            'channel' => 'chat',
            'organization_id' => $organization->id,
            'ticket_category_id' => $this->refrigCategory->id,
            'assignee_ids' => [$assignee->id],
            'attachments' => [
                UploadedFile::fake()->create('evidence.pdf', 32, 'application/pdf'),
            ],
        ])->assertRedirect();

        $ticket = Ticket::query()->where('title', 'Show Payload Verification')->firstOrFail();

        $this->actingAs($user)->get(route('crm.tickets.show', $ticket))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('crm/tickets/show')
                ->where('ticket.id', $ticket->id)
                ->where('ticket.crm_meta.organization.id', $organization->id)
                ->where('ticket.crm_meta.organization.name', 'Show Test Org')
                ->where('ticket.category.id', $this->refrigCategory->id)
                ->has('ticket.assignees', 1)
                ->where('ticket.assignees.0.id', $assignee->id)
                ->missing('ticket.field_values')
                ->has('ticket.attachments', 1)
                ->where('ticket.attachments.0.original_name', 'evidence.pdf')
                ->where('can.update', true)
                ->where('can.changeStatus', true)
                ->where('can.comment', true)
            );
    }

    public function test_crm_ticket_store_rejects_field_service_categories_and_ignores_field_values(): void
    {
        $user = $this->crmUser();
        $fieldCategory = TicketCategory::query()->create([
            'code' => 'COOLING_SERVICE',
            'name' => 'Cooling Service',
            'scope' => 'field_service',
            'color' => 'blue',
        ]);

        // Field-service tickets enter through the service desk/BPO surface only.
        $this->actingAs($user)->post('/crm/tickets', [
            'title' => 'Field ticket must not enter via CRM',
            'ticket_type_id' => $this->opsIssueType->id,
            'priority' => 'medium',
            'severity' => 'medium',
            'ticket_category_id' => $fieldCategory->id,
        ])->assertSessionHasErrors('ticket_category_id');

        // Dynamic field values posted directly are stripped by validation and never stored.
        $this->actingAs($user)->post('/crm/tickets', [
            'title' => 'CRM ticket ignores dynamic field values',
            'ticket_type_id' => $this->opsIssueType->id,
            'priority' => 'medium',
            'severity' => 'medium',
            'field_values' => [1 => 'Central Region'],
        ])->assertSessionHasNoErrors();

        $ticket = Ticket::query()->where('title', 'CRM ticket ignores dynamic field values')->firstOrFail();
        $this->assertSame(0, $ticket->fieldValues()->count());
    }

    public function test_crm_tickets_queue_filters_and_internal_notes_vs_public_replies_with_mentions(): void
    {
        Notification::fake();

        $agent = $this->crmUser();
        $reporter = $this->userWithPermissions(['tickets.view']);
        $teammate = $this->userWithPermissions(['tickets.view']);
        $teammate->update(['name' => 'Selam Teammate']);
        $customer = Customer::factory()->create();

        /** @var CrmTicketService $service */
        $service = app(CrmTicketService::class);

        $ticket = $service->create([
            'title' => 'Queue & Comment Visibility Test',
            'ticket_type_id' => $this->opsIssueType->id,
            'priority' => 'high',
            'severity' => 'high',
            'channel' => 'email',
            'customer_id' => $customer->id,
            'reporter_user_id' => $reporter->id,
            'owner_user_id' => $agent->id,
        ], $agent);

        // 1. Internal note by agent must NOT stamp first_responded_at, MUST store mentioned_user_ids and notify teammate
        $this->actingAs($agent)->post("/crm/tickets/{$ticket->id}/comments", [
            'body' => 'Checking logs with @Selam Teammate before replying to customer.',
            'visibility' => 'internal',
        ])->assertRedirect();

        $ticket->refresh();
        $this->assertNull($ticket->first_responded_at);
        $internalComment = $ticket->comments()->first();
        $this->assertNotNull($internalComment);
        $this->assertSame('internal', $internalComment->visibility);
        $this->assertContains($teammate->id, $internalComment->mentioned_user_ids ?? []);
        Notification::assertSentTo($teammate, OperationalAlert::class);

        // 2. Public reply by agent MUST auto-stamp first_responded_at once
        $this->actingAs($agent)->post("/crm/tickets/{$ticket->id}/comments", [
            'body' => 'Hello, we have identified the root cause and are applying a fix.',
            'visibility' => 'public',
        ])->assertRedirect();

        $ticket->refresh();
        $this->assertNotNull($ticket->first_responded_at);
        $firstStamped = $ticket->first_responded_at->toIso8601String();

        // 3. Subsequent manual first-response POST must NOT overwrite first_responded_at
        $this->travel(10)->minutes();
        $this->actingAs($agent)->post("/crm/tickets/{$ticket->id}/first-response")->assertRedirect();
        $this->assertSame($firstStamped, $ticket->fresh()->first_responded_at?->toIso8601String());

        // 4. Queue filter: my_open and waiting_customer
        $myOpenRes = $this->actingAs($agent)->getJson('/crm/tickets/data?queue=my_open')->assertOk();
        $this->assertCount(1, $myOpenRes->json('data'));

        $this->actingAs($agent)->patch("/crm/tickets/{$ticket->id}/status", ['status' => 'in_progress'])->assertRedirect();
        $this->actingAs($agent)->patch("/crm/tickets/{$ticket->id}/status", ['status' => 'waiting_customer'])->assertRedirect();

        $waitingRes = $this->actingAs($agent)->getJson('/crm/tickets/data?queue=waiting_customer')->assertOk();
        $this->assertCount(1, $waitingRes->json('data'));
    }

    public function test_risk_ticket_requires_likelihood_and_impact_on_crm_create(): void
    {
        $user = $this->crmUser();
        $riskType = TicketType::query()->where('code', 'RISK')->firstOrFail();

        $payload = [
            'title' => 'Server room cooling redundancy at risk',
            'description' => 'Cooling redundancy may fail during peak load.',
            'ticket_type_id' => $riskType->id,
            'priority' => 'medium',
            'severity' => 'medium',
        ];

        $this->actingAs($user)
            ->post('/crm/tickets', $payload)
            ->assertSessionHasErrors(['likelihood', 'impact']);

        $this->assertDatabaseCount('tickets', 0);

        $this->actingAs($user)
            ->post('/crm/tickets', [...$payload, 'likelihood' => 'high', 'impact' => 'critical'])
            ->assertRedirect();

        $ticket = Ticket::query()->firstOrFail();
        $this->assertSame('high', $ticket->likelihood);
        $this->assertSame('critical', $ticket->impact);
    }

    public function test_new_ticket_can_transition_directly_to_waiting_customer(): void
    {
        $user = $this->crmUser();

        $this->actingAs($user)->post('/crm/tickets', [
            'title' => 'Awaiting customer screenshots',
            'description' => 'Waiting on the customer to send screenshots.',
            'ticket_type_id' => $this->opsIssueType->id,
            'priority' => 'medium',
            'severity' => 'medium',
        ])->assertRedirect();

        $ticket = Ticket::query()->firstOrFail();
        $this->assertSame('new', $ticket->status);

        $this->actingAs($user)
            ->patch("/crm/tickets/{$ticket->id}/status", ['status' => 'waiting_customer'])
            ->assertRedirect();

        $ticket->refresh();
        $this->assertSame('waiting_customer', $ticket->status);
        $this->assertNotNull($ticket->sla_paused_at);
    }

    public function test_paused_sla_clock_is_excluded_from_at_risk_and_breached_metrics(): void
    {
        Carbon::setTestNow('2026-11-10 10:00:00');

        try {
            $user = $this->crmUser();
            $customer = Customer::factory()->create();

            $ticket = Ticket::factory()->create([
                'customer_id' => $customer->id,
                'owner_user_id' => $user->id,
                'status' => 'triaged',
                'first_responded_at' => null,
                'first_response_due_at' => Carbon::parse('2026-11-10 11:00:00'),
                'resolution_due_at' => Carbon::parse('2026-11-11 10:00:00'),
                'sla_breached' => false,
                'sla_status' => 'within_sla',
            ]);

            // Pause the clock (triaged -> waiting_customer does not stamp a first response).
            $this->actingAs($user)
                ->patch("/crm/tickets/{$ticket->id}/status", ['status' => 'waiting_customer'])
                ->assertRedirect();

            $ticket->refresh();
            $this->assertNotNull($ticket->sla_paused_at);
            $this->assertNull($ticket->first_responded_at);

            $service = app(CrmTicketService::class);

            // One hour past the response due date a paused ticket must not count as breached
            // or at risk: the SLA clock is frozen. It is still factually awaiting response.
            Carbon::setTestNow('2026-11-10 11:30:00');
            $this->assertSame(0, $service->metrics($user)['sla_breached']);
            $this->assertSame(0, $service->metrics($user)['sla_at_risk']);
            $this->assertSame(0, $service->query(['sla_status' => 'breached'], $user)->count());
            $this->assertSame(0, $service->query(['sla_status' => 'at_risk'], $user)->count());
            $this->assertSame(1, $service->metrics($user)['pending_first_response']);

            // Resuming restarts the clock: the response deadline (extended by the pause) is
            // inside the at-risk window again, proving the exclusion came from the pause.
            $this->actingAs($user)
                ->patch("/crm/tickets/{$ticket->id}/status", ['status' => 'in_progress'])
                ->assertRedirect();

            $this->assertNull($ticket->fresh()->sla_paused_at);
            $this->assertSame(1, $service->metrics($user)['sla_at_risk']);
            $this->assertSame(1, $service->query(['sla_status' => 'at_risk'], $user)->count());
        } finally {
            Carbon::setTestNow();
        }
    }
}
