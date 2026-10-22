<?php

namespace Tests\Feature;

use App\Models\EmployeeProfile;
use App\Models\NotificationEventSetting;
use App\Models\Task;
use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Notifications\NotificationEventPolicy;
use App\Services\Notifications\OperationalNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class NotificationPolicyTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_disabled_company_event_does_not_send(): void
    {
        Notification::fake();

        NotificationEventSetting::query()->create([
            'event_key' => 'task.assigned',
            'enabled' => false,
            'recipients' => ['assignee'],
        ]);
        app(NotificationEventPolicy::class)->flush();

        $actor = User::factory()->create();
        $assignee = User::factory()->create();
        $task = Task::factory()->create([
            'assignee_user_id' => $assignee->id,
            'owner_user_id' => $actor->id,
        ]);

        app(OperationalNotifier::class)->taskAssigned($task, null, $actor);

        Notification::assertNothingSent();
    }

    public function test_admin_can_update_company_notification_settings(): void
    {
        $admin = $this->userWithPermissions(['notifications.manage']);

        $this->actingAs($admin)
            ->put(route('notifications.settings.update'), [
                'events' => [
                    [
                        'event_key' => 'task.assigned',
                        'enabled' => false,
                        'recipients' => ['assignee', 'owner'],
                    ],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('notification_event_settings', [
            'event_key' => 'task.assigned',
            'enabled' => 0,
        ]);
    }

    public function test_guest_cannot_open_company_settings(): void
    {
        $this->get(route('notifications.settings.edit'))->assertRedirect(route('login'));
    }

    public function test_user_without_permission_cannot_open_company_settings(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('notifications.settings.edit'))
            ->assertForbidden();
    }

    public function test_critical_events_cannot_be_disabled(): void
    {
        $admin = $this->userWithPermissions(['notifications.manage']);

        $this->actingAs($admin)
            ->put(route('notifications.settings.update'), [
                'events' => [
                    [
                        'event_key' => 'task.overdue',
                        'enabled' => false,
                        'recipients' => ['assignee'],
                    ],
                ],
            ])
            ->assertRedirect();

        $this->assertTrue(app(NotificationEventPolicy::class)->isEnabled('task.overdue'));
        $this->assertDatabaseHas('notification_event_settings', [
            'event_key' => 'task.overdue',
            'enabled' => 1,
        ]);
    }

    public function test_employee_created_notifies_reporting_manager(): void
    {
        Notification::fake();

        $managerUser = User::factory()->create();
        $manager = EmployeeProfile::factory()->create(['user_id' => $managerUser->id]);
        $employee = EmployeeProfile::factory()->create([
            'reporting_manager_id' => $manager->id,
            'full_name' => 'New Hire',
        ]);

        app(OperationalNotifier::class)->employeeCreated($employee);

        Notification::assertSentTo($managerUser, OperationalAlert::class, function (OperationalAlert $n): bool {
            return $n->eventKey === 'employee.created';
        });
    }

    public function test_recipient_policy_limits_who_is_notified(): void
    {
        Notification::fake();

        NotificationEventSetting::query()->create([
            'event_key' => 'task.assigned',
            'enabled' => true,
            'recipients' => ['owner'],
        ]);
        app(NotificationEventPolicy::class)->flush();

        $actor = User::factory()->create();
        $assignee = User::factory()->create();
        $owner = User::factory()->create();
        $task = Task::factory()->create([
            'assignee_user_id' => $assignee->id,
            'owner_user_id' => $owner->id,
        ]);

        app(OperationalNotifier::class)->taskAssigned($task, null, $actor);

        Notification::assertSentTo($owner, OperationalAlert::class);
        Notification::assertNotSentTo($assignee, OperationalAlert::class);
    }
}
