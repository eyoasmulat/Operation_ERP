<?php

namespace App\Services\Audit;

/** One entry of config/audit_events.php. */
final readonly class AuditEventDefinition
{
    public function __construct(
        public string $event,
        public string $module,
        public string $label,
        public string $severity = 'info',
        public bool $sensitive = false,
        public string $retention = 'operational',
    ) {}

    /** @param  array<string, mixed>  $data */
    public static function fromArray(string $event, array $data): self
    {
        return new self(
            event: $event,
            module: (string) ($data['module'] ?? self::moduleFromEvent($event)),
            label: (string) ($data['label'] ?? str($event)->afterLast('.')->headline()->toString()),
            severity: (string) ($data['severity'] ?? 'info'),
            sensitive: (bool) ($data['sensitive'] ?? false),
            retention: (string) ($data['retention'] ?? 'operational'),
        );
    }

    public static function moduleFromEvent(string $event): string
    {
        return str_contains($event, '.') ? substr($event, 0, (int) strpos($event, '.')) : $event;
    }
}
