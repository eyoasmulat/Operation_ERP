<?php

namespace App\Services\Audit;

use App\Authorization\AccessControlled;
use App\Authorization\AccessResolver;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class AuditLogQuery
{
    public const PERMISSION = 'audit_logs.view';

    public const SENSITIVE_PERMISSION = 'audit_logs.view_sensitive';

    public const SEVERITIES = ['info', 'notice', 'warning', 'critical'];

    public const OUTCOMES = ['success', 'denied', 'failed'];

    public const SOURCES = ['web', 'console', 'queue', 'system'];

    public function __construct(private readonly AccessResolver $access) {}

    /**
     * @param  array<string, mixed>  $filters  user_id, action, module, severity, outcome, subject_type, subject_id,
     *                                         ip, request_id, batch_uuid, source, q, from, to
     * @return Builder<AuditLog>
     */
    public function list(User $user, array $filters): Builder
    {
        $query = $this->visibleTo($user);

        if (! empty($filters['user_id'])) {
            $query->where('causer_type', (new User)->getMorphClass())->where('causer_id', (int) $filters['user_id']);
        }

        if (! empty($filters['action'])) {
            $query->where('event', $filters['action']);
        }

        if (! empty($filters['module'])) {
            $query->where('module', $filters['module']);
        }

        foreach (['severity', 'outcome', 'source', 'request_id', 'batch_uuid'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        if (! empty($filters['ip'])) {
            $query->where('ip_address', $filters['ip']);
        }

        if (! empty($filters['subject_type'])) {
            $class = config("audit.subjects.{$filters['subject_type']}");
            $query->where('subject_type', is_string($class) && class_exists($class) ? (new $class)->getMorphClass() : $filters['subject_type']);

            if (! empty($filters['subject_id'])) {
                $query->where('subject_id', (int) $filters['subject_id']);
            }
        }

        if (! empty($filters['q'])) {
            $like = '%'.addcslashes((string) $filters['q'], '%_\\').'%';
            // PostgreSQL uses ILIKE; SQLite LIKE is already case-insensitive for ASCII.
            $operator = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(fn (Builder $q) => $q->where('description', $operator, $like)->orWhere('event', $operator, $like));
        }

        if (! empty($filters['from'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['from'])->startOfDay());
        }

        if (! empty($filters['to'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['to'])->endOfDay());
        }

        return $this->newestFirst($query->with('causer'));
    }

    /**
     * History of one record. Aborts with 404 for an unknown record type and 403 when the person may
     * not see that record under the normal data-access rules.
     *
     * @return array{0: Builder<AuditLog>, 1: string}
     */
    public function forRecord(User $user, string $type, int $id): array
    {
        $class = config("audit.subjects.{$type}");
        abort_if(! is_string($class) || ! class_exists($class), 404);

        $reach = $this->access->reach($user, self::PERMISSION);
        $records = $class::query();

        if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
            $records->withTrashed();
        }

        $record = $records->find($id);

        if ($record === null) {
            // Hard-deleted record: only people who may see every audit entry can still read its history.
            abort_unless($reach->unrestricted, 404);
        } elseif (! $reach->unrestricted) {
            abort_unless($user->can('view', $record) && $reach->covers($record), 403);
        }

        $query = $this->hideSensitiveFrom(AuditLog::query(), $user)
            ->with('causer')
            ->where('subject_type', (new $class)->getMorphClass())
            ->where('subject_id', $id);

        return [$this->newestFirst($query), str($type)->headline().' #'.$id];
    }

    /** One entry, only if the viewer may see it (same scope and sensitivity rules as the list). */
    public function find(User $user, int $id): AuditLog
    {
        return $this->visibleTo($user)->with('causer')->findOrFail($id);
    }

    /** @return array{users: list<array{value: string, label: string}>, modules: list<string>, actions: list<string>, severities: list<string>, outcomes: list<string>, sources: list<string>} */
    public function options(User $user): array
    {
        $visible = $this->visibleTo($user);

        $causerIds = (clone $visible)->where('causer_type', (new User)->getMorphClass())
            ->whereNotNull('causer_id')->distinct()->limit(500)->pluck('causer_id');

        return [
            'users' => User::query()->whereIn('id', $causerIds)->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $u) => ['value' => (string) $u->id, 'label' => $u->name])->values()->all(),
            'modules' => (clone $visible)->whereNotNull('module')->distinct()->orderBy('module')->limit(200)->pluck('module')->all(),
            'actions' => (clone $visible)->whereNotNull('event')->distinct()->orderBy('event')->limit(300)->pluck('event')->all(),
            'severities' => self::SEVERITIES,
            'outcomes' => self::OUTCOMES,
            'sources' => self::SOURCES,
        ];
    }

    public function canSeeSensitive(User $user): bool
    {
        return $user->can(self::SENSITIVE_PERMISSION);
    }

    /**
     * Without a viewer the entry is shown as stored (internal use, such as the export footer checks).
     * With a viewer who lacks audit_logs.view_sensitive, the old/new values and properties of a
     * sensitive entry are masked. Such entries are normally filtered out before they get here.
     *
     * @return array<string, mixed>
     */
    public function present(AuditLog $log, ?User $viewer = null): array
    {
        $redactor = app(AuditRedactor::class);
        $changes = $redactor->redact(AuditLog::asArray($log->attribute_changes));
        $properties = $redactor->redact(AuditLog::asArray($log->properties));
        $alias = array_search($log->subject_type, $this->subjectMorphClasses(), true);
        $mask = $viewer !== null && $this->isSensitiveEntry($log) && ! $this->canSeeSensitive($viewer);
        $module = $log->module ?? $log->log_name;
        $definition = filled($log->event) ? app(AuditEventRegistry::class)->resolve((string) $log->event) : null;

        return [
            'id' => $log->id,
            'created_at' => $log->created_at?->toIso8601String(),
            'actor' => $log->causer_id === null ? 'System' : ($log->causer?->name ?? 'Deleted user #'.$log->causer_id),
            'actor_id' => $log->causer_id,
            'module' => $module,
            'action' => $log->event,
            'label' => $definition?->label ?? $log->description,
            'description' => $log->description,
            'subject' => [
                'type' => $alias !== false ? (string) $alias : class_basename((string) $log->subject_type),
                'id' => $log->subject_id,
                'url' => $alias !== false && $log->subject_id !== null ? route('audit.record', [$alias, $log->subject_id], false) : null,
            ],
            'old' => $mask ? $this->maskValues($changes['old'] ?? null) : ($changes['old'] ?? null),
            'new' => $mask ? $this->maskValues($changes['attributes'] ?? null) : ($changes['attributes'] ?? null),
            'properties' => $properties === [] ? null : ($mask ? $this->maskValues($properties) : $properties),
            'masked' => $mask,
            'reason' => $log->reason,
            'ip_address' => $log->ip_address,
            'severity' => $log->severity ?? 'info',
            'outcome' => $log->outcome ?? 'success',
            'is_sensitive' => (bool) $log->is_sensitive,
            'retention_class' => $log->retention_class ?? 'operational',
            'legal_hold' => (bool) $log->legal_hold,
            'source' => $log->source,
            'request_id' => $log->request_id,
            'batch_uuid' => $log->batch_uuid,
            'route_name' => $log->route_name,
            'http_method' => $log->http_method,
            'user_agent' => $log->user_agent,
        ];
    }

    /** True for entries that only audit_logs.view_sensitive holders may see. */
    public function isSensitiveEntry(AuditLog $log): bool
    {
        return (bool) $log->is_sensitive
            || $log->retention_class === 'security'
            || in_array($log->module ?? $log->log_name, (array) config('audit.sensitive_modules', []), true);
    }

    /** @return Builder<AuditLog> */
    private function visibleTo(User $user): Builder
    {
        return $this->hideSensitiveFrom($this->scopedTo($user), $user);
    }

    /**
     * Sensitive entries (HR, performance, security-class) are invisible to people without
     * audit_logs.view_sensitive: not listed, not counted, not offered in filter options.
     *
     * @param  Builder<AuditLog>  $query
     * @return Builder<AuditLog>
     */
    private function hideSensitiveFrom(Builder $query, User $user): Builder
    {
        if ($this->canSeeSensitive($user)) {
            return $query;
        }

        return $query->where(function (Builder $visible): void {
            $visible->where('is_sensitive', false)
                ->where('retention_class', '!=', 'security')
                ->where(fn (Builder $module) => $module->whereNull('module')->orWhereNotIn('module', (array) config('audit.sensitive_modules', [])));
        });
    }

    /** @return Builder<AuditLog> */
    private function scopedTo(User $user): Builder
    {
        $query = AuditLog::query();
        $reach = $this->access->reach($user, self::PERMISSION);

        if ($reach->unrestricted) {
            return $query;
        }

        if (! $reach->capable || $reach->isDenied()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($user, $reach): void {
            $q->where(fn (Builder $own) => $own->where('causer_type', $user->getMorphClass())->where('causer_id', $user->getKey()));

            foreach ((array) config('audit.subjects', []) as $class) {
                if (! is_subclass_of($class, AccessControlled::class)) {
                    continue;
                }

                $reachable = $reach->constrain($class::query());

                if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
                    $reachable->withTrashed();
                }

                $q->orWhere(fn (Builder $subject) => $subject
                    ->where('subject_type', (new $class)->getMorphClass())
                    ->whereIn('subject_id', $reachable->select((new $class)->getQualifiedKeyName())));
            }
        });
    }

    private function maskValues(mixed $values): mixed
    {
        if (! is_array($values)) {
            return $values === null ? null : (string) config('audit.redacted_value', '[REDACTED]');
        }

        return array_map(fn ($value) => $this->maskValues($value), $values);
    }

    /** @return array<string, string> alias => morph class */
    private function subjectMorphClasses(): array
    {
        return array_map(fn (string $class) => (new $class)->getMorphClass(), (array) config('audit.subjects', []));
    }

    /**
     * @param  Builder<AuditLog>  $query
     * @return Builder<AuditLog>
     */
    private function newestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('created_at')->orderByDesc('id');
    }
}
