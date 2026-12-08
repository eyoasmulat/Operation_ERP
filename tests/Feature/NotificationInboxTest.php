<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NotificationInboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_view_notifications(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
    }

    public function test_user_can_view_empty_inbox(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('notifications/index')
                ->where('unread_count', 0)
                ->has('notifications.data', 0));
    }

    public function test_user_can_mark_a_notification_read(): void
    {
        $user = User::factory()->create();
        $user->notifyNow(new OperationalAlert(
            eventKey: 'task.assigned',
            title: 'Assigned',
            body: 'You have a task',
            channels: ['database'],
        ));

        $id = $user->fresh()->unreadNotifications()->firstOrFail()->id;

        $this->actingAs($user)
            ->post(route('notifications.read', $id))
            ->assertRedirect();

        $this->assertNotNull($user->fresh()->notifications()->whereKey($id)->first()?->read_at);
    }

    public function test_user_can_mark_all_notifications_read(): void
    {
        $user = User::factory()->create();
        $user->notifyNow(new OperationalAlert('task.assigned', 'One', 'Body', channels: ['database']));
        $user->notifyNow(new OperationalAlert('task.assigned', 'Two', 'Body', channels: ['database']));

        $this->assertSame(2, $user->fresh()->unreadNotifications()->count());

        $this->actingAs($user)
            ->post(route('notifications.read-all'))
            ->assertRedirect();

        $this->assertSame(0, $user->fresh()->unreadNotifications()->count());
    }

    public function test_user_can_update_non_critical_preferences(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('notifications.preferences.edit'))
            ->put(route('notifications.preferences.update'), [
                'preferences' => [
                    ['event_key' => 'task.assigned', 'channel' => 'mail', 'enabled' => false],
                    ['event_key' => 'task.assigned', 'channel' => 'database', 'enabled' => true],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('notification_preferences', [
            'user_id' => $user->id,
            'event_key' => 'task.assigned',
            'channel' => 'mail',
            'enabled' => 0,
        ]);
    }

    public function test_dispatcher_omits_disabled_non_critical_channels(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $user->notificationPreferences()->create([
            'event_key' => 'task.assigned',
            'channel' => 'mail',
            'enabled' => false,
        ]);
        $user->notificationPreferences()->create([
            'event_key' => 'task.assigned',
            'channel' => 'database',
            'enabled' => true,
        ]);

        app(NotificationDispatcher::class)->send(
            'task.assigned',
            [$user],
            'Assigned',
            'Body',
        );

        Notification::assertSentTo($user, OperationalAlert::class, function (OperationalAlert $notification): bool {
            return $notification->channels === ['database'];
        });
    }

    public function test_pulse_endpoint_returns_live_unread_count_and_latest_id_scoped_to_viewer(): void
    {
        $this->getJson(route('notifications.pulse'))->assertUnauthorized();

        $user = User::factory()->create();
        $other = User::factory()->create();

        $other->notifyNow(new OperationalAlert('task.assigned', 'Other', 'Body', channels: ['database']));

        $this->actingAs($user)
            ->getJson(route('notifications.pulse'))
            ->assertOk()
            ->assertExactJson([
                'unread_count' => 0,
                'latest_id' => null,
            ]);

        $user->notifyNow(new OperationalAlert('task.assigned', 'Mine', 'Body', channels: ['database']));
        $latestId = $user->fresh()->notifications()->latest()->value('id');

        $this->actingAs($user)
            ->getJson(route('notifications.pulse'))
            ->assertOk()
            ->assertExactJson([
                'unread_count' => 1,
                'latest_id' => $latestId,
            ]);
    }
}
