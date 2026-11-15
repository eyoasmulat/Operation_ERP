<?php

namespace Tests\Feature\Crm;

use App\Authorization\DataScope;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use Database\Seeders\CrmReferenceSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class CrmTicketAndLeadAuthScopeTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(LookupSeeder::class);
        $this->seed(CrmReferenceSeeder::class);
        $this->syncPermissions();
    }

    public function test_show_gate_authorizes_ticket_view(): void
    {
        $foreignUser = User::factory()->create();
        $customer = Customer::factory()->create();

        $ticket = Ticket::factory()->create([
            'customer_id' => $customer->id,
            'owner_user_id' => $foreignUser->id,
            'reporter_user_id' => $foreignUser->id,
            'created_by' => $foreignUser->id,
        ]);

        $ownUser = $this->userWithPermissions(['tickets.view'], DataScope::Own);
        $this->actingAs($ownUser)->get("/crm/tickets/{$ticket->id}")->assertForbidden();

        $ownerUser = $this->userWithPermissions(['tickets.view'], DataScope::Own);
        $myTicket = Ticket::factory()->create([
            'customer_id' => $customer->id,
            'owner_user_id' => $ownerUser->id,
            'reporter_user_id' => $ownerUser->id,
            'created_by' => $ownerUser->id,
        ]);
        $this->actingAs($ownerUser)->get("/crm/tickets/{$myTicket->id}")->assertOk();

        $allUser = $this->userWithPermissions(['tickets.view'], DataScope::All);
        $this->actingAs($allUser)->get("/crm/tickets/{$ticket->id}")->assertOk();
    }

    public function test_crm_ticket_edit_and_update_routes_are_not_found(): void
    {
        $this->assertFalse(Route::has('crm.tickets.edit'));
        $this->assertFalse(Route::has('crm.tickets.update'));

        $user = $this->userWithPermissions(['tickets.view'], DataScope::All);
        $ticket = Ticket::factory()->create([
            'customer_id' => Customer::factory()->create()->id,
        ]);

        $this->actingAs($user)->get("/crm/tickets/{$ticket->id}/edit")->assertNotFound();
        $this->actingAs($user)->put("/crm/tickets/{$ticket->id}", ['title' => 'Updated'])->assertStatus(405);
    }

    public function test_crm_tickets_datatable_is_scoped_by_user_reach(): void
    {
        $customer = Customer::factory()->create();
        $ownUser = $this->userWithPermissions(['tickets.view'], DataScope::Own);
        $foreignUser = User::factory()->create();

        Ticket::factory()->create([
            'customer_id' => $customer->id,
            'owner_user_id' => $ownUser->id,
            'reporter_user_id' => $ownUser->id,
            'title' => 'My Owned Ticket',
        ]);

        Ticket::factory()->create([
            'customer_id' => $customer->id,
            'owner_user_id' => $foreignUser->id,
            'reporter_user_id' => $foreignUser->id,
            'title' => 'Foreign Ticket',
        ]);

        $ownResponse = $this->actingAs($ownUser)->getJson(route('crm.tickets.data'));
        $ownResponse->assertOk();
        $this->assertCount(1, $ownResponse->json('data'));
        $this->assertStringContainsString('My Owned Ticket', $ownResponse->json('data.0.ticket_number'));

        $allUser = $this->userWithPermissions(['tickets.view'], DataScope::All);
        $allResponse = $this->actingAs($allUser)->getJson(route('crm.tickets.data'));
        $allResponse->assertOk();
        $this->assertCount(2, $allResponse->json('data'));
    }

    public function test_crm_comment_and_status_endpoints_mirror_the_can_payload_scopes(): void
    {
        $customer = Customer::factory()->create();
        $owner = User::factory()->create();
        $ticket = Ticket::factory()->create([
            'customer_id' => $customer->id,
            'owner_user_id' => $owner->id,
            'reporter_user_id' => $owner->id,
            'created_by' => $owner->id,
            'first_responded_at' => now(),
        ]);

        // A view-only user (no update permission) may comment: the endpoint mirrors can.comment.
        $viewer = $this->userWithPermissions(['tickets.view'], DataScope::All);
        $this->actingAs($viewer)
            ->post("/crm/tickets/{$ticket->id}/comments", ['body' => 'We are investigating.'])
            ->assertRedirect();
        $this->assertSame(1, $ticket->comments()->count());

        // An Own-scoped user cannot comment on a ticket they do not own.
        $ownScopeUser = $this->userWithPermissions(['tickets.view', 'tickets.update', 'tickets.change_status'], DataScope::Own);
        $this->actingAs($ownScopeUser)
            ->post("/crm/tickets/{$ticket->id}/comments", ['body' => 'Should be rejected.'])
            ->assertForbidden();
        $this->assertSame(1, $ticket->comments()->count());

        // Nor change its status — the endpoint uses the scoped changeStatus policy, not the
        // coarse permission check it previously relied on.
        $this->actingAs($ownScopeUser)
            ->patch("/crm/tickets/{$ticket->id}/status", ['status' => 'in_progress'])
            ->assertForbidden();
        $this->assertSame('new', $ticket->fresh()->status);
    }

    public function test_crm_ticket_index_payload_exposes_can_create_for_the_new_ticket_button(): void
    {
        $viewer = $this->userWithPermissions(['tickets.view', 'crm_customers.view'], DataScope::All);
        $this->actingAs($viewer)->get('/crm/tickets')->assertOk()->assertInertia(
            fn (Assert $page) => $page->component('crm/tickets/index')->where('can.create', false)
        );

        $agent = $this->userWithPermissions(['tickets.view', 'tickets.create'], DataScope::All);
        $this->actingAs($agent)->get('/crm/tickets')->assertOk()->assertInertia(
            fn (Assert $page) => $page->component('crm/tickets/index')->where('can.create', true)
        );
    }

    public function test_crm_only_user_can_view_customer_ticket_without_internal_comments(): void
    {
        $customer = Customer::factory()->create();
        $ticket = Ticket::factory()->create([
            'customer_id' => $customer->id,
        ]);

        $author = User::factory()->create();

        TicketComment::query()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $author->id,
            'body' => 'Public message for customer',
            'visibility' => 'public',
        ]);

        TicketComment::query()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $author->id,
            'body' => 'Internal sensitive staff note',
            'visibility' => 'internal',
        ]);

        // CRM-only viewer (has crm_customers.view, no tickets.view)
        $crmViewer = $this->userWithPermissions(['crm_customers.view'], DataScope::All);

        $response = $this->actingAs($crmViewer)->get("/crm/tickets/{$ticket->id}");
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('crm/tickets/show')
            ->where('ticket.id', $ticket->id)
            ->has('ticket.comments', 1)
            ->where('ticket.comments.0.body', 'Public message for customer')
        );

        // Quick view endpoint also filters internal comments
        $quickRes = $this->actingAs($crmViewer)->getJson("/tickets/{$ticket->id}/quick");
        $quickRes->assertOk();
        $this->assertCount(1, $quickRes->json('ticket.comments'));
        $this->assertSame('Public message for customer', $quickRes->json('ticket.comments.0.body'));

        // Staff with tickets.view sees both comments
        $staffUser = $this->userWithPermissions(['tickets.view'], DataScope::All);
        $staffResponse = $this->actingAs($staffUser)->get("/crm/tickets/{$ticket->id}");
        $staffResponse->assertOk();
        $staffResponse->assertInertia(fn (Assert $page) => $page
            ->component('crm/tickets/show')
            ->has('ticket.comments', 2)
        );
    }

    public function test_assignment_workbench_rejects_plain_lead_viewers_and_admits_managers(): void
    {
        $viewOnlyUser = $this->userWithPermissions(['crm_leads.view'], DataScope::All);

        $this->actingAs($viewOnlyUser)->get(route('crm.leads.assignment.index'))->assertForbidden();
        $this->actingAs($viewOnlyUser)->getJson(route('crm.leads.assignment.agents.data'))->assertForbidden();
        $this->actingAs($viewOnlyUser)->get(route('crm.leads.assignment.agents.export'))->assertForbidden();

        $manageUser = $this->userWithPermissions(['crm_leads.manage'], DataScope::All);

        $this->actingAs($manageUser)->get(route('crm.leads.assignment.index'))->assertOk();
        $this->actingAs($manageUser)->getJson(route('crm.leads.assignment.agents.data'))->assertOk();
        $this->actingAs($manageUser)->get(route('crm.leads.assignment.agents.export'))->assertOk();
    }

    public function test_assignment_export_download_requires_management_permissions(): void
    {
        $viewOnlyUser = $this->userWithPermissions(['crm_leads.view'], DataScope::All);

        $this->actingAs($viewOnlyUser)->get(route('crm.leads.assignment.agents.export.download', ['filename' => 'fake.csv']))->assertForbidden();
        $this->actingAs($viewOnlyUser)->get(route('crm.leads.assignment.unassigned.export.download', ['filename' => 'fake.csv']))->assertForbidden();
        $this->actingAs($viewOnlyUser)->get(route('crm.leads.assignment.history.export.download', ['filename' => 'fake.csv']))->assertForbidden();

        $manageUser = $this->userWithPermissions(['crm_leads.manage'], DataScope::All);
        // Nonexistent file should return 404 for authorized user, not 403
        $this->actingAs($manageUser)->get(route('crm.leads.assignment.agents.export.download', ['filename' => 'fake.csv']))->assertNotFound();
    }

    public function test_scoped_aggregate_counts_on_nurture_and_assignment_pages(): void
    {
        $source = LeadSource::query()->firstOrCreate(['name' => 'Website'], ['is_active' => true]);
        $scopedUser = $this->userWithPermissions(['crm_leads.view'], DataScope::Own);
        $foreignUser = User::factory()->create();

        Lead::factory()->create([
            'owner_id' => $scopedUser->id,
            'assigned_to_id' => $scopedUser->id,
            'source_id' => $source->id,
            'status' => 'unqualified',
            'numerical_score' => 75,
            'last_contacted_at' => now(),
        ]);

        Lead::factory()->create([
            'owner_id' => $foreignUser->id,
            'assigned_to_id' => $foreignUser->id,
            'source_id' => $source->id,
            'status' => 'unqualified',
            'numerical_score' => 80,
            'last_contacted_at' => now(),
        ]);

        $response = $this->actingAs($scopedUser)->get(route('crm.leads.nurture'));
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('crm/leads/nurture')
            ->where('stats.0.value', '1')
            ->where('stats.1.value', '1')
            ->where('stats.2.value', '1')
        );

        $scopedManager = $this->userWithPermissions(['crm_leads.manage', 'crm_leads.view'], DataScope::Own);

        Lead::factory()->create([
            'owner_id' => $scopedManager->id,
            'assigned_to_id' => null,
            'source_id' => $source->id,
            'status' => 'new',
        ]);

        Lead::factory()->create([
            'owner_id' => $foreignUser->id,
            'assigned_to_id' => null,
            'source_id' => $source->id,
            'status' => 'new',
        ]);

        $assignResponse = $this->actingAs($scopedManager)->get(route('crm.leads.assignment.index'));
        $assignResponse->assertOk();
        $assignResponse->assertInertia(fn (Assert $page) => $page
            ->component('crm/leads/assignment')
            ->where('stats.unassigned_count', 1)
        );
    }
}
