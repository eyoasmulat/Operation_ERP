<?php

namespace Tests\Feature\Calendar;

use App\Authorization\DataScope;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Holiday;
use App\Models\Meeting;
use App\Models\MeetingParticipant;
use App\Models\Organization;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class CalendarTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->syncPermissions();
    }

    public function test_unauthenticated_user_is_redirected_to_login(): void
    {
        $this->get('/calendar')->assertRedirect('/login');
        $this->getJson('/calendar/events')->assertStatus(401);
    }

    public function test_authenticated_user_can_view_calendar_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/calendar')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('calendar/index')
                ->has('month')
                ->has('today')
                ->has('initialEvents')
                ->has('counts')
                ->has('can')
            );
    }

    public function test_today_count_is_independent_of_the_requested_month_window(): void
    {
        $user = User::factory()->create();
        $today = now()->toDateString();

        Meeting::factory()->create([
            'title' => 'Today Sync',
            'organizer_user_id' => $user->id,
            'starts_at' => $today.' 10:00:00',
            'ends_at' => $today.' 11:00:00',
        ]);

        // The padded window of a distant month cannot contain today, but the
        // "Today" stat must still count today's commitments.
        $farMonth = now()->addYears(2)->format('Y-m');

        $this->actingAs($user)
            ->get('/calendar?month='.$farMonth)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('calendar/index')
                ->where('month', $farMonth)
                ->where('counts.today', 1));
    }

    public function test_calendar_returns_only_user_events_and_holidays(): void
    {
        $now = Carbon::parse('2026-11-15 10:00:00');
        Carbon::setTestNow($now);

        $userA = User::factory()->create();
        $userB = User::factory()->create();

        // User A's Meeting as organizer
        $meetingA = Meeting::factory()->create([
            'title' => 'User A Strategy Meeting',
            'organizer_user_id' => $userA->id,
            'starts_at' => '2026-11-16 10:00:00',
            'ends_at' => '2026-11-16 11:00:00',
        ]);

        // User A's Meeting as participant
        $meetingShared = Meeting::factory()->create([
            'title' => 'Project Kickoff',
            'organizer_user_id' => $userB->id,
            'starts_at' => '2026-11-17 14:00:00',
            'ends_at' => '2026-11-17 15:00:00',
        ]);
        MeetingParticipant::create([
            'meeting_id' => $meetingShared->id,
            'user_id' => $userA->id,
            'role' => 'attendee',
        ]);

        // User B's private meeting
        Meeting::factory()->create([
            'title' => 'User B Private Review',
            'organizer_user_id' => $userB->id,
            'starts_at' => '2026-11-18 10:00:00',
            'ends_at' => '2026-11-18 11:00:00',
        ]);

        // User A Activity
        Activity::factory()->create([
            'subject' => 'Call Client Alpha',
            'assigned_to_id' => $userA->id,
            'starts_at' => '2026-11-19 09:00:00',
            'due_at' => '2026-11-19 09:30:00',
        ]);

        // User B Activity
        Activity::factory()->create([
            'subject' => 'Call Client Beta',
            'assigned_to_id' => $userB->id,
            'starts_at' => '2026-11-19 11:00:00',
            'due_at' => '2026-11-19 11:30:00',
        ]);

        // User A Task
        Task::factory()->create([
            'title' => 'Finish Q4 Report',
            'assignee_user_id' => $userA->id,
            'due_date' => '2026-11-20',
        ]);

        // User B Task
        Task::factory()->create([
            'title' => 'Database Backup Maintenance',
            'assignee_user_id' => $userB->id,
            'due_date' => '2026-11-20',
        ]);

        // User A Ticket
        Ticket::factory()->create([
            'title' => 'Server Connectivity Issue',
            'owner_user_id' => $userA->id,
            'resolution_due_at' => '2026-11-21 17:00:00',
        ]);

        // Company Holiday (visible to all)
        Holiday::factory()->create([
            'name' => 'Independence Day',
            'date' => '2026-11-25',
        ]);

        $response = $this->actingAs($userA)
            ->getJson('/calendar/events?start=2026-11-01&end=2026-11-30')
            ->assertOk();

        $titles = collect($response->json('data'))->pluck('title')->all();

        $this->assertContains('User A Strategy Meeting', $titles);
        $this->assertContains('Project Kickoff', $titles);
        $this->assertContains('Call Client Alpha', $titles);
        $this->assertContains('Finish Q4 Report', $titles);
        $this->assertContains('Server Connectivity Issue', $titles);
        $this->assertContains('Holiday: Independence Day', $titles);

        // Assert User B's private items are not returned to User A
        $this->assertNotContains('User B Private Review', $titles);
        $this->assertNotContains('Call Client Beta', $titles);
        $this->assertNotContains('Database Backup Maintenance', $titles);

        Carbon::setTestNow();
    }

    public function test_calendar_events_can_be_filtered_by_type(): void
    {
        $user = User::factory()->create();

        Meeting::factory()->create([
            'title' => 'Weekly Sync',
            'organizer_user_id' => $user->id,
            'starts_at' => '2026-11-16 10:00:00',
            'ends_at' => '2026-11-16 11:00:00',
        ]);

        Activity::factory()->create([
            'subject' => 'Follow up on Quote',
            'assigned_to_id' => $user->id,
            'starts_at' => '2026-11-16 14:00:00',
            'due_at' => '2026-11-16 14:30:00',
        ]);

        Task::factory()->create([
            'title' => 'Review PR #42',
            'assignee_user_id' => $user->id,
            'due_date' => '2026-11-16',
        ]);

        // Filter for only meetings and tasks
        $response = $this->actingAs($user)
            ->getJson('/calendar/events?start=2026-11-01&end=2026-11-30&types=meetings,tasks')
            ->assertOk();

        $events = collect($response->json('data'));
        $types = $events->pluck('type')->unique()->values()->all();

        $this->assertContains('meeting', $types);
        $this->assertContains('task', $types);
        $this->assertNotContains('activity', $types);
    }

    public function test_record_links_are_chosen_by_viewer_permissions(): void
    {
        $org = Organization::factory()->create();
        $customer = Customer::factory()->create(['organization_id' => $org->id]);

        // Service Desk Agent with tickets.view only (no CRM permissions)
        $deskAgent = $this->userWithPermissions(['tickets.view'], DataScope::All);

        // CRM Only User with crm_customers.view and crm_activities.view (no tickets.view)
        $crmUser = $this->userWithPermissions(['crm_customers.view', 'crm_activities.view'], DataScope::All);

        // Plain User with no special permissions
        $plainUser = User::factory()->create();

        // Customer Ticket
        $customerTicket = Ticket::factory()->create([
            'owner_user_id' => $deskAgent->id,
            'customer_id' => $customer->id,
            'resolution_due_at' => '2026-11-16 10:00:00',
        ]);

        // Internal non-customer Ticket
        $internalTicket = Ticket::factory()->create([
            'owner_user_id' => $crmUser->id,
            'customer_id' => null,
            'resolution_due_at' => '2026-11-16 11:00:00',
        ]);

        // Activity where deskAgent is performer (no CRM activity view permission)
        $activity = Activity::factory()->create([
            'assigned_to_id' => $crmUser->id,
            'performed_by_user_id' => $deskAgent->id,
            'starts_at' => '2026-11-16 12:00:00',
            'due_at' => '2026-11-16 12:30:00',
        ]);

        // 1. Service Desk Agent views customer ticket: should route to /tickets/{id}, activity url should be null
        $deskResponse = $this->actingAs($deskAgent)
            ->getJson('/calendar/events?start=2026-11-01&end=2026-11-30')
            ->assertOk();

        $deskEvents = collect($deskResponse->json('data'))->keyBy('id');
        $this->assertSame('/tickets/'.$customerTicket->id, $deskEvents['ticket_'.$customerTicket->id]['url']);
        $this->assertNull($deskEvents['activity_'.$activity->id]['url']);

        // 2. CRM-only user views customer ticket: should route to /crm/tickets/{id}
        // Let's attach customer ticket to crmUser so it appears in their events
        $customerTicket->assignees()->attach($crmUser->id);

        $crmResponse = $this->actingAs($crmUser)
            ->getJson('/calendar/events?start=2026-11-01&end=2026-11-30')
            ->assertOk();

        $crmEvents = collect($crmResponse->json('data'))->keyBy('id');
        $this->assertSame('/crm/tickets/'.$customerTicket->id, $crmEvents['ticket_'.$customerTicket->id]['url']);
        $this->assertSame('/crm/activities/'.$activity->id, $crmEvents['activity_'.$activity->id]['url']);
        // Internal ticket with no customer should have null url for CRM-only user to prevent 403
        $this->assertNull($crmEvents['ticket_'.$internalTicket->id]['url']);
    }

    public function test_calendar_events_clamps_unbounded_date_range(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->getJson('/calendar/events?start=2026-01-01&end=2030-01-01')
            ->assertOk();

        $start = Carbon::parse($response->json('range.start'));
        $end = Carbon::parse($response->json('range.end'));

        $this->assertLessThanOrEqual(371, $start->diffInDays($end));
    }
}
