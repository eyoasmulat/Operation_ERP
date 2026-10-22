<?php

namespace Tests\Feature;

use App\Authorization\DataScope;
use App\Models\NotificationEscalationRule;
use App\Models\NotificationPreference;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Notifications\OperationalNotifier;
use App\Services\Notifications\ReminderScanner;
use Database\Seeders\NotificationEscalationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NotificationEventsTest extends TestCase
{
    use RefreshDatabase;

    public function test_task_assignment_notifies_the_assignee(): void
    {
        Notification::fake();

        $actor = User::factory()->create();
        $assignee = User::factory()->create();
        $task = Task::factory()->create([
            'assignee_user_id' => $assignee->id,
            'owner_user_id' => $actor->id,
            'title' => 'Prepare rollout',
        ]);

        app(OperationalNotifier::class)->taskAssigned($task, null, $actor);

        Notification::assertSentTo($assignee, OperationalAlert::class, function (OperationalAlert $notification) use ($assignee): bool {
            return $notification->eventKey === 'task.assigned'
                && str_contains($notification->title, 'assigned')
                && in_array('database', $notification->channels ?? $notification->via($assignee), true);
        });
    }

    public function test_critical_events_ignore_disabled_mail_preference(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        NotificationPreference::query()->create([
            'user_id' => $user->id,
            'event_key' => 'task.overdue',
            'channel' => 'mail',
            'enabled' => false,
        ]);
        NotificationPreference::query()->create([
            'user_id' => $user->id,
            'event_key' => 'task.overdue',
            'channel' => 'database',
            'enabled' => false,
        ]);

        $channels = app(NotificationDispatcher::class)->channelsFor($user, 'task.overdue');

        $this->assertContains('database', $channels);
        $this->assertContains('mail', $channels);
    }

    public function test_reminder_command_runs_cleanly(): void
    {
        $this->artisan('notifications:dispatch-reminders')
            ->assertSuccessful();
    }

    public function test_escalation_seeder_creates_default_rules_when_a_role_exists(): void
    {
        Role::create([
            'name' => 'Administrator',
            'guard_name' => 'web',
            'data_scope' => DataScope::All,
            'is_active' => true,
        ]);

        $this->seed(NotificationEscalationSeeder::class);

        $this->assertGreaterThanOrEqual(1, NotificationEscalationRule::query()->count());
    }

    public function test_reminder_scanner_dedupes_same_day_overdue_task(): void
    {
        Notification::fake();

        $assignee = User::factory()->create();
        Task::factory()->create([
            'assignee_user_id' => $assignee->id,
            'owner_user_id' => $assignee->id,
            'title' => 'Late work',
            'due_date' => now()->subDays(2)->toDateString(),
            'status' => 'in_progress',
        ]);

        $scanner = app(ReminderScanner::class);
        $scanner->run();
        $scanner->run();

        Notification::assertSentToTimes($assignee, OperationalAlert::class, 1);
    }
}
