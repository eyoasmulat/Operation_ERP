<?php

namespace Tests\Feature\Meetings;

use App\Authorization\DataScope;
use App\Models\Meeting;
use App\Models\OrganizationalUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class MeetingScheduleConflictTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private OrganizationalUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->unit = OrganizationalUnit::factory()->create();
    }

    private function meetingManager(): User
    {
        return $this->userWithPermissions(
            ['meetings.view', 'meetings.create', 'meetings.update', 'meetings.manage_participants'],
            DataScope::All,
        );
    }

    public function test_overlapping_meeting_for_organizer_or_participant_is_rejected_while_back_to_back_and_cancelled_are_allowed(): void
    {
        $manager = $this->meetingManager();
        $participant = User::factory()->create(['name' => 'Samira Bekele']);

        // Create initial meeting: 09:00 - 10:00 with participant.
        $this->actingAs($manager)->post('/meetings', [
            'title' => 'Morning Standup',
            'starts_at' => '2026-12-01T09:00',
            'ends_at' => '2026-12-01T10:00',
            'organizational_unit_id' => $this->unit->id,
            'participants' => [
                ['user_id' => $participant->id, 'role' => 'required'],
            ],
        ])->assertRedirect();

        $existing = Meeting::query()->where('title', 'Morning Standup')->firstOrFail();

        // Overlapping meeting for the same participant (09:30 - 10:30) is rejected.
        $otherOrganizer = $this->meetingManager();
        $this->actingAs($otherOrganizer)->post('/meetings', [
            'title' => 'Conflicting Sync',
            'starts_at' => '2026-12-01T09:30',
            'ends_at' => '2026-12-01T10:30',
            'organizational_unit_id' => $this->unit->id,
            'participants' => [
                ['user_id' => $participant->id, 'role' => 'required'],
            ],
        ])->assertSessionHasErrors('starts_at');

        // Back-to-back meeting (10:00 - 11:00) is allowed.
        $this->actingAs($manager)->post('/meetings', [
            'title' => 'Back To Back Review',
            'starts_at' => '2026-12-01T10:00',
            'ends_at' => '2026-12-01T11:00',
            'organizational_unit_id' => $this->unit->id,
            'participants' => [
                ['user_id' => $participant->id, 'role' => 'required'],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Editing the existing meeting without colliding with itself is allowed.
        $this->actingAs($manager)->put("/meetings/{$existing->id}", [
            'title' => 'Morning Standup Updated',
            'starts_at' => '2026-12-01T09:00',
            'ends_at' => '2026-12-01T10:00',
            'organizational_unit_id' => $this->unit->id,
            'participants' => [
                ['user_id' => $participant->id, 'role' => 'required'],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Cancelled meetings do not block scheduling.
        $existing->update(['status' => 'cancelled']);

        $this->actingAs($otherOrganizer)->post('/meetings', [
            'title' => 'Replacement Meeting',
            'starts_at' => '2026-12-01T09:15',
            'ends_at' => '2026-12-01T09:45',
            'organizational_unit_id' => $this->unit->id,
            'participants' => [
                ['user_id' => $participant->id, 'role' => 'required'],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_availability_endpoint_returns_busy_slots_and_conflicts(): void
    {
        $manager = $this->meetingManager();
        $participant = User::factory()->create(['name' => 'Dawit Tadesse']);

        $meeting = Meeting::factory()->create([
            'title' => 'Architecture Review',
            'organizational_unit_id' => $this->unit->id,
            'organizer_user_id' => $participant->id,
            'starts_at' => '2026-12-02 14:00:00',
            'ends_at' => '2026-12-02 15:00:00',
            'status' => 'scheduled',
        ]);

        $response = $this->actingAs($manager)->getJson('/meetings/availability?'.http_build_query([
            'date' => '2026-12-02',
            'starts_at' => '2026-12-02T14:30',
            'ends_at' => '2026-12-02T15:30',
            'user_ids' => [$participant->id],
        ]))->assertOk();

        $response->assertJsonCount(1, 'busy_slots');
        $response->assertJsonCount(1, 'conflicts');
        $response->assertJsonPath('conflicts.0.meeting_id', $meeting->id);
        $response->assertJsonPath('conflicts.0.title', 'Architecture Review');
        $response->assertJsonPath('conflicts.0.users.0', 'Dawit Tadesse');

        // Excluding the meeting itself returns zero conflicts.
        $this->actingAs($manager)->getJson('/meetings/availability?'.http_build_query([
            'date' => '2026-12-02',
            'starts_at' => '2026-12-02T14:30',
            'ends_at' => '2026-12-02T15:30',
            'user_ids' => [$participant->id],
            'exclude_meeting_id' => $meeting->id,
        ]))->assertOk()
            ->assertJsonCount(0, 'busy_slots')
            ->assertJsonCount(0, 'conflicts');
    }
}
