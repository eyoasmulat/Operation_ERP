<?php

namespace Tests\Feature\Meetings;

use App\Authorization\DataScope;
use App\Models\Meeting;
use App\Models\Organization;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Notifications\MeetingAssigned;
use App\Services\Crm\ActivityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class MeetingNotificationTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const ALL = [
        'meetings.view', 'meetings.create', 'meetings.update', 'meetings.manage_participants',
        'meetings.manage_notes', 'meetings.manage_action_items', 'meetings.change_status',
        'meetings.manage_attachments', 'projects.view', 'crm_activities.create', 'crm_activities.view',
    ];

    private OrganizationalUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->unit = OrganizationalUnit::factory()->create();
    }

    public function test_meeting_creation_sends_email_to_assigned_participants_and_organizer(): void
    {
        Notification::fake();

        $admin = $this->userWithPermissions(self::ALL, DataScope::All);
        $organizer = User::factory()->create(['name' => 'Alice Organizer', 'email' => 'alice@example.com']);
        $participant1 = User::factory()->create(['name' => 'Bob Participant', 'email' => 'bob@example.com']);
        $participant2 = User::factory()->create(['name' => 'Charlie Participant', 'email' => 'charlie@example.com']);

        $response = $this->actingAs($admin)->post('/meetings', [
            'title' => 'Quarterly Planning Session',
            'starts_at' => now()->addDays(2)->format('Y-m-d 10:00:00'),
            'ends_at' => now()->addDays(2)->format('Y-m-d 11:30:00'),
            'location' => 'Boardroom A / Zoom',
            'organizational_unit_id' => $this->unit->id,
            'organizer_user_id' => $organizer->id,
            'description' => 'Review Q1 milestones and roadmap.',
            'agenda' => '1. Overview\n2. Milestones\n3. Q&A',
            'participants' => [
                ['user_id' => $participant1->id, 'role' => 'required'],
                ['user_id' => $participant2->id, 'role' => 'optional'],
            ],
        ]);

        $response->assertRedirect();

        $meeting = Meeting::query()->where('title', 'Quarterly Planning Session')->firstOrFail();

        Notification::assertSentTo($participant1, MeetingAssigned::class, function (MeetingAssigned $n, array $channels) use ($meeting) {
            return $n->meeting->id === $meeting->id
                && ! $n->isUpdate
                && in_array('mail', $channels, true)
                && in_array('database', $channels, true);
        });

        Notification::assertSentTo($participant2, MeetingAssigned::class, function (MeetingAssigned $n, array $channels) use ($meeting) {
            return $n->meeting->id === $meeting->id
                && ! $n->isUpdate
                && in_array('mail', $channels, true);
        });

        Notification::assertSentTo($organizer, MeetingAssigned::class, function (MeetingAssigned $n, array $channels) use ($meeting) {
            return $n->meeting->id === $meeting->id
                && ! $n->isUpdate
                && in_array('mail', $channels, true);
        });
    }

    public function test_meeting_assigned_email_renders_meeting_details_correctly(): void
    {
        $organizer = User::factory()->create(['name' => 'Sarah Lead', 'email' => 'sarah@example.com']);
        $participant = User::factory()->create(['name' => 'Dave Member', 'email' => 'dave@example.com']);

        $meeting = Meeting::factory()->create([
            'title' => 'Product Demo with Client',
            'starts_at' => now()->addDay()->setTime(14, 0),
            'ends_at' => now()->addDay()->setTime(15, 0),
            'location' => 'Google Meet: https://meet.google.com/abc-defg-hij',
            'organizer_user_id' => $organizer->id,
            'organizational_unit_id' => $this->unit->id,
            'description' => 'Demo of new dashboard features.',
            'agenda' => 'Demo walk-through and feedback.',
        ]);

        $notification = new MeetingAssigned($meeting, $organizer, isUpdate: false);
        $mail = $notification->toMail($participant);

        $this->assertSame('Meeting Invitation: Product Demo with Client', $mail->subject);
        $this->assertSame('Hello Dave Member,', $mail->greeting);

        $content = implode("\n", $mail->introLines);
        $this->assertStringContainsString('Product Demo with Client', $content);
        $this->assertStringContainsString('Google Meet: https://meet.google.com/abc-defg-hij', $content);
        $this->assertStringContainsString('Sarah Lead', $content);
        $this->assertStringContainsString('Demo of new dashboard features.', $content);
        $this->assertSame('View Meeting Details', $mail->actionText);
        $this->assertSame(url('/meetings/'.$meeting->id), $mail->actionUrl);
    }

    public function test_meeting_update_sends_update_notification(): void
    {
        Notification::fake();

        $admin = $this->userWithPermissions(self::ALL, DataScope::All);
        $organizer = User::factory()->create(['name' => 'Alice Organizer', 'email' => 'alice@example.com']);
        $participant = User::factory()->create(['name' => 'Bob Participant', 'email' => 'bob@example.com']);

        $meeting = Meeting::factory()->create([
            'title' => 'Initial Sync',
            'starts_at' => now()->addDays(1)->setTime(9, 0),
            'ends_at' => now()->addDays(1)->setTime(10, 0),
            'organizer_user_id' => $organizer->id,
            'organizational_unit_id' => $this->unit->id,
        ]);
        $meeting->participants()->create(['user_id' => $participant->id, 'role' => 'required']);

        $response = $this->actingAs($admin)->put("/meetings/{$meeting->id}", [
            'title' => 'Rescheduled Sync',
            'starts_at' => now()->addDays(3)->format('Y-m-d 11:00:00'),
            'ends_at' => now()->addDays(3)->format('Y-m-d 12:00:00'),
            'location' => 'Room 204',
            'organizational_unit_id' => $this->unit->id,
            'organizer_user_id' => $organizer->id,
            'participants' => [
                ['user_id' => $participant->id, 'role' => 'required'],
            ],
        ]);

        $response->assertRedirect();

        Notification::assertSentTo($participant, MeetingAssigned::class, function (MeetingAssigned $n) {
            return $n->isUpdate && $n->meeting->title === 'Rescheduled Sync';
        });
    }

    public function test_crm_meeting_activity_sends_email_to_external_attendees(): void
    {
        Notification::fake();

        $admin = $this->userWithPermissions(self::ALL, DataScope::All);
        $organizer = User::factory()->create(['name' => 'Agent John', 'email' => 'john@example.com']);
        $organization = Organization::factory()->create();

        $activityService = app(ActivityService::class);
        $activity = $activityService->create([
            'type' => 'meeting',
            'subject' => 'School Board Discussion',
            'related_type' => 'organization',
            'related_id' => $organization->id,
            'starts_at' => now()->addDays(2)->toIso8601String(),
            'owner_id' => $organizer->id,
            'external_attendees' => [
                [
                    'attendee_name' => 'Principal Skinner',
                    'attendee_email' => 'principal@springfield.edu',
                    'attendee_phone' => '+1234567890',
                ],
            ],
        ], $admin, [$organizer->id]);

        $this->assertNotNull($activity->host_meeting_id);

        Notification::assertSentOnDemand(
            MeetingAssigned::class,
            function (MeetingAssigned $n, array $channels, AnonymousNotifiable $notifiable) {
                return $notifiable->routes['mail'] === 'principal@springfield.edu'
                    && $n->meeting->title === 'School Board Discussion'
                    && in_array('mail', $channels, true);
            }
        );
    }
}
