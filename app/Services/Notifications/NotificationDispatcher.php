<?php

namespace App\Services\Notifications;

use App\Jobs\Messaging\SendExternalChannelMessageJob;
use App\Models\NotificationDispatch;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Models\UserMessagingChannel;
use App\Notifications\OperationalAlert;
use Illuminate\Support\Collection;

class NotificationDispatcher
{
    public function __construct(private readonly NotificationEventPolicy $policy) {}

    /**
     * @param  iterable<int, User|null>  $recipients
     * @param  array<string, mixed>  $meta
     */
    public function send(
        string $eventKey,
        iterable $recipients,
        string $title,
        string $body,
        ?string $url = null,
        array $meta = [],
        ?string $subjectType = null,
        int|string|null $subjectId = null,
        ?string $dedupeKey = null,
        int $escalationLevel = 0,
    ): void {
        if (! $this->policy->isEnabled($eventKey)) {
            return;
        }

        $users = $this->uniqueUsers($recipients);

        if ($users->isEmpty()) {
            return;
        }

        foreach ($users as $user) {
            if ($dedupeKey !== null && $this->alreadyDispatched($dedupeKey, $user->getKey())) {
                continue;
            }

            $channels = $this->channelsFor($user, $eventKey);

            if ($channels === []) {
                continue;
            }

            $externalAllowed = (array) config('notifications.external_channels', ['telegram', 'whatsapp']);
            $builtinChannels = array_values(array_diff($channels, $externalAllowed));
            $externalChannels = array_values(array_intersect($channels, $externalAllowed));

            if ($builtinChannels !== []) {
                $user->notify(new OperationalAlert(
                    eventKey: $eventKey,
                    title: $title,
                    body: $body,
                    url: $url,
                    meta: $meta,
                    channels: $builtinChannels,
                ));
            }

            if ($externalChannels !== []) {
                $connectedChannels = UserMessagingChannel::query()
                    ->where('user_id', $user->getKey())
                    ->whereIn('channel', $externalChannels)
                    ->whereNotNull('verified_at')
                    ->whereNotNull('external_id')
                    ->pluck('channel')
                    ->all();

                foreach ($connectedChannels as $extChannel) {
                    SendExternalChannelMessageJob::dispatch(
                        userId: (int) $user->getKey(),
                        channel: (string) $extChannel,
                        title: $title,
                        body: $body,
                        url: $url,
                    )->afterCommit();
                }
            }

            if ($dedupeKey !== null && $subjectType !== null && $subjectId !== null) {
                NotificationDispatch::query()->create([
                    'event_key' => $eventKey,
                    'subject_type' => $subjectType,
                    'subject_id' => (int) $subjectId,
                    'user_id' => $user->getKey(),
                    'dedupe_key' => $this->userDedupeKey($dedupeKey, $user->getKey()),
                    'escalation_level' => $escalationLevel,
                    'dispatched_at' => now(),
                ]);
            }
        }
    }

    /** @return list<string> */
    public function channelsFor(User $user, string $eventKey): array
    {
        $config = (array) (config('notifications.events')[$eventKey] ?? []);
        $defaults = array_values(array_intersect(
            (array) ($config['channels'] ?? ['database']),
            (array) config('notifications.channels', ['database', 'mail']),
        ));
        $critical = (bool) ($config['critical'] ?? false);

        if ($critical) {
            return $defaults !== [] ? $defaults : ['database'];
        }

        $prefs = NotificationPreference::query()
            ->where('user_id', $user->getKey())
            ->where('event_key', $eventKey)
            ->get()
            ->keyBy('channel');

        if ($prefs->isEmpty()) {
            return $defaults;
        }

        $enabled = [];

        foreach ($defaults as $channel) {
            $pref = $prefs->get($channel);

            if ($pref === null || $pref->enabled) {
                $enabled[] = $channel;
            }
        }

        foreach ($prefs as $channel => $pref) {
            if ($pref->enabled && ! in_array($channel, $enabled, true) && in_array($channel, (array) config('notifications.channels'), true)) {
                $enabled[] = $channel;
            }
        }

        return array_values($enabled);
    }

    public function isCritical(string $eventKey): bool
    {
        return (bool) (config('notifications.events')[$eventKey]['critical'] ?? false);
    }

    /** @return Collection<int, array{key: string, label: string, critical: bool, channels: list<string>}> */
    public function configurableEvents(): Collection
    {
        return collect(config('notifications.events', []))
            ->filter(fn (array $event): bool => ! ($event['critical'] ?? false))
            ->map(fn (array $event, string $key): array => [
                'key' => $key,
                'label' => (string) ($event['label'] ?? $key),
                'critical' => false,
                'channels' => array_values((array) ($event['channels'] ?? ['database'])),
            ])
            ->values();
    }

    private function alreadyDispatched(string $dedupeKey, int|string $userId): bool
    {
        return NotificationDispatch::query()
            ->where('dedupe_key', $this->userDedupeKey($dedupeKey, $userId))
            ->exists();
    }

    private function userDedupeKey(string $dedupeKey, int|string $userId): string
    {
        return $dedupeKey.':u'.$userId;
    }

    /**
     * @param  iterable<int, User|null>  $recipients
     * @return Collection<int, User>
     */
    private function uniqueUsers(iterable $recipients): Collection
    {
        return collect($recipients)
            ->filter(fn ($user): bool => $user instanceof User && $user->getKey() !== null)
            ->unique(fn (User $user): int|string => $user->getKey())
            ->values();
    }
}
