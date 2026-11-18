<?php

namespace Tests\Feature\Meetings;

use App\Authorization\DataScope;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\MeetingActionItem;
use App\Models\MeetingAttachment;
use App\Models\MeetingParticipant;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class MeetingManagementTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const ALL = [
        'meetings.view', 'meetings.create', 'meetings.update', 'meetings.manage_participants',
        'meetings.manage_notes', 'meetings.manage_action_items', 'meetings.change_status',
        'meetings.manage_attachments', 'projects.view', 'tasks.create',
    ];

    private OrganizationalUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->unit = OrganizationalUnit::factory()->create();
        Storage::fake('local');
    }

    private function admin(): User
    {
        return $this->userWithPermissions(self::ALL, DataScope::All);
    }

    private function project(array $overrides = []): Project
    {
        return Project::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'status' => 'active',
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        $start = now()->addDay()->setTime(10, 0);

        return [
            'title' => 'Sprint planning',
            'description' => 'Plan the next sprint',
            'starts_at' => $start->toDateTimeString(),
            'ends_at' => $start->copy()->addHour()->toDateTimeString(),
            'location' => 'Room A',
            'organizational_unit_id' => $this->unit->id,
            'project_id' => null,
            'agenda' => '1. Priorities',
            'participants' => [],
            ...$overrides,
        ];
    }

    public function test_a_unit_meeting_is_created_with_number_status_and_organizer_participant(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/meetings', $this->payload())->assertRedirect();

        $meeting = Meeting::query()->firstOrFail();
        $this->assertMatchesRegularExpression('/^MTG-\d{4}-0001$/', $meeting->meeting_number);
        $this->assertSame('draft', $meeting->status);
        $this->assertSame($this->unit->id, $meeting->organizational_unit_id);
        $this->assertNull($meeting->project_id);
        $this->assertSame($admin->id, $meeting->organizer_user_id);
        $this->assertSame(1, $meeting->participants()->count());
        $this->assertTrue($meeting->participants()->where('user_id', $admin->id)->exists());
        $this->assertSame(1, $meeting->statusHistory()->count());
    }

    public function test_a_project_meeting_inherits_the_project_unit(): void
    {
        $admin = $this->admin();
        $project = $this->project();
        $guest = User::factory()->create();

        $this->actingAs($admin)->post('/meetings', $this->payload([
            'organizational_unit_id' => null,
            'project_id' => $project->id,
            'participants' => [
                ['user_id' => $guest->id, 'role' => 'optional'],
            ],
        ]))->assertRedirect();

        $meeting = Meeting::query()->firstOrFail();
        $this->assertSame($project->id, $meeting->project_id);
        $this->assertSame($this->unit->id, $meeting->organizational_unit_id);
        $this->assertSame(2, $meeting->participants()->count());
        $this->assertSame(
            MeetingParticipant::ROLE_OPTIONAL,
            $meeting->participants()->where('user_id', $guest->id)->value('role'),
        );
    }

    public function test_validation_requires_exactly_one_scope(): void
    {
        $admin = $this->admin();
        $project = $this->project();

        $this->actingAs($admin)->post('/meetings', $this->payload([
            'organizational_unit_id' => null,
            'project_id' => null,
        ]))->assertSessionHasErrors(['organizational_unit_id', 'project_id']);

        $this->actingAs($admin)->post('/meetings', $this->payload([
            'organizational_unit_id' => $this->unit->id,
            'project_id' => $project->id,
        ]))->assertSessionHasErrors(['organizational_unit_id', 'project_id']);

        $this->assertSame(0, Meeting::query()->count());
    }

    public function test_creating_needs_the_create_permission(): void
    {
        $viewer = $this->userWithPermissions(['meetings.view'], DataScope::All);

        $this->actingAs($viewer)->post('/meetings', $this->payload())->assertForbidden();
        $this->assertSame(0, Meeting::query()->count());
    }

    public function test_status_flow_notes_update_action_item_and_promote_to_task(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/meetings', $this->payload());
        $meeting = Meeting::query()->firstOrFail();

        $this->actingAs($admin)->post("/meetings/{$meeting->id}/status", [
            'status' => 'scheduled',
        ])->assertRedirect();
        $this->assertSame('scheduled', $meeting->fresh()->status);

        $this->actingAs($admin)->post("/meetings/{$meeting->id}/notes", [
            'items' => [
                ['topic' => 'Priorities', 'decision' => 'Ship by Friday'],
                ['topic' => 'Risks', 'decision' => null],
            ],
        ])->assertRedirect();

        $meeting->refresh();
        $this->assertSame('Priorities'."\n".'Risks', $meeting->agenda);
        $this->assertSame('Ship by Friday', $meeting->decisions);
        $this->assertDatabaseCount('meeting_agenda_items', 2);
        $this->assertDatabaseHas('meeting_agenda_items', [
            'meeting_id' => $meeting->id,
            'topic' => 'Priorities',
            'decision' => 'Ship by Friday',
        ]);

        $this->actingAs($admin)->post("/meetings/{$meeting->id}/action-items", [
            'title' => 'Write release notes',
            'notes' => 'Include changelog',
            'due_date' => now()->addWeek()->toDateString(),
        ])->assertRedirect();

        $item = MeetingActionItem::query()->firstOrFail();
        $this->assertSame('open', $item->status);
        $this->assertNull($item->task_id);

        $this->actingAs($admin)
            ->post("/meetings/{$meeting->id}/action-items/{$item->id}/promote")
            ->assertRedirect();

        $item->refresh();
        $this->assertNotNull($item->task_id);
        $task = Task::query()->findOrFail($item->task_id);
        $this->assertSame('Write release notes', $task->title);
        $this->assertSame($this->unit->id, $task->organizational_unit_id);
        $this->assertNull($task->project_id);

        $this->actingAs($admin)->put("/meetings/{$meeting->id}/action-items/{$item->id}", [
            'title' => 'Write release notes',
            'status' => 'done',
        ])->assertRedirect();
        $this->assertSame('done', $item->fresh()->status);

        $this->actingAs($admin)->post("/meetings/{$meeting->id}/status", [
            'status' => 'completed',
        ])->assertRedirect();
        $this->assertSame('completed', $meeting->fresh()->status);
    }

    public function test_attachment_upload_and_cancel_requires_reason(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/meetings', $this->payload());
        $meeting = Meeting::query()->firstOrFail();

        $this->actingAs($admin)->post("/meetings/{$meeting->id}/attachments", [
            'title' => 'Agenda PDF',
            'file' => UploadedFile::fake()->create('agenda.pdf', 100, 'application/pdf'),
        ])->assertRedirect();

        $attachment = MeetingAttachment::query()->firstOrFail();
        $this->assertSame('Agenda PDF', $attachment->title);
        Storage::disk('local')->assertExists($attachment->path);

        $this->actingAs($admin)->post("/meetings/{$meeting->id}/status", [
            'status' => 'cancelled',
        ])->assertSessionHasErrors('reason');

        $this->actingAs($admin)->post("/meetings/{$meeting->id}/status", [
            'status' => 'cancelled',
            'reason' => 'Conflict with another event',
        ])->assertRedirect();

        $this->assertSame('cancelled', $meeting->fresh()->status);
    }

    public function test_project_show_includes_related_meetings(): void
    {
        $admin = $this->admin();
        $project = $this->project();

        $this->actingAs($admin)->post('/meetings', $this->payload([
            'title' => 'Project kickoff',
            'organizational_unit_id' => null,
            'project_id' => $project->id,
        ]));

        $this->actingAs($admin)
            ->get("/projects/{$project->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('projects/show')
                ->has('related_meetings', 1)
                ->where('related_meetings.0.title', 'Project kickoff'));
    }

    public function test_can_create_meeting_with_crm_customer_context(): void
    {
        $admin = $this->admin();
        $customer = Customer::factory()->create();

        $response = $this->actingAs($admin)->post('/meetings', [
            'title' => 'Customer Quarterly Review',
            'starts_at' => now()->addDay()->format('Y-m-d 14:00:00'),
            'ends_at' => now()->addDay()->format('Y-m-d 15:00:00'),
            'location' => 'Zoom',
            'crm_context_type' => 'customer',
            'customer_id' => $customer->id,
            'organizer_user_id' => $admin->id,
        ]);

        $response->assertRedirect();

        $meeting = Meeting::query()->where('title', 'Customer Quarterly Review')->firstOrFail();
        $this->assertSame('customer', $meeting->crm_context_type);
        $this->assertSame($customer->id, $meeting->customer_id);
        $this->assertNull($meeting->project_id);
        $this->assertNull($meeting->organizational_unit_id);

        $this->actingAs($admin)
            ->get("/meetings/{$meeting->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('meetings/show')
                ->where('meeting.crm.type', 'customer')
                ->where('meeting.crm.id', $customer->id)
            );
    }

    public function test_can_create_meeting_with_crm_lead_context(): void
    {
        $admin = $this->admin();
        $lead = Lead::factory()->create();

        $response = $this->actingAs($admin)->post('/meetings', [
            'title' => 'Product Demo with Lead',
            'starts_at' => now()->addDay()->format('Y-m-d 10:00:00'),
            'crm_context_type' => 'lead',
            'lead_id' => $lead->id,
            'organizer_user_id' => $admin->id,
        ]);

        $response->assertRedirect();

        $meeting = Meeting::query()->where('title', 'Product Demo with Lead')->firstOrFail();
        $this->assertSame('lead', $meeting->crm_context_type);
        $this->assertSame($lead->id, $meeting->lead_id);
    }

    public function test_cannot_create_meeting_with_both_project_and_crm(): void
    {
        $admin = $this->admin();
        $project = $this->project();
        $customer = Customer::factory()->create();

        $response = $this->actingAs($admin)->post('/meetings', [
            'title' => 'Invalid Multiple Scope Meeting',
            'starts_at' => now()->addDay()->format('Y-m-d 10:00:00'),
            'project_id' => $project->id,
            'crm_context_type' => 'customer',
            'customer_id' => $customer->id,
            'organizer_user_id' => $admin->id,
        ]);

        $response->assertSessionHasErrors(['organizational_unit_id']);
    }

    public function test_cannot_create_crm_meeting_without_selecting_record(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post('/meetings', [
            'title' => 'Missing Record Meeting',
            'starts_at' => now()->addDay()->format('Y-m-d 10:00:00'),
            'crm_context_type' => 'customer',
            'customer_id' => null,
            'organizer_user_id' => $admin->id,
        ]);

        $response->assertSessionHasErrors(['customer_id']);
    }
}
