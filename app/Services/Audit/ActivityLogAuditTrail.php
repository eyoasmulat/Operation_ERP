<?php

namespace App\Services\Audit;

use App\Models\Concerns\Audited;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * The central audit writer, backed by spatie/laravel-activitylog. It replaces NullAuditTrail, so
 * every service that already reports to AuditTrail::record() is audited without any change.
 */
final class ActivityLogAuditTrail implements AuditTrail
{
    private const ATTRIBUTE_KEY = 'audit.last';

    /** Set when an audit write fails; the alert evaluator reads it. */
    public const WRITE_FAILURE_CACHE_KEY = 'audit:write_failure_at';

    public function record(string $action, Model $subject, ?array $before, ?array $after, ?string $reason, ?User $actor): void
    {
        if ($this->isAlreadyLoggedAutomatically($action, $subject, $reason)) {
            return;
        }

        // Read config outside the write() call so AuditCoverageTest's event scanner does not
        // treat the 'audit.fail_closed' config key as an audit event name.
        $failClosed = (bool) config('audit.fail_closed', true);

        $this->write(
            action: $action,
            subjectType: $subject->getMorphClass(),
            subjectId: $subject->getKey(),
            before: $before,
            after: $after,
            reason: $reason,
            actor: $actor,
            failClosed: $failClosed,
        );
    }

    /**
     * Lower-level entry point for events that do not have a model instance (for example AccessChanged).
     *
     * A null $actor means a system-generated action: the entry is stored without a causer and shown as "System".
     *
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function write(
        string $action,
        ?string $subjectType,
        int|string|null $subjectId,
        ?array $before = null,
        ?array $after = null,
        ?string $reason = null,
        ?User $actor = null,
        bool $failClosed = true,
        ?string $outcome = null,
        ?string $severity = null,
        ?bool $isSensitive = null,
        ?string $retentionClass = null,
    ): void {
        // Strict catalog check first: an unknown event is a programming error and must never be swallowed.
        app(AuditEventRegistry::class)->definition($action);

        $before = $this->normalize($before);
        $after = $this->normalize($after);
        $reason = $this->cleanReason($reason);

        // The same action reported twice in a row for the same record in one request is one entry.
        $fingerprint = md5((string) json_encode([$action, $subjectType, $subjectId, $actor?->getKey(), $before, $after, $reason, $outcome]));
        $subjectKey = $subjectType.':'.$subjectId;
        $last = request()->attributes->get(self::ATTRIBUTE_KEY, []);

        if (($last[$subjectKey] ?? null) === $fingerprint) {
            return;
        }

        try {
            $changes = array_filter(['old' => $before, 'attributes' => $after], fn ($values) => $values !== null);

            $logger = activity(Str::before($action, '.'));

            // Explicit causer first: an unset causer would silently fall back to the signed-in user.
            $actor !== null ? $logger->causedBy($actor) : $logger->causedByAnonymous();

            $logger
                ->event($action)
                ->tap(function ($activity) use ($subjectType, $subjectId, $changes, $reason, $outcome, $severity, $isSensitive, $retentionClass): void {
                    $activity->subject_type = $subjectType;
                    $activity->subject_id = $subjectId;
                    $activity->reason = $reason;

                    // Only explicit values are set here; AuditLog::creating fills the rest from the catalog.
                    foreach (['outcome' => $outcome, 'severity' => $severity, 'is_sensitive' => $isSensitive, 'retention_class' => $retentionClass] as $column => $value) {
                        if ($value !== null) {
                            $activity->{$column} = $value;
                        }
                    }

                    if ($changes !== []) {
                        $activity->attribute_changes = $changes;
                    }
                })
                ->log(Str::headline(Str::after($action, '.')));

            request()->attributes->set(self::ATTRIBUTE_KEY, [...$last, $subjectKey => $fingerprint]);
        } catch (Throwable $e) {
            try {
                Cache::put(self::WRITE_FAILURE_CACHE_KEY, now()->timestamp, 86400);
            } catch (Throwable) {
                //
            }

            Log::critical('Audit log write failed.', [
                'action' => $action,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'actor_id' => $actor?->getKey(),
                'exception' => $e,
            ]);

            if ($failClosed) {
                throw $e;
            }
        }
    }

    private function isAlreadyLoggedAutomatically(string $action, Model $subject, ?string $reason): bool
    {
        if (trim((string) $reason) !== '' || ! in_array(Audited::class, class_uses_recursive($subject), true)) {
            return false;
        }

        $module = method_exists($subject, 'auditModule')
            ? $subject->auditModule()
            : Str::snake(class_basename($subject));

        return in_array($action, [
            "{$module}.created",
            "{$module}.updated",
            "{$module}.deleted",
            "{$module}.restored",
        ], true);
    }

    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    private function normalize(?array $values): ?array
    {
        if ($values === null || $values === []) {
            return null;
        }

        $decoded = json_decode((string) json_encode($values, JSON_PARTIAL_OUTPUT_ON_ERROR), true);

        return is_array($decoded) && $decoded !== [] ? $decoded : null;
    }

    private function cleanReason(?string $reason): ?string
    {
        $reason = trim((string) $reason);

        return $reason === '' ? null : mb_substr($reason, 0, 1000);
    }
}
