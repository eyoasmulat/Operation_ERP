<?php

namespace Tests\Feature\Tickets;

use App\Authorization\DataScope;
use App\Models\CrmTicketMeta;
use App\Models\Organization;
use App\Models\OrganizationalUnit;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketCategory;
use App\Models\TicketEscalationLog;
use App\Models\TicketEscalationRule;
use App\Models\TicketFieldDefinition;
use App\Models\TicketSlaPolicy;
use App\Models\TicketType;
use App\Services\Tickets\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class TicketPhase1CoreEngineTest extends TestCase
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

    public function test_phase1_defaults_seed_section_8_1_types_categories_fields_and_sla_policies(): void
    {
        $this->assertDatabaseHas('ticket_types', ['code' => 'TECH_PROBLEM']);
        $this->assertDatabaseHas('ticket_types', ['code' => 'CHG_REQ']);
        $this->assertDatabaseHas('ticket_types', ['code' => 'PROC_IMP']);
        $this->assertDatabaseHas('ticket_types', ['code' => 'CLIENT_ISSUE']);

        $this->assertSame(0, TicketCategory::query()->count());

        foreach (['territory', 'route', 'outlet_name', 'outlet_code', 'mobile'] as $fieldKey) {
            $definition = TicketFieldDefinition::query()->where('key', $fieldKey)->first();
            $this->assertNotNull($definition, "Expected seeded field definition [{$fieldKey}].");
            $this->assertFalse($definition->is_required);
        }

        $this->assertGreaterThanOrEqual(4, TicketSlaPolicy::query()->where('is_active', true)->count());
    }

    public function test_ticket_creation_syncs_categories_multiple_assignees_and_dynamic_field_values_and_grants_assignee_access(): void
    {
        $creator = $this->userWithPermissions(['tickets.view', 'tickets.create'], DataScope::All);
        $assigneeOne = $this->userWithPermissions(['tickets.view'], DataScope::Own);
        $assigneeTwo = $this->userWithPermissions(['tickets.view'], DataScope::Own);
        $outsider = $this->userWithPermissions(['tickets.view'], DataScope::Own);

        $outletSupport = TicketCategory::query()->create([
            'code' => 'REFRIG_MAINT',
            'name' => 'Refrigerator Maintenance',
            'scope' => 'all',
            'color' => 'blue',
        ]);
        $territoryField = TicketFieldDefinition::query()->where('key', 'territory')->firstOrFail();
        $outletNameField = TicketFieldDefinition::query()->where('key', 'outlet_name')->firstOrFail();

        $ticket = app(TicketService::class)->create([
            'ticket_type_id' => $this->opsIssueType->id,
            'title' => 'POS printer offline at outlet',
            'description' => 'Receipt printer stopped responding.',
            'organizational_unit_id' => $this->unit->id,
            'priority' => 'high',
            'severity' => 'major',
            'ticket_category_id' => $outletSupport->id,
            'assignee_ids' => [$assigneeOne->id, $assigneeTwo->id],
            'field_values' => [
                $territoryField->id => 'North Zone',
                $outletNameField->id => 'Al-Noor Mart',
            ],
        ], $creator);

        $this->assertSame($outletSupport->id, $ticket->ticket_category_id);
        $this->assertEqualsCanonicalizing(
            [$assigneeOne->id, $assigneeTwo->id],
            $ticket->assignees()->pluck('users.id')->all()
        );
        $this->assertSame('North Zone', $ticket->fieldValues()->where('ticket_field_definition_id', $territoryField->id)->first()?->value_text);
        $this->assertSame('Al-Noor Mart', $ticket->fieldValues()->where('ticket_field_definition_id', $outletNameField->id)->first()?->value_text);

        $this->assertTrue(Gate::forUser($assigneeOne)->allows('view', $ticket));
        $this->assertTrue(Gate::forUser($assigneeTwo)->allows('view', $ticket));
        $this->assertFalse(Gate::forUser($outsider)->allows('view', $ticket));

        $this->assertTrue(Ticket::visibleTo($assigneeOne)->whereKey($ticket->id)->exists());
        $this->assertTrue(Ticket::visibleTo($assigneeTwo)->whereKey($ticket->id)->exists());
        $this->assertFalse(Ticket::visibleTo($outsider)->whereKey($ticket->id)->exists());
    }

    public function test_category_specific_sla_policy_overrides_priority_default(): void
    {
        $creator = $this->userWithPermissions(['tickets.view', 'tickets.create'], DataScope::All);
        $category = TicketCategory::query()->create([
            'code' => 'PROJ_DEFECT',
            'name' => 'Project Defect',
            'scope' => 'all',
            'color' => 'red',
        ]);

        TicketSlaPolicy::query()->create([
            'name' => 'Project Defect Medium Fast Track',
            'ticket_category_id' => $category->id,
            'priority' => 'medium',
            'response_hours' => 2,
            'resolution_hours' => 12,
            'is_active' => true,
        ]);

        $ticketWithCategory = app(TicketService::class)->create([
            'ticket_type_id' => $this->opsIssueType->id,
            'title' => 'Defect with custom SLA',
            'priority' => 'medium',
            'severity' => 'moderate',
            'ticket_category_id' => $category->id,
        ], $creator);

        $ticketWithoutCategory = app(TicketService::class)->create([
            'ticket_type_id' => $this->opsIssueType->id,
            'title' => 'Medium ticket with default SLA',
            'priority' => 'medium',
            'severity' => 'moderate',
        ], $creator);

        $this->assertNotNull($ticketWithCategory->first_response_due_at);
        $this->assertNotNull($ticketWithCategory->resolution_due_at);
        $this->assertSame(
            2,
            (int) round($ticketWithCategory->created_at->diffInHours($ticketWithCategory->first_response_due_at))
        );
        $this->assertSame(
            12,
            (int) round($ticketWithCategory->created_at->diffInHours($ticketWithCategory->resolution_due_at))
        );

        $this->assertSame(
            8,
            (int) round($ticketWithoutCategory->created_at->diffInHours($ticketWithoutCategory->first_response_due_at))
        );
        $this->assertSame(
            72,
            (int) round($ticketWithoutCategory->created_at->diffInHours($ticketWithoutCategory->resolution_due_at))
        );
    }

    public function test_attachments_enforce_5mb_limit_and_support_store_and_delete(): void
    {
        Storage::fake('local');

        $creator = $this->userWithPermissions(['tickets.view', 'tickets.create', 'tickets.update'], DataScope::All);
        $ticket = app(TicketService::class)->create([
            'ticket_type_id' => $this->opsIssueType->id,
            'title' => 'Attachment test ticket',
            'priority' => 'low',
            'severity' => 'minor',
        ], $creator);

        $validFile = UploadedFile::fake()->create('evidence.pdf', 1024, 'application/pdf');
        $attachment = app(TicketService::class)->storeAttachment($ticket, $validFile, $creator, TicketAttachment::KIND_EVIDENCE);

        $this->assertDatabaseHas('ticket_attachments', [
            'id' => $attachment->id,
            'ticket_id' => $ticket->id,
            'kind' => TicketAttachment::KIND_EVIDENCE,
            'original_name' => 'evidence.pdf',
        ]);
        Storage::disk('local')->assertExists($attachment->path);

        $oversizedFile = UploadedFile::fake()->create('too-big.zip', 5121, 'application/zip');
        try {
            app(TicketService::class)->storeAttachment($ticket, $oversizedFile, $creator);
            $this->fail('Expected ValidationException for file exceeding 5MB.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('attachment', $e->errors());
        }

        $deletedPath = $attachment->path;
        app(TicketService::class)->deleteAttachment($attachment, $creator);
        $this->assertDatabaseMissing('ticket_attachments', ['id' => $attachment->id]);
        Storage::disk('local')->assertMissing($deletedPath);
    }

    public function test_escalation_service_triggers_once_for_critical_and_overdue_tickets(): void
    {
        $creator = $this->userWithPermissions(['tickets.view', 'tickets.create'], DataScope::All);
        $escalatee = $this->userWithPermissions(['tickets.view'], DataScope::All);

        $criticalRule = TicketEscalationRule::query()->create([
            'name' => 'Notify user on critical ticket',
            'trigger_type' => TicketEscalationRule::TRIGGER_CRITICAL_CREATED,
            'delay_minutes' => 0,
            'notify_target' => TicketEscalationRule::TARGET_SPECIFIC_USER,
            'notify_user_id' => $escalatee->id,
            'is_active' => true,
        ]);

        $responseOverdueRule = TicketEscalationRule::query()->create([
            'name' => 'Notify owner on response overdue',
            'trigger_type' => TicketEscalationRule::TRIGGER_RESPONSE_OVERDUE,
            'delay_minutes' => 0,
            'notify_target' => TicketEscalationRule::TARGET_OWNER,
            'is_active' => true,
        ]);

        $criticalTicket = app(TicketService::class)->create([
            'ticket_type_id' => $this->opsIssueType->id,
            'title' => 'Critical outage',
            'priority' => 'critical',
            'severity' => 'critical',
            'owner_id' => $creator->id,
        ], $creator);

        $this->assertSame(
            1,
            TicketEscalationLog::query()
                ->where('ticket_id', $criticalTicket->id)
                ->where('ticket_escalation_rule_id', $criticalRule->id)
                ->count()
        );

        // Simulate overdue first response and run checkSlaBreaches twice to prove idempotency.
        $criticalTicket->forceFill([
            'first_response_due_at' => now()->subHours(2),
            'resolution_due_at' => now()->addHours(10),
        ])->saveQuietly();

        app(TicketService::class)->checkSlaBreaches();
        app(TicketService::class)->checkSlaBreaches();

        $this->assertSame(
            1,
            TicketEscalationLog::query()
                ->where('ticket_id', $criticalTicket->id)
                ->where('ticket_escalation_rule_id', $responseOverdueRule->id)
                ->count()
        );
    }

    public function test_crm_ticket_meta_supports_organization_association(): void
    {
        $creator = $this->userWithPermissions(['tickets.view', 'tickets.create'], DataScope::All);
        $organization = Organization::factory()->create();

        $ticket = app(TicketService::class)->create([
            'ticket_type_id' => $this->opsIssueType->id,
            'title' => 'Organization level CRM ticket',
            'priority' => 'medium',
            'severity' => 'moderate',
        ], $creator);

        $meta = CrmTicketMeta::query()->create([
            'ticket_id' => $ticket->id,
            'organization_id' => $organization->id,
            'channel' => 'portal',
        ]);

        $this->assertSame($organization->id, $meta->organization?->id);
        $this->assertDatabaseHas('crm_ticket_meta', [
            'ticket_id' => $ticket->id,
            'organization_id' => $organization->id,
        ]);
    }
}
