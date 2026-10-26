<?php

namespace App\Models;

use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditEventRegistry;
use App\Services\Audit\AuditRedactor;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Builder;
use LogicException;
use Spatie\Activitylog\Models\Activity;

class AuditLog extends Activity
{
    protected static function booted(): void
    {
        static::creating(function (self $log): void {
            $redactor = app(AuditRedactor::class);

            $changes = $redactor->redact(self::asArray($log->attribute_changes));
            $properties = $redactor->redact(self::asArray($log->properties));

            $log->attribute_changes = $changes === [] ? null : $changes;
            $log->properties = $properties;

            $reason = trim((string) $log->reason);
            $log->reason = $reason === '' ? null : mb_substr($reason, 0, 1000);

            if (blank($log->ip_address) && (! app()->runningInConsole() || app()->runningUnitTests())) {
                $log->ip_address = request()->ip();
            }

            $log->fillContext();
            $log->fillCatalogDefaults();
        });

        static::updating(fn () => throw new LogicException('Audit log entries are immutable.'));
        static::deleting(fn () => throw new LogicException('Audit log entries cannot be deleted.'));
    }

    /** Values passed explicitly are never overwritten. */
    private function fillContext(): void
    {
        foreach (app(AuditContext::class)->attributes() as $column => $value) {
            if ($value !== null && blank($this->getAttribute($column))) {
                $this->setAttribute($column, $value);
            }
        }
    }

    /**
     * Module, severity, sensitivity and retention class come from the event catalog, so entries written
     * by the automatic model history (Audited) are classified exactly like explicit ones.
     */
    private function fillCatalogDefaults(): void
    {
        $attributes = $this->getAttributes();
        $definition = filled($this->event) ? app(AuditEventRegistry::class)->resolve((string) $this->event) : null;

        if (blank($attributes['module'] ?? null)) {
            $this->module = $definition?->module ?? $this->log_name;
        }

        if ($definition === null) {
            return;
        }

        foreach (['severity' => $definition->severity, 'is_sensitive' => $definition->sensitive, 'retention_class' => $definition->retention] as $column => $value) {
            if (! array_key_exists($column, $attributes)) {
                $this->setAttribute($column, $value);
            }
        }
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'is_sensitive' => 'boolean',
            'legal_hold' => 'boolean',
        ]);
    }

    /** @return array<mixed> */
    public static function asArray(mixed $value): array
    {
        if ($value instanceof Arrayable) {
            return $value->toArray();
        }

        if (is_string($value)) {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }

        return is_array($value) ? $value : [];
    }

    /** Blocks bulk updates and deletes such as AuditLog::query()->delete(). */
    public function newEloquentBuilder($query): Builder
    {
        return new class($query) extends Builder
        {
            public function update(array $values): never
            {
                throw new LogicException('Audit log entries are immutable.');
            }

            public function delete(): never
            {
                throw new LogicException('Audit log entries cannot be deleted.');
            }

            public function forceDelete(): never
            {
                throw new LogicException('Audit log entries cannot be deleted.');
            }
        };
    }
}
