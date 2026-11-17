<?php

namespace Tests\Feature\Tickets;

use App\Authorization\DataScope;
use App\Models\OrganizationalUnit;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketCategory;
use App\Models\TicketFieldDefinition;
use App\Models\TicketType;
use App\Services\Tickets\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class TicketPhase2UiAndSettingsTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private OrganizationalUnit $unit;

    private TicketType $opsIssueType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->unit = OrganizationalUnit::factory()->create();
        $this->opsIssueType = TicketType::query()->where('code', 'OPS_ISSUE')->firstOrFail();
    }

    public function test_tickets_index_and_data_endpoint_support_phase2_filters_and_quick_view_action(): void
    {
        $admin = $this->userWithPermissions(['tickets.view', 'tickets.create'], DataScope::All);
        $assignee = $this->userWithPermissions(['tickets.view'], DataScope::Own);

        $category = TicketCategory::query()->create([
            'code' => 'REFRIG_MAINT',
            'name' => 'Refrigerator Maintenance',
            'scope' => 'all',
            'color' => 'blue',
        ]);
        $territory = TicketFieldDefinition::query()->where('key', 'territory')->firstOrFail();

        $matching = app(TicketService::class)->create([
            'ticket_type_id' => $this->opsIssueType->id,
            'title' => 'Cooler fan noisy',
            'priority' => 'high',
            'severity' => 'major',
            'organizational_unit_id' => $this->unit->id,
            'ticket_category_id' => $category->id,
            'assignee_ids' => [$assignee->id],
            'field_values' => [$territory->id => 'East Zone'],
        ], $admin);

        app(TicketService::class)->create([
            'ticket_type_id' => $this->opsIssueType->id,
            'title' => 'Other ticket',
            'priority' => 'low',
            'severity' => 'minor',
            'organizational_unit_id' => $this->unit->id,
        ], $admin);

        $this->actingAs($admin)
            ->get('/tickets')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tickets/index')
                ->has('categories')
                ->has('fieldDefinitions')
                ->has('users'));

        $response = $this->actingAs($admin)->getJson('/tickets/data?'.http_build_query([
            'category' => $category->id,
            'assignee' => $assignee->id,
            'field_filters' => [$territory->id => 'East'],
        ]));

        $response->assertOk();
        $rows = $response->json('data');
        $this->assertCount(1, $rows);
        $this->assertSame($matching->ticket_number, $rows[0]['ticket_number']);
        $this->assertStringContainsString('data-action="quick-view"', $rows[0]['actions']);
    }

    public function test_page_ticket_creation_stores_categories_assignees_dynamic_fields_and_attachments(): void
    {
        Storage::fake('local');

        $creator = $this->userWithPermissions(['tickets.view', 'tickets.create', 'tickets.assign'], DataScope::All);
        $assignee = $this->userWithPermissions(['tickets.view'], DataScope::Own);
        $category = TicketCategory::query()->create([
            'code' => 'CLEANING',
            'name' => 'Cleaning',
            'scope' => 'all',
            'color' => 'emerald',
        ]);
        $outletField = TicketFieldDefinition::query()->where('key', 'outlet_name')->firstOrFail();

        $this->actingAs($creator)
            ->post('/tickets', [
                'ticket_type_id' => $this->opsIssueType->id,
                'title' => 'Line cleaning requested',
                'priority' => 'medium',
                'severity' => 'medium',
                'organizational_unit_id' => $this->unit->id,
                'ticket_category_id' => $category->id,
                'assignee_ids' => [$assignee->id],
                'field_values' => [$outletField->id => 'Sunset Cafe'],
                'attachments' => [
                    UploadedFile::fake()->create('photo.pdf', 500, 'application/pdf'),
                ],
            ])
            ->assertSessionHasNoErrors();

        $ticket = Ticket::query()->where('title', 'Line cleaning requested')->firstOrFail();
        $this->assertSame($category->id, $ticket->ticket_category_id);
        $this->assertTrue($ticket->assignees()->where('users.id', $assignee->id)->exists());
        $this->assertSame('Sunset Cafe', $ticket->fieldValues()->where('ticket_field_definition_id', $outletField->id)->first()?->value_text);
        $this->assertSame(1, $ticket->attachments()->count());
    }

    public function test_quick_view_and_attachment_endpoints_work_for_authorized_users(): void
    {
        Storage::fake('local');

        $user = $this->userWithPermissions(['tickets.view', 'tickets.create', 'tickets.update'], DataScope::All);
        $ticket = app(TicketService::class)->create([
            'ticket_type_id' => $this->opsIssueType->id,
            'title' => 'Quick view target',
            'priority' => 'medium',
            'severity' => 'moderate',
            'organizational_unit_id' => $this->unit->id,
        ], $user);

        $this->actingAs($user)
            ->post("/tickets/{$ticket->id}/attachments", [
                'attachment' => UploadedFile::fake()->create('log.txt', 100, 'text/plain'),
                'kind' => TicketAttachment::KIND_EVIDENCE,
            ])
            ->assertRedirect();

        $attachment = $ticket->attachments()->firstOrFail();

        $this->actingAs($user)
            ->getJson("/tickets/{$ticket->id}/quick")
            ->assertOk()
            ->assertJsonPath('ticket.ticket_number', $ticket->ticket_number)
            ->assertJsonCount(1, 'ticket.attachments');

        $this->actingAs($user)
            ->get("/tickets/{$ticket->id}/attachments/{$attachment->id}")
            ->assertOk();

        $this->actingAs($user)
            ->delete("/tickets/{$ticket->id}/attachments/{$attachment->id}")
            ->assertRedirect();

        $this->assertDatabaseMissing('ticket_attachments', ['id' => $attachment->id]);
    }

    public function test_ticket_settings_requires_permission_and_manages_categories_fields_sla_and_escalations(): void
    {
        $viewer = $this->userWithPermissions(['tickets.view'], DataScope::All);
        $manager = $this->userWithPermissions(['tickets.view', 'tickets.manage_types'], DataScope::All);

        $this->actingAs($viewer)->get('/tickets/settings')->assertForbidden();

        $this->actingAs($manager)
            ->get('/tickets/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tickets/settings/index'));

        $this->actingAs($manager)
            ->post('/tickets/settings/categories', [
                'code' => 'HARDWARE',
                'name' => 'Hardware Issue',
                'color' => 'red',
            ])
            ->assertRedirect();

        $category = TicketCategory::query()->where('code', 'HARDWARE')->firstOrFail();

        $this->actingAs($manager)
            ->post('/tickets/settings/fields', [
                'key' => 'serial_number',
                'name' => 'Serial Number',
                'field_type' => 'text',
                'is_filterable' => true,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('ticket_field_definitions', ['key' => 'serial_number', 'is_filterable' => true]);

        $this->actingAs($manager)
            ->post('/tickets/settings/sla-policies', [
                'name' => 'Hardware High SLA',
                'ticket_category_id' => $category->id,
                'priority' => 'high',
                'response_hours' => 1,
                'resolution_hours' => 8,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('ticket_sla_policies', ['name' => 'Hardware High SLA', 'resolution_hours' => 8]);

        $this->actingAs($manager)
            ->post('/tickets/settings/escalation-rules', [
                'name' => 'Critical Hardware Alert',
                'trigger_type' => 'critical_created',
                'delay_minutes' => 0,
                'ticket_category_id' => $category->id,
                'notify_target' => 'owner',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('ticket_escalation_rules', ['name' => 'Critical Hardware Alert']);

        // Duplicate category code returns validation error on code
        $this->actingAs($manager)
            ->post('/tickets/settings/categories', [
                'code' => 'HARDWARE',
                'name' => 'Duplicate Hardware Code',
                'color' => 'blue',
            ])
            ->assertSessionHasErrors(['code']);
    }

    public function test_ticket_categories_priorities_severities_and_statuses_pages_work_dynamically(): void
    {
        $manager = $this->userWithPermissions(['tickets.view', 'tickets.create', 'tickets.manage_types', 'workflow.view'], DataScope::All);

        $this->actingAs($manager)
            ->get('/tickets/categories')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tickets/categories/index')->has('categories'));

        $this->actingAs($manager)
            ->get('/tickets/priorities')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('settings/lookups/index'));

        $this->actingAs($manager)
            ->get('/tickets/severities')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('settings/lookups/index'));

        $this->actingAs($manager)
            ->get('/tickets/statuses')
            ->assertRedirect('/workflow/ticket');

        // Add a dynamic priority via LookupController and verify TicketRequest accepts it
        $this->actingAs($manager)
            ->post('/settings/lookups/ticket_priorities', [
                'code' => 'urgent',
                'name' => 'Urgent',
                'color' => 'rose',
            ])
            ->assertRedirect();

        $this->actingAs($manager)
            ->post('/tickets', [
                'ticket_type_id' => $this->opsIssueType->id,
                'title' => 'Dynamic priority ticket',
                'priority' => 'urgent',
                'severity' => 'high',
                'organizational_unit_id' => $this->unit->id,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('tickets', ['title' => 'Dynamic priority ticket', 'priority' => 'urgent']);
    }

    public function test_tickets_data_supports_per_column_searching(): void
    {
        $admin = $this->userWithPermissions(['tickets.view'], DataScope::All);
        $userA = $this->userWithPermissions(['tickets.view'], DataScope::Own);
        $userA->update(['name' => 'John Reporter']);

        $userB = $this->userWithPermissions(['tickets.view'], DataScope::Own);
        $userB->update(['name' => 'Sarah Assignee']);

        $category = TicketCategory::query()->create([
            'code' => 'NETWORK',
            'name' => 'Network Issue',
            'scope' => 'all',
            'color' => 'indigo',
        ]);

        $ticket1 = app(TicketService::class)->create([
            'ticket_type_id' => $this->opsIssueType->id,
            'title' => 'Router reboot needed',
            'priority' => 'high',
            'severity' => 'major',
            'organizational_unit_id' => $this->unit->id,
            'ticket_category_id' => $category->id,
            'reporter_user_id' => $userA->id,
            'owner_user_id' => $userB->id,
        ], $admin);

        $ticket2 = app(TicketService::class)->create([
            'ticket_type_id' => $this->opsIssueType->id,
            'title' => 'Printer ink depleted',
            'priority' => 'low',
            'severity' => 'minor',
            'organizational_unit_id' => $this->unit->id,
        ], $admin);

        // 1. Column search by ticket_number
        $res = $this->actingAs($admin)->getJson('/tickets/data?'.http_build_query([
            'columns' => [
                0 => [
                    'data' => 'ticket_number',
                    'name' => 'ticket_number',
                    'searchable' => 'true',
                    'search' => ['value' => $ticket1->ticket_number, 'regex' => 'false'],
                ],
            ],
        ]))->assertOk();

        $this->assertCount(1, $res->json('data'));
        $this->assertSame($ticket1->ticket_number, $res->json('data.0.ticket_number'));

        // 2. Column search by reporter
        $res2 = $this->actingAs($admin)->getJson('/tickets/data?'.http_build_query([
            'columns' => [
                3 => [
                    'data' => 'reporter',
                    'name' => 'reporter',
                    'searchable' => 'true',
                    'search' => ['value' => 'John', 'regex' => 'false'],
                ],
            ],
        ]))->assertOk();

        $this->assertCount(1, $res2->json('data'));
        $this->assertSame($ticket1->ticket_number, $res2->json('data.0.ticket_number'));

        // 3. Column search by category
        $res3 = $this->actingAs($admin)->getJson('/tickets/data?'.http_build_query([
            'columns' => [
                7 => [
                    'data' => 'category',
                    'name' => 'category',
                    'searchable' => 'true',
                    'search' => ['value' => 'Network', 'regex' => 'false'],
                ],
            ],
        ]))->assertOk();

        $this->assertCount(1, $res3->json('data'));
        $this->assertSame($ticket1->ticket_number, $res3->json('data.0.ticket_number'));
    }
}
