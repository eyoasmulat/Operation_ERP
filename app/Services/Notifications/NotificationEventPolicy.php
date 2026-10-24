<?php

namespace App\Services\Notifications;

use App\Models\NotificationEventSetting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** Company-level enable/disable and recipient roles for each notification event. */
class NotificationEventPolicy
{
    private const CACHE_KEY = 'notification_event_settings';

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

        return $row === null ? true : (bool) $row->enabled;
    }

    /** @return list<string> */
    public function recipientRoles(string $eventKey): array
    {
        $config = $this->eventConfig($eventKey);
        $defaults = array_values((array) ($config['default_recipients'] ?? []));
        $allowed = array_values((array) ($config['available_recipients'] ?? $defaults));
        $row = $this->settings()->get($eventKey);

        $chosen = $row?->recipients;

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
            $recipients = array_values(array_intersect((array) ($row['recipients'] ?? []), $allowed));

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
                $recipients = is_array($row?->recipients) && $row->recipients !== []
                    ? array_values(array_intersect($row->recipients, $available))
                    : $defaults;

                return [
                    'key' => $key,
                    'label' => (string) ($event['label'] ?? $key),
                    'critical' => (bool) ($event['critical'] ?? false),
                    'enabled' => (bool) ($event['critical'] ?? false)
                        ? true
                        : ($row === null ? true : (bool) $row->enabled),
                    'recipients' => $recipients,
                    'available_recipients' => $available,
                ];
            })
            ->values();
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

  /** @return Collection<string, NotificationEventSetting> */
private function settings(): Collection
{
    // Cache plain arrays, not models: config/cache.php sets serializable_classes = false,
    // so cached objects cannot be restored.
    $rows = Cache::remember(self::CACHE_KEY, 300, function (): array {
        return NotificationEventSetting::query()
            ->get()
            ->mapWithKeys(fn (NotificationEventSetting $setting) => [$setting->event_key => $setting->getAttributes()])
            ->all();
    });

    return collect($rows)->map(
        fn (array $attributes) => (new NotificationEventSetting)->newFromBuilder($attributes)
    );
}

    /** @return array<string, mixed> */
    private function eventConfig(string $eventKey): array
    {
        return (array) (config('notifications.events')[$eventKey] ?? []);
    }
}
