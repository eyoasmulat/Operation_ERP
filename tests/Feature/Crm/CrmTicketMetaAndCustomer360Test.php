<?php

namespace Tests\Feature\Crm;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Crm\CrmTicketService;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class CrmTicketMetaAndCustomer360Test extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->seed(LookupSeeder::class);

        TicketType::query()->firstOrCreate(
            ['code' => 'customer_support'],
            ['name' => 'Customer support', 'kind' => 'request', 'is_active' => true]
        );
    }

    private function crmUser(): User
    {
        return $this->userWithPermissions([
            'tickets.view',
            'tickets.create',
            'tickets.update',
            'tickets.change_status',
            'crm_customers.view',
            'crm_customers.update',
            'crm_contacts.view',
            'crm_organizations.view',
        ]);
    }

    private function createCustomer(): Customer
    {
        return Customer::factory()->create();
    }

    public function test_host_tickets_table_is_bridged_via_crm_ticket_meta_table(): void
    {
        $this->assertTrue(Schema::hasTable('tickets'));
        $this->assertTrue(Schema::hasTable('crm_ticket_meta'));

        // Host table columns must exist (including canonical SLA fields)
        $this->assertTrue(Schema::hasColumns('tickets', [
            'id', 'ticket_number', 'customer_id', 'project_id', 'task_id',
            'owner_user_id', 'target_resolution_on', 'resolved_at', 'closed_at',
            'first_responded_at', 'first_response_due_at', 'resolution_due_at',
            'sla_paused_at', 'sla_paused_seconds', 'sla_warning_at', 'sla_warning_alerted_at',
        ]));

        // CRM-owned meta columns must exist (SLA columns consolidated onto tickets)
        $this->assertTrue(Schema::hasColumns('crm_ticket_meta', [
            'id', 'ticket_id', 'contact_id', 'lead_id', 'opportunity_id', 'channel',
        ]));
        $this->assertFalse(Schema::hasColumn('crm_ticket_meta', 'first_response_at'));
        $this->assertFalse(Schema::hasColumn('crm_ticket_meta', 'sla_response_due_at'));
    }

    public function test_crm_ticket_service_creates_host_ticket_and_crm_meta_bridge(): void
    {
        $user = $this->crmUser();
        $customer = $this->createCustomer();
        $contact = Contact::factory()->create([
            'organization_id' => $customer->organization_id,
        ]);

        /** @var CrmTicketService $service */
        $service = app(CrmTicketService::class);

        $ticket = $service->create([
            'title' => 'Critical API Downtime',
            'description' => 'Our production API endpoints are returning 500.',
            'customer_id' => $customer->id,
            'contact_id' => $contact->id,
            'priority' => 'critical',
            'severity' => 'critical',
            'channel' => 'portal',
        ], $user);

        $this->assertInstanceOf(Ticket::class, $ticket);
        $this->assertEquals('Critical API Downtime', $ticket->title);
        $this->assertEquals($customer->id, $ticket->customer_id);

        $this->assertDatabaseHas('crm_ticket_meta', [
            'ticket_id' => $ticket->id,
            'contact_id' => $contact->id,
            'channel' => 'portal',
        ]);

        $this->assertNotNull($ticket->crmMeta);
        $this->assertEquals('portal', $ticket->crmMeta->channel);
        $this->assertNotNull($ticket->crmMeta->sla_response_due_at);
        $this->assertNull($ticket->crmMeta->first_response_at);
        $this->assertEquals('pending', $ticket->crmMeta->slaStatus());

        // Check that CRM activity was recorded
        $this->assertDatabaseHas('activities', [
            'related_type' => 'customer',
            'related_id' => $customer->id,
        ]);
    }

    public function test_recording_first_response_updates_crm_meta(): void
    {
        $user = $this->crmUser();
        $customer = $this->createCustomer();

        /** @var CrmTicketService $service */
        $service = app(CrmTicketService::class);

        $ticket = $service->create([
            'title' => 'Billing inquiry',
            'customer_id' => $customer->id,
            'priority' => 'medium',
            'channel' => 'email',
        ], $user);

        $this->assertNull($ticket->crmMeta->first_response_at);

        $meta = $service->recordFirstResponse($ticket, now(), $user);

        $this->assertNotNull($meta->first_response_at);
        $this->assertEquals('responded', $meta->slaStatus());
    }

    public function test_crm_ticket_controller_endpoints(): void
    {
        $user = $this->crmUser();
        $customer = $this->createCustomer();

        /** @var CrmTicketService $service */
        $service = app(CrmTicketService::class);

        $ticket = $service->create([
            'title' => 'Login issue',
            'customer_id' => $customer->id,
            'priority' => 'high',
            'channel' => 'phone',
        ], $user);

        // 1. Index page
        $this->actingAs($user)
            ->get('/crm/tickets')
            ->assertOk();

        // 2. Create page
        $this->actingAs($user)
            ->get('/crm/tickets/create?customer_id='.$customer->id)
            ->assertOk();

        // 3. Show page
        $this->actingAs($user)
            ->get('/crm/tickets/'.$ticket->id)
            ->assertOk();

        // 4. Record first response endpoint
        $this->actingAs($user)
            ->post("/crm/tickets/{$ticket->id}/first-response")
            ->assertRedirect();

        $this->assertNotNull($ticket->fresh()->crmMeta->first_response_at);

        // 5. Add comment
        $this->actingAs($user)
            ->post("/crm/tickets/{$ticket->id}/comments", [
                'body' => 'Investigating server logs now.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('ticket_comments', [
            'ticket_id' => $ticket->id,
            'body' => 'Investigating server logs now.',
        ]);
    }

    public function test_customer_360_loads_crm_tickets_with_meta(): void
    {
        $user = $this->crmUser();
        $customer = $this->createCustomer();

        /** @var CrmTicketService $service */
        $service = app(CrmTicketService::class);

        $service->create([
            'title' => 'Customer 360 Ticket Verification',
            'customer_id' => $customer->id,
            'priority' => 'high',
            'channel' => 'chat',
        ], $user);

        $response = $this->actingAs($user)
            ->get("/crm/customers/{$customer->id}/tickets")
            ->assertOk();

        $response->assertInertia(fn ($page) => $page
            ->component('crm/customers/show')
            ->has('customer.tickets', 1)
            ->where('customer.tickets.0.title', 'Customer 360 Ticket Verification')
            ->has('customer.tickets.0.crm_meta')
            ->where('customer.tickets.0.crm_meta.channel', 'chat')
        );
    }
}
