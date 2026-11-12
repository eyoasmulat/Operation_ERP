<?php

namespace App\Services\Notifications;

use App\Models\NotificationEventSetting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** Company-level enable/disable and recipient roles for each notification event. */
class NotificationEventPolicy
{
    /** Bumped when the cached payload shape changes (never cache Eloquent models). */
    private const CACHE_KEY = 'notification_event_settings.v2';

    public function isEnabled(string $eventKey): bool
    {
        $config = $this->eventConfig($eventKey);

        if ($config === []) {
            return false;
        }

        if ((bool) ($config['critical'] ?? false)) {
            return true;
        }

        $row = $this->settings()->get($eventKey);

        return $row === null ? true : (bool) ($row['enabled'] ?? true);
    }

    /** @return list<string> */
    public function recipientRoles(string $eventKey): array
    {
        $config = $this->eventConfig($eventKey);
        $defaults = array_values((array) ($config['default_recipients'] ?? []));
        $allowed = array_values((array) ($config['available_recipients'] ?? $defaults));
        $row = $this->settings()->get($eventKey);

        $chosen = $row['recipients'] ?? null;

        if (! is_array($chosen) || $chosen === []) {
            $chosen = $defaults;
        }

        return array_values(array_intersect($chosen, $allowed !== [] ? $allowed : $chosen));
    }

    /**
     * @param  array<string, User|list<User>|null>  $candidates  keyed by recipient role
     * @return list<User>
     */
    public function resolveUsers(string $eventKey, array $candidates): array
    {
        $users = [];

        foreach ($this->recipientRoles($eventKey) as $role) {
            $value = $candidates[$role] ?? null;

            if ($value instanceof User) {
                $users[] = $value;
            } elseif (is_array($value)) {
                foreach ($value as $user) {
                    if ($user instanceof User) {
                        $users[] = $user;
                    }
                }
            }
        }

        return collect($users)
            ->filter(fn (User $user): bool => $user->getKey() !== null)
            ->unique(fn (User $user): int|string => $user->getKey())
            ->values()
            ->all();
    }

    /**
     * @param  list<array{event_key: string, enabled: bool, recipients: list<string>}>  $rows
     */
    public function sync(array $rows): void
    {
        foreach ($rows as $row) {
            $key = (string) $row['event_key'];
            $config = $this->eventConfig($key);

            if ($config === []) {
                continue;
            }

            $critical = (bool) ($config['critical'] ?? false);
            $allowed = array_values((array) ($config['available_recipients'] ?? []));
            $recipients = array_values(
                array_intersect((array) ($row['recipients'] ?? []), $allowed)
            );

            if ($recipients === []) {
                $recipients = array_values((array) ($config['default_recipients'] ?? []));
            }

            NotificationEventSetting::query()->updateOrCreate(
                ['event_key' => $key],
                [
                    'enabled' => $critical ? true : (bool) ($row['enabled'] ?? true),
                    'recipients' => $recipients,
                ],
            );
        }

        $this->flush();
    }

    /** @return Collection<int, array<string, mixed>> */
    public function adminCatalog(): Collection
    {
        return collect(config('notifications.events', []))
            ->map(function (array $event, string $key): array {
                $row = $this->settings()->get($key);
                $defaults = array_values((array) ($event['default_recipients'] ?? []));
                $available = array_values((array) ($event['available_recipients'] ?? $defaults));
                $stored = $row['recipients'] ?? null;

                $recipients = is_array($stored) && $stored !== []
                    ? array_values(array_intersect($stored, $available))
                    : $defaults;

                return [
                    'key' => $key,
                    'label' => (string) ($event['label'] ?? $key),
                    'critical' => (bool) ($event['critical'] ?? false),
                    'enabled' => (bool) ($event['critical'] ?? false)
                        ? true
                        : ($row === null ? true : (bool) ($row['enabled'] ?? true)),
                    'recipients' => $recipients,
                    'available_recipients' => $available,
                ];
            })
            ->values();
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget('notification_event_settings');
    }

    /**
     * Cache plain arrays rather than Eloquent models so the payload remains
     * compatible with cache drivers configured to disallow serialized classes.
     *
     * @return Collection<string, array{enabled: bool, recipients: list<string>|null}>
     */
    private function settings(): Collection
    {
        /** @var array<string, array{enabled: bool, recipients: list<string>|null}> $cached */
        $cached = Cache::remember(self::CACHE_KEY, 300, function (): array {
            return NotificationEventSetting::query()
                ->get(['event_key', 'enabled', 'recipients'])
                ->mapWithKeys(fn (NotificationEventSetting $row): array => [
                    $row->event_key => [
                        'enabled' => (bool) $row->enabled,
                        'recipients' => is_array($row->recipients)
                            ? array_values($row->recipients)
                            : null,
                    ],
                ])
                ->all();
        });

        return collect(is_array($cached) ? $cached : []);
    }

    /** @return array<string, mixed> */
    private function eventConfig(string $eventKey): array
    {
        return (array) (config('notifications.events')[$eventKey] ?? []);
    }
}
