<?php

namespace Tests\Feature\Tickets;

use App\Authorization\DataScope;
use App\Models\AuditLog;
use App\Models\CrmTicketMeta;
use App\Models\OrganizationalUnit;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketCategory;
use App\Models\TicketEscalationLog;
use App\Models\TicketEscalationRule;
use App\Models\TicketFieldDefinition;
use App\Models\TicketSlaPolicy;
use App\Models\TicketType;
use App\Services\Audit\AuditTrail;
use App\Services\Crm\CrmTicketService;
use App\Services\Notifications\OperationalNotifier;
use App\Services\Tickets\TicketEscalationService;
use App\Services\Tickets\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery;
use RuntimeException;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class TicketReviewFixesTest extends TestCase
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

    public function test_attachment_files_are_removed_when_ticket_creation_rolls_back(): void
    {
        Storage::fake('local');
        $actor = $this->userWithPermissions(['tickets.view', 'tickets.create'], DataScope::All);

        $audit = Mockery::mock(AuditTrail::class);
        $audit->shouldReceive('record')->andReturnUsing(function (string $event): void {
            if ($event === 'ticket.created') {
                throw new RuntimeException('audit failed');
            }
        });
        $this->app->instance(AuditTrail::class, $audit);

        try {
            app(TicketService::class)->create([
                'ticket_type_id' => $this->opsIssueType->id,
                'title' => 'Rolled back ticket',
                'priority' => 'high',
                'severity' => 'high',
                'organizational_unit_id' => $this->unit->id,
                'attachments' => [UploadedFile::fake()->create('photo.jpg', 20, 'image/jpeg')],
            ], $actor);
            $this->fail('Expected ticket creation to fail.');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame(0, Ticket::query()->count());
        $this->assertSame(0, TicketAttachment::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_sla_resolution_uses_category_policy_over_default_for_single_category(): void
    {
        $category = TicketCategory::query()->create(['code' => 'REFRIG_MAINT', 'name' => 'Refrigerator Maintenance', 'scope' => 'all']);

        TicketSlaPolicy::query()->create(['name' => 'Fast', 'priority' => 'high', 'ticket_category_id' => $category->id, 'response_hours' => 2, 'resolution_hours' => 8]);

        [$response, $resolution] = app(TicketService::class)->resolveSlaHours('high', $category->id);

        $this->assertSame(2, $response);
        $this->assertSame(8, $resolution);

        [$defaultResponse, $defaultResolution] = app(TicketService::class)->resolveSlaHours('high', null);

        $this->assertSame(4, $defaultResponse);
        $this->assertSame(24, $defaultResolution);
    }

    public function test_duplicate_default_sla_policy_is_rejected_by_settings_endpoint(): void
    {
        $manager = $this->userWithPermissions(['tickets.view', 'tickets.manage_types'], DataScope::All);
        TicketSlaPolicy::query()->whereNull('ticket_category_id')->where('priority', 'high')->delete();
        TicketSlaPolicy::query()->create(['name' => 'Default high', 'priority' => 'high', 'response_hours' => 4, 'resolution_hours' => 24]);

        $this->actingAs($manager)->post('/tickets/settings/sla-policies', [
            'name' => 'Another default high',
            'priority' => 'high',
            'response_hours' => 1,
            'resolution_hours' => 2,
        ])->assertSessionHasErrors('priority');

        $this->assertSame(1, TicketSlaPolicy::query()->whereNull('ticket_category_id')->where('priority', 'high')->count());
    }

    public function test_escalation_claim_is_released_when_notification_fails_so_it_can_retry(): void
    {
        $actor = $this->userWithPermissions(['tickets.view', 'tickets.create'], DataScope::All);
        $ticket = app(TicketService::class)->create([
            'ticket_type_id' => $this->opsIssueType->id,
            'title' => 'Critical outage',
            'priority' => 'critical',
            'severity' => 'critical',
            'organizational_unit_id' => $this->unit->id,
        ], $actor);

        TicketEscalationLog::query()->delete();
        TicketEscalationRule::query()->delete();
        $rule = TicketEscalationRule::query()->create([
            'name' => 'Notify owner',
            'trigger_type' => TicketEscalationRule::TRIGGER_CRITICAL_CREATED,
            'delay_minutes' => 0,
            'notify_target' => TicketEscalationRule::TARGET_OWNER,
            'is_active' => true,
        ]);

        $failing = Mockery::mock(OperationalNotifier::class);
        $failing->shouldReceive('ticketEscalated')->once()->andThrow(new RuntimeException('mail down'));
        $service = new TicketEscalationService($failing, app(AuditTrail::class));

        $this->assertSame(0, $service->evaluateCritical($ticket->fresh()));
        $this->assertSame(0, TicketEscalationLog::query()->where('ticket_escalation_rule_id', $rule->id)->count());

        $working = Mockery::mock(OperationalNotifier::class);
        $working->shouldReceive('ticketEscalated')->once();
        $service = new TicketEscalationService($working, app(AuditTrail::class));

        $this->assertSame(1, $service->evaluateCritical($ticket->fresh()));
        $this->assertSame(1, TicketEscalationLog::query()->where('ticket_escalation_rule_id', $rule->id)->count());
    }

    private function createTicket(array $extra = [])
    {
        $actor = $this->userWithPermissions(['tickets.view', 'tickets.create', 'tickets.update'], DataScope::All);

        return [app(TicketService::class)->create([
            'ticket_type_id' => $this->opsIssueType->id,
            'title' => 'Fixture ticket',
            'priority' => 'high',
            'severity' => 'high',
            'organizational_unit_id' => $this->unit->id,
            ...$extra,
        ], $actor), $actor];
    }

    public function test_field_values_enforce_required_types_options_and_unknown_fields(): void
    {
        $amount = TicketFieldDefinition::query()->create(['name' => 'Amount', 'key' => 'amount', 'field_type' => 'number', 'is_required' => true]);
        TicketFieldDefinition::query()->create(['name' => 'Grade', 'key' => 'grade', 'field_type' => 'select', 'options' => ['A', 'B']]);

        $service = app(TicketService::class);

        try {
            $service->assertFieldValues(['grade' => 'Z', 'nope' => 'x']);
            $this->fail('Expected validation errors.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey("field_values.{$amount->id}", $e->errors());
            $this->assertArrayHasKey('field_values.grade', $e->errors());
            $this->assertArrayHasKey('field_values.nope', $e->errors());
        }

        try {
            $service->assertFieldValues([$amount->id => 'abc']);
            $this->fail('Expected a numeric error.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey("field_values.{$amount->id}", $e->errors());
        }

        $service->assertFieldValues([$amount->id => '12.5', 'grade' => 'A']);
        $this->addToAssertionCount(1);
    }

    public function test_updating_assignees_keeps_existing_rows_audits_the_change_and_notifies_only_new_assignees(): void
    {
        $existing = $this->userWithPermissions(['tickets.view']);
        $added = $this->userWithPermissions(['tickets.view']);

        $notifier = Mockery::mock(OperationalNotifier::class)->shouldIgnoreMissing();
        $notifier->shouldReceive('isCriticalTicket')->andReturn(false);
        $notifier->shouldReceive('ticketAssigneesAdded')->once()->withArgs(
            fn ($ticket, array $users) => collect($users)->pluck('id')->all() === [$added->id]
        );
        $this->app->instance(OperationalNotifier::class, $notifier);

        [$ticket, $actor] = $this->createTicket(['assignee_ids' => [$existing->id]]);
        $originalAssignedAt = $ticket->assignees()->where('users.id', $existing->id)->first()->pivot->assigned_at;

        $this->travel(5)->minutes();
        app(TicketService::class)->update($ticket->fresh(), ['assignee_ids' => [$existing->id, $added->id]], $actor);

        $rows = $ticket->assignees()->get();
        $this->assertEqualsCanonicalizing([$existing->id, $added->id], $rows->pluck('id')->all());
        $this->assertEquals($originalAssignedAt, $rows->firstWhere('id', $existing->id)->pivot->assigned_at);
        $this->assertTrue(AuditLog::query()->where('event', 'ticket.assignees_changed')->exists());
    }

    public function test_attachment_with_disallowed_extension_or_unknown_kind_is_rejected(): void
    {
        Storage::fake('local');
        [$ticket, $actor] = $this->createTicket();
        $service = app(TicketService::class);

        try {
            $service->storeAttachment($ticket, UploadedFile::fake()->create('run.php', 5), $actor);
            $this->fail('Expected extension rejection.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('attachment', $e->errors());
        }

        try {
            $service->storeAttachment($ticket, UploadedFile::fake()->create('a.pdf', 5, 'application/pdf'), $actor, 'bogus');
            $this->fail('Expected kind rejection.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('kind', $e->errors());
        }

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_updating_ticket_prohibits_attachments_and_stores_no_files(): void
    {
        Storage::fake('local');
        [$ticket, $actor] = $this->createTicket();

        $this->actingAs($actor)
            ->putJson("/tickets/{$ticket->id}", [
                'ticket_type_id' => $this->opsIssueType->id,
                'title' => 'Updated title with prohibited attachment',
                'priority' => 'high',
                'severity' => 'high',
                'organizational_unit_id' => $this->unit->id,
                'attachments' => [
                    UploadedFile::fake()->create('extra.pdf', 32, 'application/pdf'),
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['attachments']);

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_crm_ticket_creation_rollback_removes_files_and_suppresses_side_effect_notifications(): void
    {
        Storage::fake('local');
        $actor = $this->userWithPermissions([
            'tickets.view',
            'tickets.create',
            'tickets.assign',
            'crm_customers.view',
            'crm_customers.update',
        ], DataScope::All);

        $notifier = Mockery::mock(OperationalNotifier::class);
        $notifier->shouldReceive('isCriticalTicket')->andReturn(true);
        $notifier->shouldNotReceive('ticketCritical');
        $notifier->shouldNotReceive('ticketAssigned');
        $notifier->shouldNotReceive('ticketAssigneesAdded');
        $notifier->shouldNotReceive('ticketEscalated');
        $this->app->instance(OperationalNotifier::class, $notifier);

        CrmTicketMeta::creating(function (): void {
            throw new RuntimeException('CRM meta write failed');
        });

        try {
            app(CrmTicketService::class)->create([
                'ticket_type_id' => $this->opsIssueType->id,
                'title' => 'CRM rollback test',
                'priority' => 'critical',
                'severity' => 'critical',
                'organizational_unit_id' => $this->unit->id,
                'attachments' => [
                    UploadedFile::fake()->create('crm-rollback.jpg', 24, 'image/jpeg'),
                ],
            ], $actor);
            $this->fail('Expected CRM ticket creation to fail.');
        } catch (RuntimeException) {
            // expected
        } finally {
            CrmTicketMeta::flushEventListeners();
        }

        $this->assertSame(0, Ticket::query()->count());
        $this->assertSame(0, TicketAttachment::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_user_without_assign_permission_cannot_create_ticket_with_assignees(): void
    {
        $creator = $this->userWithPermissions(['tickets.view', 'tickets.create'], DataScope::All);
        $assignee = $this->userWithPermissions(['tickets.view'], DataScope::Own);

        $this->actingAs($creator)
            ->post('/tickets', [
                'ticket_type_id' => $this->opsIssueType->id,
                'title' => 'Unauthorized assignee on create',
                'priority' => 'medium',
                'severity' => 'medium',
                'organizational_unit_id' => $this->unit->id,
                'assignee_ids' => [$assignee->id],
            ])
            ->assertForbidden();

        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_authorized_user_can_delete_ticket_and_cleans_up_files_and_writes_audit(): void
    {
        Storage::fake('local');
        $admin = $this->userWithPermissions(['tickets.view', 'tickets.create', 'tickets.update'], DataScope::All);

        $ticket = app(TicketService::class)->create([
            'ticket_type_id' => $this->opsIssueType->id,
            'title' => 'To be deleted',
            'priority' => 'low',
            'severity' => 'low',
            'organizational_unit_id' => $this->unit->id,
            'attachments' => [
                UploadedFile::fake()->create('delete-me.pdf', 50, 'application/pdf'),
            ],
        ], $admin);

        $this->assertCount(1, Storage::disk('local')->allFiles());

        $this->actingAs($admin)
            ->delete("/tickets/{$ticket->id}")
            ->assertRedirect('/tickets');

        $this->assertDatabaseMissing('tickets', ['id' => $ticket->id]);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertTrue(AuditLog::query()->where('event', 'ticket.deleted')->where('subject_id', $ticket->id)->exists());
    }

    public function test_unauthorized_user_cannot_delete_ticket(): void
    {
        $admin = $this->userWithPermissions(['tickets.view', 'tickets.create', 'tickets.update'], DataScope::All);
        $viewer = $this->userWithPermissions(['tickets.view'], DataScope::Own);

        $ticket = app(TicketService::class)->create([
            'ticket_type_id' => $this->opsIssueType->id,
            'title' => 'Protected ticket',
            'priority' => 'low',
            'severity' => 'low',
            'organizational_unit_id' => $this->unit->id,
        ], $admin);

        $this->actingAs($viewer)
            ->delete("/tickets/{$ticket->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('tickets', ['id' => $ticket->id]);
    }
}
