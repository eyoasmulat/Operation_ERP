<?php

namespace App\Services\Audit;

use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * The event catalog (config/audit_events.php). Every audit event name must be listed there, so
 * module, severity, sensitivity and retention class are decided once, in one place.
 */
final class AuditEventRegistry
{
    /** @var array<string, AuditEventDefinition>|null */
    private ?array $definitions = null;

    /** Prefix rules used for events that are not in the catalog yet (production only, with a warning). */
    private const SECURITY_PREFIXES = ['auth.', 'role.', 'grant.', 'cross_unit_access.', 'resource_share.', 'unit_role.', 'account.', 'user.', 'audit.', 'security.'];

    private const HR_PREFIXES = ['employee', 'leave', 'performance', 'attendance'];

    public function has(string $event): bool
    {
        return isset($this->all()[$event]);
    }

    /**
     * Strict lookup for code that writes an event. An unknown event is a programming error:
     * it throws in local/testing and falls back to prefix defaults (with a warning) in production.
     */
    public function definition(string $event): AuditEventDefinition
    {
        $definition = $this->all()[$event] ?? null;

        if ($definition !== null) {
            return $definition;
        }

        if (app()->environment(['local', 'testing'])) {
            throw new InvalidArgumentException("Audit event [{$event}] is not in config/audit_events.php. Add it to the catalog.");
        }

        Log::warning('Unknown audit event; using prefix defaults.', ['event' => $event]);

        return $this->derived($event);
    }

    /** Never throws: used by the model hook so automatic (model) history can never break a save. */
    public function resolve(string $event): AuditEventDefinition
    {
        return $this->all()[$event] ?? $this->derived($event);
    }

    /** @return array<string, AuditEventDefinition> */
    public function all(): array
    {
        if ($this->definitions === null) {
            $this->definitions = [];

            foreach ((array) config('audit_events', []) as $event => $data) {
                $this->definitions[(string) $event] = AuditEventDefinition::fromArray((string) $event, (array) $data);
            }
        }

        return $this->definitions;
    }

    public function flush(): void
    {
        $this->definitions = null;
    }

    private function derived(string $event): AuditEventDefinition
    {
        $retention = match (true) {
            in_array($event, ['auth.login', 'auth.logout'], true) => 'access_noise',
            $this->startsWithAny($event, self::SECURITY_PREFIXES) => 'security',
            $this->startsWithAny($event, self::HR_PREFIXES) => 'hr',
            default => 'operational',
        };

        return new AuditEventDefinition(
            event: $event,
            module: AuditEventDefinition::moduleFromEvent($event),
            label: str($event)->afterLast('.')->headline()->toString(),
            retention: $retention,
        );
    }

    /** @param  list<string>  $prefixes */
    private function startsWithAny(string $event, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($event, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
