<?php

namespace Tests\Feature\Crm;

use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\IdSequence;
use App\Models\Lead;
use App\Models\Lookup;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Crm\ActivityService;
use App\Services\Crm\FollowUpService;
use Database\Seeders\CrmReferenceSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\CreatesCrmUsers;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ActivityCreationTest extends TestCase
{
    use CreatesCrmUsers;
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private User $owner;

    private Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(CrmReferenceSeeder::class);

        $this->owner = $this->crmUser();
        $this->lead = Lead::factory()->create(['owner_id' => $this->owner->id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'type' => 'call',
            'subject' => 'Called about pricing',
            'body' => 'Discussed the available tiers.',
            'related_type' => 'lead',
            'related_id' => $this->lead->id,
            'idempotency_key' => 'key-'.fake()->unique()->uuid(),
        ], $overrides);
    }

    public function test_valid_payload_creates_one_activity_and_redirects_to_show(): void
    {
        $response = $this->actingAs($this->owner)
            ->post(route('crm.activities.store'), $this->payload());

        $activity = Activity::query()->sole();

        $response->assertRedirect(route('crm.activities.show', $activity));
        $response->assertSessionHas('success', 'Activity created.');
        $this->assertSame('Called about pricing', $activity->subject);
        $this->assertSame($this->lead->id, $activity->related_id);
        $this->assertTrue(AuditLog::query()->where('event', 'activity.created')->exists());
    }

    public function test_call_outcome_duration_and_location_are_stored(): void
    {
        $this->actingAs($this->owner)
            ->post(route('crm.activities.store'), $this->payload([
                'outcome' => 'connected',
                'duration_minutes' => 25,
                'location' => 'Head office',
            ]))
            ->assertRedirect();

        $activity = Activity::query()->sole();

        $this->assertSame('connected', $activity->outcome);
        $this->assertSame(25, (int) $activity->duration_minutes);
        $this->assertSame('Head office', $activity->location);
    }

    public function test_replaying_an_idempotency_key_with_a_different_outcome_is_rejected(): void
    {
        $payload = $this->payload(['outcome' => 'connected']);

        $this->actingAs($this->owner)->post(route('crm.activities.store'), $payload)->assertRedirect();

        $this->actingAs($this->owner)
            ->post(route('crm.activities.store'), [...$payload, 'outcome' => 'no_answer'])
            ->assertSessionHasErrors('idempotency_key');

        $this->assertSame(1, Activity::query()->count());
    }

    public function test_owner_defaults_to_actor_and_participant_ids_are_synced(): void
    {
        $participant = User::factory()->create();

        $this->actingAs($this->owner)
            ->post(route('crm.activities.store'), $this->payload(['participant_ids' => [$participant->id]]))
            ->assertRedirect();

        $activity = Activity::query()->sole();
        $this->assertSame($this->owner->id, $activity->owner_id);
        $this->assertTrue($activity->participants->contains($participant));
    }

    public function test_repeated_identical_submission_creates_one_activity_and_reports_it(): void
    {
        $payload = $this->payload();

        $first = $this->actingAs($this->owner)->post(route('crm.activities.store'), $payload);
        $activity = Activity::query()->sole();
        $first->assertRedirect(route('crm.activities.show', $activity));
        $first->assertSessionHas('success', 'Activity created.');

        $second = $this->actingAs($this->owner)->post(route('crm.activities.store'), $payload);

        $second->assertRedirect(route('crm.activities.show', $activity));
        $second->assertSessionHas('success', 'This activity already exists.');
        $this->assertSame(1, Activity::withTrashed()->count());
    }

    public function test_unique_index_blocks_a_second_row_with_the_same_idempotency_key(): void
    {
        Activity::factory()->create(['idempotency_key' => 'race-key']);

        $this->expectException(UniqueConstraintViolationException::class);

        Activity::factory()->create(['idempotency_key' => 'race-key']);
    }

    public function test_resubmission_after_soft_deletion_returns_a_validation_error(): void
    {
        $payload = $this->payload();

        $this->actingAs($this->owner)->post(route('crm.activities.store'), $payload)->assertRedirect();
        Activity::query()->sole()->delete();

        $this->actingAs($this->owner)
            ->post(route('crm.activities.store'), $payload)
            ->assertSessionHasErrors('idempotency_key');

        $this->assertSame(0, Activity::query()->count());
        $this->assertSame(1, Activity::withTrashed()->count());
    }

    public function test_similar_content_with_a_new_idempotency_key_creates_a_separate_activity(): void
    {
        $this->actingAs($this->owner)
            ->post(route('crm.activities.store'), $this->payload())
            ->assertRedirect();

        $this->actingAs($this->owner)
            ->post(route('crm.activities.store'), $this->payload())
            ->assertRedirect();

        $this->assertSame(2, Activity::query()->count());
    }

    public function test_missing_idempotency_key_is_rejected_by_validation(): void
    {
        $payload = $this->payload();
        unset($payload['idempotency_key']);

        $this->actingAs($this->owner)
            ->post(route('crm.activities.store'), $payload)
            ->assertSessionHasErrors('idempotency_key');

        $this->assertSame(0, Activity::query()->count());
    }

    public function test_nonexistent_related_record_is_rejected_without_creating_anything(): void
    {
        $this->actingAs($this->owner)
            ->post(route('crm.activities.store'), $this->payload(['related_id' => $this->lead->id + 100000]))
            ->assertSessionHasErrors('related_id');

        $this->assertSame(0, Activity::query()->count());
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->post(route('crm.activities.store'), $this->payload())
            ->assertRedirect(route('login'));

        $this->assertSame(0, Activity::query()->count());
    }

    public function test_user_without_create_permission_is_forbidden(): void
    {
        $user = $this->userWithPermissions(['crm_activities.view']);

        $this->actingAs($user)
            ->post(route('crm.activities.store'), $this->payload())
            ->assertForbidden();

        $this->assertSame(0, Activity::query()->count());
    }

    /**
     * The audit write is the last step of the creation transaction: when it fails, the
     * activity, its participants and every audit row must be rolled back together.
     */
    public function test_failed_audit_write_rolls_back_the_created_activity(): void
    {
        $this->app->instance(AuditTrail::class, new class implements AuditTrail
        {
            public function record(string $action, Model $subject, ?array $before, ?array $after, ?string $reason, ?User $actor): void
            {
                throw new RuntimeException('audit write failed');
            }
        });

        $auditsBefore = AuditLog::query()->count();
        $failed = false;

        try {
            app(ActivityService::class)->create($this->payload(), $this->owner);
        } catch (RuntimeException $exception) {
            $failed = true;
            $this->assertSame('audit write failed', $exception->getMessage());
        }

        $this->assertTrue($failed, 'Expected the injected audit write to fail.');
        $this->assertSame(0, Activity::withTrashed()->count());
        $this->assertSame(0, DB::table('activity_participants')->count());
        $this->assertSame($auditsBefore, AuditLog::query()->count());
    }

    public function test_follow_up_rule_schedules_only_one_activity_for_the_same_trigger(): void
    {
        $service = app(FollowUpService::class);

        $service->scheduleFor($this->lead, 'created', $this->owner);
        $service->scheduleFor($this->lead, 'created', $this->owner);

        $this->assertSame(1, Activity::query()->count());
    }

    public function test_replay_writes_no_duplicate_participant_or_audit_rows(): void
    {
        $participant = User::factory()->create();
        $payload = $this->payload(['participant_ids' => [$participant->id]]);

        $first = $this->actingAs($this->owner)->post(route('crm.activities.store'), $payload);
        $activity = Activity::query()->sole();

        $participants = DB::table('activity_participants')->count();
        $audits = AuditLog::query()->count();

        $second = $this->actingAs($this->owner)->post(route('crm.activities.store'), $payload);

        $second->assertRedirect(route('crm.activities.show', $activity));
        $this->assertSame(1, Activity::withTrashed()->count());
        $this->assertSame($participants, DB::table('activity_participants')->count());
        $this->assertSame($audits, AuditLog::query()->count());
    }

    public function test_same_key_with_a_different_subject_is_rejected(): void
    {
        $payload = $this->payload();
        $this->actingAs($this->owner)->post(route('crm.activities.store'), $payload)->assertRedirect();

        $conflicting = $this->actingAs($this->owner)
            ->post(route('crm.activities.store'), array_merge($payload, ['subject' => 'Different subject']));

        $conflicting->assertSessionHasErrors('idempotency_key');
        $this->assertSame(
            'This idempotency key was already used for an activity with different data.',
            session('errors')->first('idempotency_key'),
        );

        $this->assertSame(1, Activity::query()->count());
        $this->assertNotSame('Different subject', Activity::query()->sole()->subject);
    }

    public function test_same_key_pointing_at_a_different_related_record_is_rejected(): void
    {
        $other = Lead::factory()->create(['owner_id' => $this->owner->id]);
        $payload = $this->payload();
        $this->actingAs($this->owner)->post(route('crm.activities.store'), $payload)->assertRedirect();

        $conflicting = $this->actingAs($this->owner)
            ->post(route('crm.activities.store'), array_merge($payload, ['related_id' => $other->id]));

        $conflicting->assertSessionHasErrors('idempotency_key');
        $this->assertSame(1, Activity::query()->count());
        $this->assertSame($this->lead->id, Activity::query()->sole()->related_id);
    }

    public function test_user_without_view_access_cannot_resolve_another_users_key(): void
    {
        $victim = $this->crmUser();
        $payload = $this->payload();

        $this->actingAs($victim)->post(route('crm.activities.store'), $payload)->assertRedirect();
        $activity = Activity::query()->sole();

        $attacker = $this->userWithPermissions(['crm_activities.create']);
        $response = $this->actingAs($attacker)
            ->post(route('crm.activities.store'), $payload);

        $response->assertSessionHasErrors('idempotency_key');
        $this->assertSame(
            'This idempotency key has already been used.',
            session('errors')->first('idempotency_key'),
        );
        $response->assertSessionMissing('success');

        $this->assertSame(1, Activity::query()->count());
        $this->assertNotSame(route('crm.activities.show', $activity), $response->headers->get('Location'));
    }

    /**
     * An unrelated unique violation (the number sequence was rewound, so the insert collides on
     * activities.number with a fresh key) must surface as the original exception, not be read
     * as an idempotency conflict.
     */
    public function test_unrelated_unique_constraint_violation_is_not_treated_as_a_replay(): void
    {
        app(ActivityService::class)->create($this->payload(), $this->owner);

        IdSequence::query()->where('key', 'crm_activity')->update(['last_number' => 0]);

        $this->expectException(UniqueConstraintViolationException::class);

        app(ActivityService::class)->create($this->payload(), $this->owner);
    }

    public function test_related_record_validation_runs_before_duplicate_resolution(): void
    {
        $payload = $this->payload();
        $this->actingAs($this->owner)->post(route('crm.activities.store'), $payload)->assertRedirect();

        $response = $this->actingAs($this->owner)->post(
            route('crm.activities.store'),
            array_merge($payload, ['related_id' => $this->lead->id + 100000]),
        );

        $response->assertSessionHasErrors('related_id');
        $this->assertSame(
            'The selected record does not exist or is not accessible.',
            session('errors')->first('related_id'),
        );
        $this->assertFalse(session('errors')->has('idempotency_key'));
        $this->assertSame(1, Activity::query()->count());
    }

    /**
     * Simulates the committed winner of a concurrent request: SQLite :memory: runs on a single
     * connection so two live transactions cannot interleave here - the pre-committed row plus the
     * unique index is exactly the state a losing racer observes, and the service must return that
     * row instead of failing or inserting again.
     */
    public function test_committed_concurrent_winner_is_returned_without_creating_a_second_activity(): void
    {
        $key = 'key-'.fake()->uuid();
        $winner = Activity::factory()->create([
            'idempotency_key' => $key,
            'type' => 'call',
            'subject' => 'Called about pricing',
            'body' => 'Discussed the available tiers.',
            'related_type' => 'lead',
            'related_id' => $this->lead->id,
            'owner_id' => $this->owner->id,
        ]);

        $resolved = app(ActivityService::class)
            ->create($this->payload(['idempotency_key' => $key]), $this->owner);

        $this->assertSame($winner->id, $resolved->id);
        $this->assertSame(1, Activity::withTrashed()->count());
    }

    public function test_dynamic_activity_type_can_be_created_and_stored(): void
    {
        Lookup::query()->create([
            'type' => 'activity_types',
            'code' => 'on_site_inspection',
            'name' => 'On-Site Inspection',
            'color' => 'orange',
            'is_active' => true,
            'position' => 15,
        ]);

        $payload = $this->payload([
            'type' => 'on_site_inspection',
            'subject' => 'Safety and infrastructure inspection',
        ]);

        $this->actingAs($this->owner)
            ->post(route('crm.activities.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $activity = Activity::query()->where('subject', 'Safety and infrastructure inspection')->firstOrFail();
        $this->assertSame('on_site_inspection', (string) $activity->type);
        $this->assertSame('on_site_inspection', $activity->getRawOriginal('type'));
    }
}
