<?php

namespace Tests\Feature\Crm;

use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Enums\ResponseChannel;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\User;
use App\Services\Crm\ActivityService;
use App\Services\Crm\FollowUpService;
use Database\Seeders\CrmReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadFirstResponseTest extends TestCase
{
    use RefreshDatabase;

    private Lead $lead;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->lead = Lead::factory()->create(['owner_id' => $this->owner->id]);
    }

    private function log(Lead $lead, User $actor, ActivityType $type = ActivityType::Call): Activity
    {
        return app(ActivityService::class)->create([
            'type' => $type,
            'subject' => 'Spoke with the lead',
            'related_type' => CrmEntityType::Lead,
            'related_id' => $lead->id,
            'idempotency_key' => 'key-'.fake()->unique()->uuid(),
        ], $actor);
    }

    public function test_call_activity_created_on_a_lead_records_first_response_and_last_contact(): void
    {
        $this->log($this->lead, $this->owner);

        $lead = $this->lead->fresh();
        $this->assertNotNull($lead->first_response_at);
        $this->assertSame('call', $lead->first_response_channel);
        $this->assertSame($this->owner->id, $lead->first_response_by);
        $this->assertNotNull($lead->last_contacted_at);
        $this->assertSame('call', $lead->last_contacted_channel);
    }

    public function test_first_response_is_written_once_while_last_contact_keeps_moving(): void
    {
        $other = User::factory()->create();

        $this->log($this->lead, $this->owner, ActivityType::Call);
        $captured = $this->lead->fresh();

        $this->log($this->lead, $other, ActivityType::Meeting);
        $after = $this->lead->fresh();

        $this->assertSame(
            $captured->first_response_at?->toDateTimeString(),
            $after->first_response_at?->toDateTimeString(),
        );
        $this->assertSame('call', $after->first_response_channel);
        $this->assertSame($this->owner->id, $after->first_response_by);

        $this->assertSame('meeting', $after->last_contacted_channel);
        $this->assertNotNull($after->last_contacted_at);
    }

    public function test_task_and_follow_up_activities_do_not_qualify_as_responses(): void
    {
        $this->log($this->lead, $this->owner, ActivityType::Task);
        $this->log($this->lead, $this->owner, ActivityType::FollowUp);

        $lead = $this->lead->fresh();
        $this->assertNull($lead->first_response_at);
        $this->assertNull($lead->first_response_channel);
        $this->assertNull($lead->first_response_by);
        $this->assertNull($lead->last_contacted_at);
        $this->assertNull($lead->last_contacted_channel);
    }

    public function test_automated_follow_up_scheduling_never_records_a_response(): void
    {
        $this->seed(CrmReferenceSeeder::class);

        app(FollowUpService::class)->scheduleFor($this->lead, 'created', $this->owner);

        $this->assertSame(1, Activity::query()->count());

        $lead = $this->lead->fresh();
        $this->assertNull($lead->first_response_at);
        $this->assertNull($lead->last_contacted_at);
    }

    public function test_completing_a_qualifying_activity_records_the_first_response(): void
    {
        $activity = Activity::factory()->create([
            'type' => ActivityType::Call,
            'related_type' => CrmEntityType::Lead,
            'related_id' => $this->lead->id,
            'owner_id' => $this->owner->id,
        ]);

        $this->assertNull($this->lead->fresh()->first_response_at);

        app(ActivityService::class)->complete($activity, $this->owner);

        $lead = $this->lead->fresh();
        $this->assertNotNull($lead->first_response_at);
        $this->assertSame('call', $lead->first_response_channel);
        $this->assertSame($this->owner->id, $lead->first_response_by);
    }

    public function test_interactions_on_other_entities_or_leads_leave_this_lead_untouched(): void
    {
        $customer = Customer::factory()->create();

        app(ActivityService::class)->create([
            'type' => ActivityType::Call,
            'subject' => 'Customer call',
            'related_type' => CrmEntityType::Customer,
            'related_id' => $customer->id,
            'idempotency_key' => 'key-'.fake()->uuid(),
        ], $this->owner);

        $this->assertNull($this->lead->fresh()->first_response_at);

        $otherLead = Lead::factory()->create(['owner_id' => $this->owner->id]);
        $this->log($this->lead, $this->owner);

        $this->assertNotNull($this->lead->fresh()->first_response_at);
        $this->assertNull($otherLead->fresh()->first_response_at);
    }

    public function test_qualifying_response_channels_are_defined_explicitly(): void
    {
        $expected = [
            [ActivityType::Call, ResponseChannel::Call],
            [ActivityType::Meeting, ResponseChannel::Meeting],
            [ActivityType::Task, null],
            [ActivityType::FollowUp, null],
        ];

        foreach ($expected as [$type, $channel]) {
            $this->assertSame($channel, ResponseChannel::forActivityType($type), "Mapping for [{$type->value}]");
        }
    }

    public function test_first_response_records_the_performer_not_the_lead_owner(): void
    {
        $performer = User::factory()->create();

        $this->log($this->lead, $performer);

        $lead = $this->lead->fresh();
        $this->assertSame($performer->id, $lead->first_response_by);
        $this->assertSame($this->owner->id, $lead->owner_id);
    }
}
