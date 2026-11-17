<?php

namespace Tests\Feature\Calendar;

use App\Authorization\DataScope;
use App\Models\Activity;
use App\Models\ActivityLink;
use App\Models\Customer;
use App\Models\EmployeeProfile;
use App\Models\Holiday;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\MeetingParticipant;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectMember;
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

    public function test_manager_sees_subordinates_in_viewable_users_and_can_filter_subordinate_calendar(): void
    {
        $manager = User::factory()->create(['name' => 'Manager Alice']);
        $managerProfile = EmployeeProfile::factory()->create(['user_id' => $manager->id]);

        $subordinate = User::factory()->create(['name' => 'Subordinate Bob']);
        EmployeeProfile::factory()->create([
            'user_id' => $subordinate->id,
            'reporting_manager_id' => $managerProfile->id,
        ]);

        $otherEmployee = User::factory()->create(['name' => 'Other Carol']);
        EmployeeProfile::factory()->create([
            'user_id' => $otherEmployee->id,
            'reporting_manager_id' => null,
        ]);

        $today = now()->toDateString();
        Meeting::factory()->create([
            'title' => 'Bob Review Sync',
            'organizer_user_id' => $subordinate->id,
            'starts_at' => $today.' 14:00:00',
            'ends_at' => $today.' 15:00:00',
        ]);

        // Manager views calendar index: viewableUsers contains ONLY their subordinate (Bob), not Carol
        $this->actingAs($manager)
            ->get('/calendar')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('calendar/index')
                ->has('viewableUsers', 1)
                ->where('viewableUsers.0.id', $subordinate->id)
                ->where('selectedUserId', null)
                ->where('selectedUser', null)
            );

        // Manager can filter to subordinate's calendar
        $this->actingAs($manager)
            ->get('/calendar?user_id='.$subordinate->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('calendar/index')
                ->where('selectedUserId', $subordinate->id)
                ->where('selectedUser.id', $subordinate->id)
                ->where('selectedUser.name', 'Subordinate Bob')
                ->where('initialEvents', fn ($events) => collect($events)->pluck('title')->contains('Bob Review Sync'))
            );

        // Manager CANNOT view other employees outside their management chain
        $this->actingAs($manager)
            ->get('/calendar?user_id='.$otherEmployee->id)
            ->assertForbidden();

        // Manager fetches subordinate's events JSON endpoint
        $response = $this->actingAs($manager)
            ->getJson('/calendar/events?user_id='.$subordinate->id)
            ->assertOk();

        $this->assertSame($subordinate->id, $response->json('user_id'));
        $eventTitles = collect($response->json('data'))->pluck('title');
        $this->assertContains('Bob Review Sync', $eventTitles);
    }

    public function test_unauthorized_user_cannot_view_another_employees_calendar(): void
    {
        $userA = User::factory()->create(['name' => 'Employee A']);
        $userB = User::factory()->create(['name' => 'Employee B']);

        // User A attempts to view User B's calendar via Inertia
        $this->actingAs($userA)
            ->get('/calendar?user_id='.$userB->id)
            ->assertForbidden();

        // User A attempts to query User B's events via JSON endpoint
        $this->actingAs($userA)
            ->getJson('/calendar/events?user_id='.$userB->id)
            ->assertForbidden();
    }

    public function test_project_lead_only_sees_members_of_their_projects(): void
    {
        $projectLead = User::factory()->create(['name' => 'Lead Charlie']);
        $teamMember = User::factory()->create(['name' => 'Developer Dave']);
        $nonMember = User::factory()->create(['name' => 'Non-member Eve']);

        $project = Project::factory()->create([
            'lead_user_id' => $projectLead->id,
            'owner_user_id' => $projectLead->id,
        ]);

        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $teamMember->id,
            'role' => 'contributor',
        ]);

        // Project lead should have only Developer Dave in viewable users
        $this->actingAs($projectLead)
            ->get('/calendar')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('calendar/index')
                ->has('viewableUsers', 1)
                ->where('viewableUsers.0.id', $teamMember->id)
            );

        // Project lead can view Dave's calendar
        $this->actingAs($projectLead)
            ->get('/calendar?user_id='.$teamMember->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('calendar/index')
                ->where('selectedUserId', $teamMember->id)
            );

        // Project lead CANNOT view Eve's calendar (she is not in their project)
        $this->actingAs($projectLead)
            ->get('/calendar?user_id='.$nonMember->id)
            ->assertForbidden();
    }

    public function test_hr_user_with_employees_view_cannot_view_unmanaged_calendars(): void
    {
        $hrUser = $this->userWithPermissions(['employees.view'], DataScope::All);
        $randomEmployee = User::factory()->create(['name' => 'Random Employee']);

        // Generic HR directory view permission does not grant calendar snooping
        $this->actingAs($hrUser)
            ->get('/calendar?user_id='.$randomEmployee->id)
            ->assertForbidden();
    }

    public function test_company_admin_with_role_permissions_can_view_all_calendars(): void
    {
        $admin = $this->userWithPermissions(['roles.manage_permissions'], DataScope::All);
        $randomEmployee = User::factory()->create(['name' => 'Any Employee']);

        $this->actingAs($admin)
            ->get('/calendar?user_id='.$randomEmployee->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('calendar/index')
                ->where('selectedUserId', $randomEmployee->id)
            );
    }

    public function test_dual_manager_and_project_lead_sees_strict_union(): void
    {
        $leader = User::factory()->create(['name' => 'Dual Leader']);
        $leaderProfile = EmployeeProfile::factory()->create(['user_id' => $leader->id]);

        // 1. Reporting subordinate
        $subordinate = User::factory()->create(['name' => 'Managed Subordinate']);
        EmployeeProfile::factory()->create([
            'user_id' => $subordinate->id,
            'reporting_manager_id' => $leaderProfile->id,
        ]);

        // 2. Project member on led project
        $projectMember = User::factory()->create(['name' => 'Project Member']);
        $project = Project::factory()->create([
            'lead_user_id' => $leader->id,
            'owner_user_id' => $leader->id,
        ]);
        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $projectMember->id,
            'role' => 'contributor',
        ]);

        // 3. Unrelated user
        $unrelated = User::factory()->create(['name' => 'Unrelated User']);

        // Dual leader sees exactly the 2 authorized people (subordinate + project member)
        $this->actingAs($leader)
            ->get('/calendar')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('calendar/index')
                ->has('viewableUsers', 2)
                ->where('viewableUsers.0.id', fn ($id) => in_array($id, [$subordinate->id, $projectMember->id], true))
                ->where('viewableUsers.1.id', fn ($id) => in_array($id, [$subordinate->id, $projectMember->id], true))
            );

        // Leader can view both
        $this->actingAs($leader)->get('/calendar?user_id='.$subordinate->id)->assertOk();
        $this->actingAs($leader)->get('/calendar?user_id='.$projectMember->id)->assertOk();

        // Leader CANNOT view unrelated
        $this->actingAs($leader)->get('/calendar?user_id='.$unrelated->id)->assertForbidden();
    }

    public function test_calendar_loads_activity_with_linked_lead_and_customer(): void
    {
        $user = User::factory()->create();
        $lead = Lead::factory()->create(['first_name' => 'John', 'last_name' => 'Doe']);

        $activity = Activity::factory()->create([
            'owner_id' => $user->id,
            'subject' => 'Call with lead',
            'starts_at' => now()->startOfDay()->addHours(10),
            'due_at' => now()->startOfDay()->addHours(11),
        ]);

        ActivityLink::create([
            'activity_id' => $activity->id,
            'lead_id' => $lead->id,
            'is_primary' => true,
        ]);

        $this->actingAs($user)
            ->get('/calendar')
            ->assertOk();

        $response = $this->actingAs($user)
            ->getJson('/calendar/events?start='.now()->startOfMonth()->toDateString().'&end='.now()->endOfMonth()->toDateString())
            ->assertOk();

        $events = collect($response->json('data'))->keyBy('id');
        $this->assertTrue($events->has('activity_'.$activity->id));
        $this->assertSame('John Doe', $events['activity_'.$activity->id]['meta']['related_name']);
    }
}
