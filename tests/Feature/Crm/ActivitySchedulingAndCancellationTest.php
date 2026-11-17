<?php

namespace Tests\Feature\Crm;

use App\Models\Activity;
use App\Models\CrmSchool;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use App\Services\Meetings\MeetingService;
use Database\Seeders\CrmReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesCrmUsers;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ActivitySchedulingAndCancellationTest extends TestCase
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

    public function test_scheduling_activity_with_overlapping_time_fails_with_conflict_error(): void
    {
        $existingStart = now()->addHours(5)->startOfMinute();
        $existingEnd = now()->addHours(6)->startOfMinute();

        Activity::factory()->create([
            'type' => 'meeting',
            'subject' => 'Existing Morning Session',
            'status' => 'open',
            'related_type' => 'lead',
            'related_id' => $this->lead->id,
            'owner_id' => $this->owner->id,
            'starts_at' => $existingStart,
            'ends_at' => $existingEnd,
        ]);

        // Attempt to book overlapping time (e.g. 5:30 to 6:30)
        $newStart = now()->addHours(5)->addMinutes(30)->startOfMinute();
        $newEnd = now()->addHours(6)->addMinutes(30)->startOfMinute();

        $response = $this->actingAs($this->owner)
            ->post(route('crm.activities.store'), [
                'type' => 'meeting',
                'subject' => 'Overlapping Session',
                'related_type' => 'lead',
                'related_id' => $this->lead->id,
                'owner_id' => $this->owner->id,
                'starts_at' => $newStart->toIso8601String(),
                'ends_at' => $newEnd->toIso8601String(),
                'idempotency_key' => 'key-'.fake()->unique()->uuid(),
            ]);

        $response->assertSessionHasErrors(['starts_at']);
        $this->assertDatabaseMissing('activities', ['subject' => 'Overlapping Session']);
    }

    public function test_scheduling_activity_at_open_time_slot_succeeds(): void
    {
        $existingStart = now()->addHours(5)->startOfMinute();
        $existingEnd = now()->addHours(6)->startOfMinute();

        Activity::factory()->create([
            'type' => 'meeting',
            'subject' => 'Morning Session',
            'status' => 'open',
            'related_type' => 'lead',
            'related_id' => $this->lead->id,
            'owner_id' => $this->owner->id,
            'starts_at' => $existingStart,
            'ends_at' => $existingEnd,
        ]);

        // Book after the existing one (e.g. 7 to 8)
        $newStart = now()->addHours(7)->startOfMinute();
        $newEnd = now()->addHours(8)->startOfMinute();

        $response = $this->actingAs($this->owner)
            ->post(route('crm.activities.store'), [
                'type' => 'meeting',
                'subject' => 'Afternoon Session',
                'related_type' => 'lead',
                'related_id' => $this->lead->id,
                'owner_id' => $this->owner->id,
                'starts_at' => $newStart->toIso8601String(),
                'ends_at' => $newEnd->toIso8601String(),
                'idempotency_key' => 'key-'.fake()->unique()->uuid(),
            ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('activities', ['subject' => 'Afternoon Session']);
    }

    public function test_cancelling_activity_requires_cancellation_reason(): void
    {
        $activity = Activity::factory()->create([
            'type' => 'meeting',
            'status' => 'open',
            'owner_id' => $this->owner->id,
            'related_type' => 'lead',
            'related_id' => $this->lead->id,
        ]);

        // Attempt to cancel without reason via update
        $response = $this->actingAs($this->owner)
            ->put(route('crm.activities.update', $activity), [
                'type' => 'meeting',
                'subject' => $activity->subject,
                'status' => 'cancelled',
                'related_type' => 'lead',
                'related_id' => $this->lead->id,
                'owner_id' => $this->owner->id,
            ]);

        $response->assertSessionHasErrors(['cancellation_reason']);
        $this->assertSame('open', $activity->fresh()->status->value);

        // Attempt to cancel without reason via cancel route
        $response2 = $this->actingAs($this->owner)
            ->post(route('crm.activities.cancel', $activity), [
                'cancellation_reason' => '',
            ]);

        $response2->assertSessionHasErrors(['cancellation_reason']);
    }

    public function test_cancelling_activity_with_reason_succeeds_and_cancels_host_meeting(): void
    {
        $activity = Activity::factory()->create([
            'type' => 'meeting',
            'status' => 'open',
            'owner_id' => $this->owner->id,
            'related_type' => 'lead',
            'related_id' => $this->lead->id,
            'starts_at' => now()->addHours(10),
            'ends_at' => now()->addHours(11),
        ]);

        $hostMeeting = app(MeetingService::class)->create([
            'title' => 'Important Sync',
            'starts_at' => now()->addHours(10)->toIso8601String(),
            'ends_at' => now()->addHours(11)->toIso8601String(),
            'crm_context_type' => 'lead',
            'lead_id' => $this->lead->id,
            'organizer_user_id' => $this->owner->id,
        ], $this->owner);

        $activity->update(['host_meeting_id' => $hostMeeting->id]);

        $response = $this->actingAs($this->owner)
            ->post(route('crm.activities.cancel', $activity), [
                'cancellation_reason' => 'Client requested rescheduling due to emergency.',
            ]);

        $response->assertSessionHasNoErrors();

        $activity->refresh();
        $this->assertSame('cancelled', $activity->status->value);
        $this->assertSame('Client requested rescheduling due to emergency.', $activity->cancellation_reason);
        $this->assertNotNull($activity->cancelled_at);

        $hostMeeting->refresh();
        $this->assertSame('cancelled', $hostMeeting->status);
    }

    public function test_school_activities_tab_returns_both_organization_and_customer_meetings(): void
    {
        Storage::fake('local');

        $org = Organization::factory()->create(['name' => 'Hill Valley High']);
        $customer = Customer::factory()->create(['organization_id' => $org->id]);

        $school = CrmSchool::query()->create([
            'number' => 'SCH-001',
            'organization_id' => $org->id,
            'customer_id' => $customer->id,
            'name' => 'Hill Valley High',
        ]);

        // Meeting linked to organization
        $orgActivity = Activity::factory()->create([
            'type' => 'meeting',
            'subject' => 'Initial School Consultation',
            'status' => 'open',
            'related_type' => 'organization',
            'related_id' => $org->id,
            'owner_id' => $this->owner->id,
            'starts_at' => now()->addHours(5),
            'ends_at' => now()->addHours(6),
        ]);

        // Host meeting with attachment for org activity
        $file = UploadedFile::fake()->create('curriculum_overview.pdf', 300, 'application/pdf');
        $hostMeeting = app(MeetingService::class)->create([
            'title' => 'Initial School Consultation',
            'starts_at' => now()->addHours(5)->toIso8601String(),
            'ends_at' => now()->addHours(6)->toIso8601String(),
            'crm_context_type' => 'organization',
            'organization_id' => $org->id,
            'organizer_user_id' => $this->owner->id,
            'attachments' => [$file],
        ], $this->owner);
        $orgActivity->update(['host_meeting_id' => $hostMeeting->id]);

        // Meeting linked to customer
        $custActivity = Activity::factory()->create([
            'type' => 'meeting',
            'subject' => 'Onboarding Kickoff Session',
            'status' => 'open',
            'related_type' => 'customer',
            'related_id' => $customer->id,
            'owner_id' => $this->owner->id,
            'starts_at' => now()->addHours(8),
            'ends_at' => now()->addHours(9),
        ]);

        $response = $this->actingAs($this->owner)
            ->get(route('crm.schools.show', ['school' => $school, 'section' => 'activities']));

        $response->assertOk();
        $activities = $response->viewData('page')['props']['activities'];

        $subjects = collect($activities)->pluck('subject')->all();
        $this->assertContains('Initial School Consultation', $subjects);
        $this->assertContains('Onboarding Kickoff Session', $subjects);

        $orgMeetingRow = collect($activities)->firstWhere('subject', 'Initial School Consultation');
        $this->assertNotNull($orgMeetingRow['host_meeting']);
        $this->assertSame(1, $orgMeetingRow['host_meeting']['attachments_count']);
        $this->assertSame('curriculum_overview.pdf', $orgMeetingRow['host_meeting']['attachments'][0]['original_name']);
    }
}
