<?php

namespace Tests\Feature\Crm;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\Organization;
use App\Models\User;
use App\Services\Meetings\MeetingService;
use App\Services\Settings\SettingsService;
use Database\Seeders\CrmReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesCrmUsers;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class CrmMeetingActivityTest extends TestCase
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

    public function test_meeting_scheduled_under_min_advance_hours_fails_validation(): void
    {
        app(SettingsService::class)->update(['crm.meeting_min_advance_hours' => 3], $this->owner);

        $response = $this->actingAs($this->owner)
            ->post(route('crm.activities.store'), [
                'type' => 'meeting',
                'subject' => 'Quick Sync',
                'related_type' => 'lead',
                'related_id' => $this->lead->id,
                'starts_at' => now()->addHour()->toIso8601String(),
                'ends_at' => now()->addHours(2)->toIso8601String(),
                'idempotency_key' => 'key-'.fake()->unique()->uuid(),
            ]);

        $response->assertSessionHasErrors(['starts_at']);
        $this->assertDatabaseMissing('activities', ['subject' => 'Quick Sync']);
    }

    public function test_meeting_scheduled_at_or_after_min_advance_hours_succeeds_and_creates_host_meeting(): void
    {
        Storage::fake('local');
        app(SettingsService::class)->update(['crm.meeting_min_advance_hours' => 2], $this->owner);

        $colleague = User::factory()->create();

        $imageFile = UploadedFile::fake()->image('agenda_screenshot.png');
        $docFile = UploadedFile::fake()->create('contract_brief.pdf', 500, 'application/pdf');

        $startsAt = now()->addHours(4)->startOfMinute();
        $endsAt = now()->addHours(5)->startOfMinute();

        $response = $this->actingAs($this->owner)
            ->post(route('crm.activities.store'), [
                'type' => 'meeting',
                'subject' => 'Strategic Alignment Meeting',
                'body' => 'Review quarterly onboarding roadmap.',
                'related_type' => 'lead',
                'related_id' => $this->lead->id,
                'starts_at' => $startsAt->toIso8601String(),
                'ends_at' => $endsAt->toIso8601String(),
                'location' => 'Boardroom A',
                'meeting_mode' => 'in_person',
                'participant_ids' => [$colleague->id],
                'attachments' => [$imageFile, $docFile],
                'idempotency_key' => 'key-'.fake()->unique()->uuid(),
            ]);

        $response->assertSessionHasNoErrors();

        /** @var Activity $activity */
        $activity = Activity::query()->where('subject', 'Strategic Alignment Meeting')->firstOrFail();
        $this->assertNotNull($activity->host_meeting_id);

        /** @var Meeting $meeting */
        $meeting = $activity->hostMeeting;
        $this->assertNotNull($meeting);
        $this->assertSame('Strategic Alignment Meeting', $meeting->title);
        $this->assertSame('lead', $meeting->crm_context_type);
        $this->assertSame($this->lead->id, $meeting->lead_id);
        $this->assertNull($meeting->organizational_unit_id);
        $this->assertNull($meeting->project_id);

        // Check participants
        $this->assertTrue($meeting->participants()->where('user_id', $colleague->id)->exists());
        $this->assertTrue($activity->participants()->where('user_id', $colleague->id)->exists());

        // Check attachments
        $this->assertCount(2, $meeting->attachments);
        $attachmentNames = $meeting->attachments->pluck('original_name')->all();
        $this->assertContains('agenda_screenshot.png', $attachmentNames);
        $this->assertContains('contract_brief.pdf', $attachmentNames);
    }

    public function test_crm_meeting_with_organization_sets_organization_id_on_host_meeting(): void
    {
        $organization = Organization::factory()->create();

        $startsAt = now()->addHours(5)->startOfMinute();
        $endsAt = now()->addHours(6)->startOfMinute();

        $response = $this->actingAs($this->owner)
            ->post(route('crm.activities.store'), [
                'type' => 'meeting',
                'subject' => 'School Partnership Discussion',
                'related_type' => 'organization',
                'related_id' => $organization->id,
                'starts_at' => $startsAt->toIso8601String(),
                'ends_at' => $endsAt->toIso8601String(),
                'idempotency_key' => 'key-'.fake()->unique()->uuid(),
            ]);

        $response->assertSessionHasNoErrors();

        $activity = Activity::query()->where('subject', 'School Partnership Discussion')->firstOrFail();
        $this->assertNotNull($activity->host_meeting_id);
        $this->assertSame('organization', $activity->hostMeeting->crm_context_type);
        $this->assertSame($organization->id, $activity->hostMeeting->organization_id);
    }

    public function test_crm_meeting_with_customer_sets_customer_id_on_host_meeting(): void
    {
        $customer = Customer::factory()->create();

        $startsAt = now()->addHours(5)->startOfMinute();
        $endsAt = now()->addHours(6)->startOfMinute();

        $response = $this->actingAs($this->owner)
            ->post(route('crm.activities.store'), [
                'type' => 'meeting',
                'subject' => 'VIP Customer Check-in',
                'related_type' => 'customer',
                'related_id' => $customer->id,
                'starts_at' => $startsAt->toIso8601String(),
                'ends_at' => $endsAt->toIso8601String(),
                'idempotency_key' => 'key-'.fake()->unique()->uuid(),
            ]);

        $response->assertSessionHasNoErrors();

        $activity = Activity::query()->where('subject', 'VIP Customer Check-in')->firstOrFail();
        $this->assertNotNull($activity->host_meeting_id);
        $this->assertSame('customer', $activity->hostMeeting->crm_context_type);
        $this->assertSame($customer->id, $activity->hostMeeting->customer_id);
    }

    public function test_updating_meeting_activity_syncs_host_meeting_and_adds_attachments(): void
    {
        Storage::fake('local');

        $startsAt = now()->addHours(5)->startOfMinute();
        $endsAt = now()->addHours(6)->startOfMinute();

        $activity = Activity::factory()->create([
            'type' => 'meeting',
            'subject' => 'Initial Meeting',
            'related_type' => 'lead',
            'related_id' => $this->lead->id,
            'owner_id' => $this->owner->id,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);

        $meeting = app(MeetingService::class)->create([
            'title' => 'Initial Meeting',
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $endsAt->toIso8601String(),
            'crm_context_type' => 'lead',
            'lead_id' => $this->lead->id,
            'organizer_user_id' => $this->owner->id,
        ], $this->owner);

        $activity->update(['host_meeting_id' => $meeting->id]);

        $newFile = UploadedFile::fake()->create('updated_agenda.docx', 200, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $newStartsAt = now()->addHours(10)->startOfMinute();
        $newEndsAt = now()->addHours(11)->startOfMinute();

        $response = $this->actingAs($this->owner)
            ->put(route('crm.activities.update', $activity), [
                'type' => 'meeting',
                'subject' => 'Updated Meeting Title',
                'status' => 'open',
                'related_type' => 'lead',
                'related_id' => $this->lead->id,
                'owner_id' => $this->owner->id,
                'starts_at' => $newStartsAt->toIso8601String(),
                'ends_at' => $newEndsAt->toIso8601String(),
                'location' => 'Zoom Room 12',
                'attachments' => [$newFile],
            ]);

        $response->assertSessionHasNoErrors();

        $meeting->refresh();
        $this->assertSame('Updated Meeting Title', $meeting->title);
        $this->assertSame('Zoom Room 12', $meeting->location);
        $this->assertCount(1, $meeting->attachments);
        $this->assertSame('updated_agenda.docx', $meeting->attachments->first()->original_name);
    }
}
