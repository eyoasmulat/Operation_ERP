<?php

namespace App\Services\Audit;

use App\Authorization\AccessResolver;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Support\Facades\Cache;

/**
 * Raises one alert to everybody holding audit_alerts.manage (in-app; email too for critical ones).
 * The same (rule, key, window) is only ever raised once.
 */
final class AuditAlerter
{
    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
        private readonly AccessResolver $access,
        private readonly ActivityLogAuditTrail $trail,
    ) {}

    /** @param  array<string, mixed>  $details */
    public function raise(string $rule, string $key, int $windowMinutes, string $title, string $body, bool $critical = false, array $details = []): bool
    {
        $windowMinutes = max(1, $windowMinutes);
        $slot = intdiv(now()->timestamp, $windowMinutes * 60);

        if (! Cache::add("audit:alert:{$rule}:{$key}:{$slot}", 1, $windowMinutes * 60)) {
            return false;
        }

        $this->dispatcher->send(
            $critical ? 'audit.alert_critical' : 'audit.alert',
            $this->recipients(),
            $title,
            $body,
            '/audit-logs',
            ['rule' => $rule],
        );

        $this->trail->write(
            action: 'audit.alert_raised',
            subjectType: null,
            subjectId: null,
            after: ['rule' => $rule, 'key' => $key, 'title' => $title, ...$details],
            failClosed: false,
            severity: $critical ? 'critical' : 'warning',
        );

        return true;
    }

    /** @return list<User> */
    public function recipients(): array
    {
        return User::query()
            ->whereNull('deactivated_at')
            ->where(fn ($q) => $q->has('roles')->orHas('permissionGrants'))
            ->get()
            ->filter(fn (User $user) => $this->access->capable($user, 'audit_alerts.manage'))
            ->values()
            ->all();
    }
}
