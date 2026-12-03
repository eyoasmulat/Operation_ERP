<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Models\NotificationPreference;
use App\Models\UserMessagingChannel;
use App\Services\Messaging\MessagingManager;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class NotificationPreferenceController extends Controller
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function edit(Request $request): Response
    {
        $user = $request->user();
        $events = $this->dispatcher->configurableEvents();

        $prefs = NotificationPreference::query()
            ->where('user_id', $user->getKey())
            ->get()
            ->groupBy('event_key')
            ->map(fn ($rows) => $rows->pluck('enabled', 'channel'));

        $rows = $events->map(function (array $event) use ($prefs): array {
            $saved = $prefs->get($event['key'], collect());
            $channels = [];

            foreach ((array) config('notifications.channels', ['database', 'mail']) as $channel) {
                $defaultOn = in_array($channel, $event['channels'], true);
                $channels[$channel] = $saved->has($channel) ? (bool) $saved->get($channel) : $defaultOn;
            }

            return [
                'key' => $event['key'],
                'label' => $event['label'],
                'channels' => $channels,
            ];
        });

        $messagingChannels = UserMessagingChannel::query()
            ->where('user_id', $user->getKey())
            ->get()
            ->keyBy('channel');
        $messaging = app(MessagingManager::class);
        $tg = $messagingChannels->get(UserMessagingChannel::CHANNEL_TELEGRAM);
        $wa = $messagingChannels->get(UserMessagingChannel::CHANNEL_WHATSAPP);

        return Inertia::render('notifications/preferences', [
            'events' => $rows,
            'channels' => (array) config('notifications.channels', ['database', 'mail']),
            'critical_note' => 'Critical operational alerts (overdue work, blocked items, document expiry, etc.) always stay on.',
            'messaging' => [
                'send_at' => (string) config('messaging.morning_briefing.send_at', '07:30'),
                'telegram' => [
                    'provider_enabled' => $messaging->isChannelEnabled(UserMessagingChannel::CHANNEL_TELEGRAM),
                    'bot_username' => config('messaging.telegram.bot_username'),
                    'connected' => $tg?->isConnected() ?? false,
                    'handle' => $tg?->display_handle,
                    'daily_briefing_enabled' => (bool) ($tg?->daily_briefing_enabled ?? true),
                ],
                'whatsapp' => [
                    'provider_enabled' => $messaging->isChannelEnabled(UserMessagingChannel::CHANNEL_WHATSAPP),
                    'connected' => $wa?->isConnected() ?? false,
                    'handle' => $wa?->display_handle,
                    'daily_briefing_enabled' => (bool) ($wa?->daily_briefing_enabled ?? true),
                ],
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $allowedEvents = $this->dispatcher->configurableEvents()->pluck('key')->all();
        $allowedChannels = (array) config('notifications.channels', ['database', 'mail']);

        $data = $request->validate([
            'preferences' => ['required', 'array'],
            'preferences.*.event_key' => ['required', 'string', Rule::in($allowedEvents)],
            'preferences.*.channel' => ['required', 'string', Rule::in($allowedChannels)],
            'preferences.*.enabled' => ['required', 'boolean'],
        ]);

        foreach ($data['preferences'] as $row) {
            NotificationPreference::query()->updateOrCreate(
                [
                    'user_id' => $user->getKey(),
                    'event_key' => $row['event_key'],
                    'channel' => $row['channel'],
                ],
                ['enabled' => (bool) $row['enabled']],
            );
        }

        return back()->with('status', 'Notification preferences saved.');
    }
}
