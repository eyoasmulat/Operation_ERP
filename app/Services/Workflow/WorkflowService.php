<?php

namespace App\Services\Workflow;

use App\Authorization\PermissionRegistry;
use App\Models\BusinessDocument;
use App\Models\Lead;
use App\Models\Lookup;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\Status;
use App\Models\StatusTransition;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Models\Workflow;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Administration of status workflows: definitions, allowed moves, and what each move requires.
 * Runtime enforcement lives in StatusTransitions + WorkflowEngine; domain services keep entity rules.
 */
final class WorkflowService
{
    /**
     * Status types an administrator can configure.
     *
     * @var array<string, array{
     *     label: string,
     *     model: class-string,
     *     completed: string,
     *     fields: list<string>,
     *     permission_modules: list<string>,
     *     condition_fields: list<string>,
     *     notify_targets: list<string>,
     *     actions: list<string>
     * }>
     */
    public const TYPES = [
        'project' => [
            'label' => 'Projects',
            'model' => Project::class,
            'completed' => 'projects.statuses.completed',
            'fields' => ['reason', 'lead_user_id'],
            'permission_modules' => ['projects'],
            'condition_fields' => ['lead_user_id', 'organizational_unit_id'],
            'notify_targets' => ['lead', 'owner', 'actor'],
            'actions' => ['set_actual_end_date', 'clear_actual_end_date'],
        ],
        'task' => [
            'label' => 'Tasks',
            'model' => Task::class,
            'completed' => 'tasks.statuses.completed',
            'fields' => ['reason', 'reviewer_user_id', 'assignee_user_id', 'expected_output'],
            'permission_modules' => ['tasks', 'projects'],
            'condition_fields' => ['assignee_user_id', 'reviewer_user_id', 'priority', 'expected_output'],
            'notify_targets' => ['assignee', 'owner', 'reviewer', 'actor'],
            'actions' => ['set_completed_at', 'clear_completed_at'],
        ],
        'document' => [
            'label' => 'Documents',
            'model' => BusinessDocument::class,
            'completed' => 'documents.statuses.approved',
            'fields' => ['reason', 'reviewer_user_id'],
            'permission_modules' => ['documents'],
            'condition_fields' => ['reviewer_user_id', 'document_type', 'confidentiality', 'owner_id'],
            'notify_targets' => ['owner', 'reviewer', 'uploader', 'actor'],
            'actions' => ['set_decided_at', 'clear_decision'],
        ],
        'ticket' => [
            'label' => 'Tickets',
            'model' => Ticket::class,
            'completed' => 'tickets.statuses.resolved.0',
            'fields' => ['reason', 'owner_user_id', 'reviewer_user_id'],
            'permission_modules' => ['tickets'],
            'condition_fields' => ['owner_user_id', 'reviewer_user_id', 'priority', 'severity'],
            'notify_targets' => ['owner', 'reporter', 'reviewer', 'actor'],
            'actions' => ['set_resolved_at', 'clear_resolved_at'],
        ],
        'bpo_ticket' => [
            'label' => 'BPO & Service Desk Tickets',
            'model' => Ticket::class,
            'completed' => 'tickets.statuses.closed.0',
            'fields' => ['reason', 'owner_user_id', 'reviewer_user_id'],
            'permission_modules' => ['tickets'],
            'condition_fields' => ['owner_user_id', 'reviewer_user_id', 'priority', 'severity'],
            'notify_targets' => ['owner', 'reporter', 'reviewer', 'actor'],
            'actions' => ['set_resolved_at', 'clear_resolved_at'],
        ],
        'meeting' => [
            'label' => 'Meetings',
            'model' => Meeting::class,
            'completed' => 'meetings.statuses.closed.0',
            'fields' => ['reason'],
            'permission_modules' => ['meetings'],
            'condition_fields' => ['organizer_user_id', 'organizational_unit_id'],
            'notify_targets' => ['organizer', 'actor'],
            'actions' => [],
        ],
        'weekly_plan' => [
            'label' => 'Weekly plans',
            'model' => WeeklyPlan::class,
            'completed' => 'weekly_plans.statuses.closed.0',
            'fields' => ['reason', 'reviewer_user_id'],
            'permission_modules' => ['weekly_plans'],
            'condition_fields' => ['reviewer_user_id', 'organizational_unit_id'],
            'notify_targets' => ['owner', 'reviewer', 'actor'],
            'actions' => [],
        ],
        'lead' => [
            'label' => 'Leads',
            'model' => Lead::class,
            'completed' => 'crm.leads.statuses.converted',
            'fields' => ['reason', 'disqualification_reason', 'qualification_notes', 'owner_id', 'assigned_to_id'],
            'permission_modules' => ['crm_leads'],
            'condition_fields' => ['owner_id', 'assigned_to_id', 'source_id'],
            'notify_targets' => ['owner', 'assignee', 'actor'],
            'actions' => [],
        ],
    ];

    public function __construct(
        private readonly AuditTrail $audit,
        private readonly PermissionRegistry $registry,
        private readonly SafeConditionEvaluator $conditions,
    ) {}

    /** @return list<string> */
    public static function typeKeys(): array
    {
        return array_keys(self::TYPES);
    }

    public function definition(string $type): Workflow
    {
        $this->type($type);

        return Workflow::query()->firstOrCreate(
            ['entity_type' => $type],
            [
                'name' => self::TYPES[$type]['label'].' workflow',
                'description' => null,
                'version' => 1,
                'trigger' => 'status_change',
                'is_active' => true,
            ],
        );
    }

    /**
     * @param  array{name: string, description?: ?string, trigger?: string, is_active: bool, effective_from?: ?string, effective_to?: ?string}  $data
     */
    public function saveDefinition(string $type, array $data, User $actor): Workflow
    {
        $this->type($type);

        return DB::transaction(function () use ($type, $data, $actor): Workflow {
            $workflow = $this->definition($type);
            $before = $workflow->only(['name', 'description', 'version', 'trigger', 'is_active', 'effective_from', 'effective_to']);

            $workflow->fill([
                'name' => trim($data['name']),
                'description' => isset($data['description']) ? (trim((string) $data['description']) ?: null) : $workflow->description,
                'trigger' => $data['trigger'] ?? 'status_change',
                'is_active' => (bool) $data['is_active'],
                'effective_from' => $data['effective_from'] ?? null,
                'effective_to' => $data['effective_to'] ?? null,
                'version' => $workflow->version + 1,
            ]);
            $workflow->save();

            $this->audit->record(
                'workflow.definition_updated',
                $workflow,
                $before,
                $workflow->only(['name', 'description', 'version', 'trigger', 'is_active', 'effective_from', 'effective_to']),
                null,
                $actor,
            );

            return $workflow;
        });
    }

    /**
     * Creates the move, or changes what an existing move requires.
     *
     * @param  list<string>  $fields
     * @param  list<array{field: string, op: string, value?: mixed}>|null  $conditions
     * @param  list<string>|null  $notifyTargets
     * @param  list<string>|null  $escalateTargets
     * @param  list<string>|null  $actions
     */
    public function saveTransition(
        string $type,
        string $from,
        string $to,
        array $fields,
        ?string $permission,
        User $actor,
        ?array $conditions = null,
        ?array $notifyTargets = null,
        ?int $escalateAfterHours = null,
        ?array $escalateTargets = null,
        ?array $actions = null,
    ): StatusTransition {
        $config = $this->type($type);
        $keys = DB::table('statuses')->where('type', $type)->pluck('key')->all();

        foreach (['from_key' => $from, 'to_key' => $to] as $field => $key) {
            if (! in_array($key, $keys, true)) {
                throw ValidationException::withMessages([$field => 'That status does not exist.']);
            }
        }

        if ($from === $to) {
            throw ValidationException::withMessages(['to_key' => 'A status cannot move to itself.']);
        }

        $fields = array_values(array_unique($fields));

        if (array_diff($fields, $config['fields']) !== []) {
            throw ValidationException::withMessages(['required_fields' => 'Unknown required field. Allowed: '.implode(', ', $config['fields']).'.']);
        }

        $permission = $permission === '' ? null : $permission;

        if ($permission !== null && ! in_array($permission, $this->registry->names(), true)) {
            throw ValidationException::withMessages(['required_permission' => 'Unknown permission.']);
        }

        $normalizedConditions = $this->conditions->normalize($conditions ?? [], $config['condition_fields']);
        $notifyTargets = $this->normalizeList($notifyTargets, $config['notify_targets'], 'notify_targets');
        $escalateTargets = $this->normalizeList($escalateTargets, $config['notify_targets'], 'escalate_targets');
        $actions = $this->normalizeList($actions, $config['actions'], 'actions');

        if ($escalateAfterHours !== null && $escalateAfterHours < 1) {
            throw ValidationException::withMessages(['escalate_after_hours' => 'Escalation hours must be at least 1, or empty.']);
        }

        if ($escalateAfterHours !== null && $escalateTargets === []) {
            throw ValidationException::withMessages(['escalate_targets' => 'Choose who should be reminded when the review times out.']);
        }

        return DB::transaction(function () use ($type, $from, $to, $fields, $permission, $actor, $normalizedConditions, $notifyTargets, $escalateAfterHours, $escalateTargets, $actions): StatusTransition {
            $existing = StatusTransition::query()->where(['type' => $type, 'from_key' => $from, 'to_key' => $to])->first();
            $before = $existing === null ? null : $existing->only([
                'required_fields', 'required_permission', 'conditions', 'notify_targets',
                'escalate_after_hours', 'escalate_targets', 'actions',
            ]);

            $transition = $existing ?? new StatusTransition(['type' => $type, 'from_key' => $from, 'to_key' => $to]);
            $transition->required_fields = $fields === [] ? null : $fields;
            $transition->required_permission = $permission;
            $transition->conditions = $normalizedConditions === [] ? null : $normalizedConditions;
            $transition->notify_targets = $notifyTargets === [] ? null : $notifyTargets;
            $transition->escalate_after_hours = $escalateAfterHours;
            $transition->escalate_targets = $escalateTargets === [] ? null : $escalateTargets;
            $transition->actions = $actions === [] ? null : $actions;
            $transition->save();

            $definition = $this->definition($type);
            $definition->forceFill(['version' => $definition->version + 1])->save();

            $this->audit->record(
                $existing === null ? 'workflow.transition_added' : 'workflow.transition_changed',
                $transition,
                $before,
                [
                    'type' => $type,
                    'from' => $from,
                    'to' => $to,
                    'required_fields' => $fields,
                    'required_permission' => $permission,
                    'conditions' => $normalizedConditions,
                    'notify_targets' => $notifyTargets,
                    'escalate_after_hours' => $escalateAfterHours,
                    'escalate_targets' => $escalateTargets,
                    'actions' => $actions,
                    'workflow_version' => $definition->version,
                ],
                null,
                $actor,
            );

            return $transition;
        });
    }

    /**
     * Removes a move. Refuses to remove the only way into the terminal status, and asks for confirmation before
     * leaving a status that still holds records with no way out.
     */
    public function deleteTransition(string $type, StatusTransition $transition, bool $confirmed, User $actor): void
    {
        $config = $this->type($type);

        if ($transition->type !== $type) {
            throw ValidationException::withMessages(['transition' => 'That move belongs to another workflow.']);
        }

        $completed = $this->terminalKey($config['completed']);

        if ($completed !== null
            && $transition->to_key === $completed
            && StatusTransition::query()->where('type', $type)->where('to_key', $completed)->count() <= 1) {
            throw ValidationException::withMessages(['transition' => 'This is the only way to reach the completed status. Add another move to it first.']);
        }

        $remaining = StatusTransition::query()->where('type', $type)->where('from_key', $transition->from_key)->whereKeyNot($transition->getKey())->count();
        $stuck = $remaining === 0 ? $this->recordsIn($type, $transition->from_key) : 0;

        if ($stuck > 0 && ! $confirmed) {
            throw ValidationException::withMessages(['confirm' => "{$stuck} record(s) are in “{$transition->from_key}” and would have no way to move on. Confirm to delete anyway."]);
        }

        DB::transaction(function () use ($type, $transition, $stuck, $actor): void {
            $transition->delete();

            $definition = $this->definition($type);
            $definition->forceFill(['version' => $definition->version + 1])->save();

            $this->audit->record('workflow.transition_removed', $transition, ['type' => $type, 'from' => $transition->from_key, 'to' => $transition->to_key], ['records_without_exit' => $stuck, 'workflow_version' => $definition->version], null, $actor);
        });
    }

    /**
     * Creates a new status for the given workflow type.
     *
     * @param  array{label: string, key?: ?string, color?: ?string, is_terminal?: bool, is_closed?: bool, requires_reason?: bool, gates_dependencies?: bool}  $data
     */
    public function storeStatus(string $type, array $data, User $actor): Status
    {
        $this->type($type);
        $label = trim($data['label'] ?? '');

        if ($label === '') {
            throw ValidationException::withMessages(['label' => 'A status needs a name.']);
        }

        $key = filled($data['key'] ?? null)
            ? Str::slug($data['key'], '_')
            : Str::slug($label, '_');

        if (DB::table('statuses')->where('type', $type)->where('key', $key)->exists()) {
            throw ValidationException::withMessages(['key' => "A status with the key '{$key}' already exists for this workflow."]);
        }

        $nextSort = (int) DB::table('statuses')->where('type', $type)->max('sort_order') + 1;
        $color = filled($data['color'] ?? null) ? $data['color'] : $this->nextAvailableColor($type);

        $isReopenTarget = (bool) ($data['is_reopen_target'] ?? false);
        if ($isReopenTarget) {
            Status::where('type', $type)->where('is_reopen_target', true)->update(['is_reopen_target' => false]);
        }

        $status = Status::create([
            'type' => $type,
            'key' => $key,
            'label' => $label,
            'color' => $color,
            'sort_order' => $nextSort,
            'is_active' => true,
            'is_terminal' => (bool) ($data['is_terminal'] ?? false),
            'is_closed' => (bool) ($data['is_closed'] ?? false),
            'is_resolved' => (bool) ($data['is_resolved'] ?? false),
            'pauses_sla' => (bool) ($data['pauses_sla'] ?? false),
            'is_blocked' => (bool) ($data['is_blocked'] ?? false),
            'is_reopen_target' => $isReopenTarget,
            'requires_reason' => (bool) ($data['requires_reason'] ?? false),
            'gates_dependencies' => (bool) ($data['gates_dependencies'] ?? false),
        ]);

        $this->audit->record(
            'workflow.status_created',
            $status,
            null,
            $status->only(['type', 'key', 'label', 'color', 'sort_order']),
            null,
            $actor,
        );

        return $status;
    }

    /**
     * Updates status attributes: label, color, behavioral flags.
     *
     * @param  array{label?: string, color?: ?string, is_terminal?: bool, is_closed?: bool, requires_reason?: bool, gates_dependencies?: bool}  $data
     */
    public function updateStatus(string $type, string $key, array $data, User $actor): Status
    {
        $this->type($type);

        $status = Status::where('type', $type)->where('key', $key)->first();
        if ($status === null) {
            throw ValidationException::withMessages(['key' => 'That status does not exist.']);
        }

        $before = $status->only(['label', 'color', 'is_terminal', 'is_closed', 'is_resolved', 'pauses_sla', 'is_blocked', 'is_reopen_target', 'requires_reason', 'gates_dependencies']);

        if (isset($data['label'])) {
            $label = trim($data['label']);
            if ($label === '') {
                throw ValidationException::withMessages(['label' => 'A status needs a name.']);
            }
            $status->label = $label;
        }

        if (array_key_exists('color', $data) && filled($data['color'])) {
            $status->color = $data['color'];
        }

        if (array_key_exists('is_terminal', $data)) {
            $status->is_terminal = (bool) $data['is_terminal'];
        }

        if (array_key_exists('is_closed', $data)) {
            $status->is_closed = (bool) $data['is_closed'];
        }

        if (array_key_exists('is_resolved', $data)) {
            $status->is_resolved = (bool) $data['is_resolved'];
        }

        if (array_key_exists('pauses_sla', $data)) {
            $status->pauses_sla = (bool) $data['pauses_sla'];
        }

        if (array_key_exists('is_blocked', $data)) {
            $status->is_blocked = (bool) $data['is_blocked'];
        }

        if (array_key_exists('is_reopen_target', $data)) {
            $isReopenTarget = (bool) $data['is_reopen_target'];
            if ($isReopenTarget) {
                Status::where('type', $type)->where('id', '!=', $status->id)->where('is_reopen_target', true)->update(['is_reopen_target' => false]);
            }
            $status->is_reopen_target = $isReopenTarget;
        }

        if (array_key_exists('requires_reason', $data)) {
            $status->requires_reason = (bool) $data['requires_reason'];
        }

        if (array_key_exists('gates_dependencies', $data)) {
            $status->gates_dependencies = (bool) $data['gates_dependencies'];
        }

        $status->save();

        $this->audit->record(
            'workflow.status_updated',
            $status,
            $before,
            $status->only(['label', 'color', 'is_terminal', 'is_closed', 'requires_reason', 'gates_dependencies']),
            null,
            $actor,
        );

        return $status;
    }

    /**
     * Reorders statuses for a workflow type in one transaction.
     *
     * @param  list<string>  $orderedKeys
     */
    public function reorderStatuses(string $type, array $orderedKeys, User $actor): void
    {
        $this->type($type);

        DB::transaction(function () use ($type, $orderedKeys, $actor) {
            $existing = DB::table('statuses')->where('type', $type)->pluck('key')->all();

            foreach ($orderedKeys as $position => $key) {
                if (in_array($key, $existing, true)) {
                    DB::table('statuses')
                        ->where('type', $type)
                        ->where('key', $key)
                        ->update(['sort_order' => $position, 'updated_at' => now()]);
                }
            }

            Status::flushCache($type);

            $this->audit->record(
                'workflow.statuses_reordered',
                $this->definition($type),
                null,
                ['type' => $type, 'ordered_keys' => $orderedKeys],
                null,
                $actor,
            );
        });
    }

    /**
     * Toggles a status's active state.
     */
    public function toggleStatus(string $type, string $key, User $actor): Status
    {
        $this->type($type);

        $status = Status::where('type', $type)->where('key', $key)->first();
        if ($status === null) {
            throw ValidationException::withMessages(['key' => 'That status does not exist.']);
        }

        if ($status->is_active) {
            $activeCount = Status::where('type', $type)->where('is_active', true)->count();
            if ($activeCount <= 1) {
                throw ValidationException::withMessages(['is_active' => 'At least one active status must remain for this workflow.']);
            }
        }

        $status->is_active = ! $status->is_active;
        $status->save();

        $this->audit->record(
            'workflow.status_toggled',
            $status,
            ['is_active' => ! $status->is_active],
            ['is_active' => $status->is_active],
            null,
            $actor,
        );

        return $status;
    }

    /** Backward compatible alias for renameStatus */
    public function renameStatus(string $type, string $key, string $label, User $actor): void
    {
        $this->updateStatus($type, $key, ['label' => $label], $actor);
    }

    public function nextAvailableColor(string $type): string
    {
        $existing = DB::table('statuses')
            ->where('type', $type)
            ->orderBy('sort_order')
            ->pluck('color')
            ->all();

        foreach (Lookup::COLOR_ROTATION as $color) {
            if (! in_array($color, $existing, true)) {
                return $color;
            }
        }

        $index = count($existing) % count(Lookup::COLOR_ROTATION);

        return Lookup::COLOR_ROTATION[$index];
    }

    public function recordsIn(string $type, string $key): int
    {
        $model = $this->type($type)['model'];
        $query = $model::query()->where('status', $key);

        if ($type === 'bpo_ticket') {
            $query->where('workflow_area', Ticket::WORKFLOW_BPO);
        } elseif ($type === 'ticket') {
            $query->where('workflow_area', '!=', Ticket::WORKFLOW_BPO);
        }

        return $query->count();
    }

    /**
     * @return array{
     *     label: string,
     *     model: class-string,
     *     completed: string,
     *     fields: list<string>,
     *     permission_modules: list<string>,
     *     condition_fields: list<string>,
     *     notify_targets: list<string>,
     *     actions: list<string>
     * }
     */
    public function type(string $type): array
    {
        return self::TYPES[$type] ?? throw ValidationException::withMessages(['type' => 'Unknown workflow.']);
    }

    private function terminalKey(string $configPath): ?string
    {
        $value = config($configPath);

        if (is_string($value) && $value !== '') {
            return $value;
        }

        if (is_array($value) && isset($value[0]) && is_string($value[0])) {
            return $value[0];
        }

        // Fallback for paths like tickets.statuses.resolved.0 when config returns nested array via dot.
        $parts = explode('.', $configPath);
        $cursor = config(array_shift($parts) ?? '');

        foreach ($parts as $part) {
            if (! is_array($cursor) || ! array_key_exists($part, $cursor)) {
                return null;
            }
            $cursor = $cursor[$part];
        }

        return is_string($cursor) ? $cursor : (is_array($cursor) && isset($cursor[0]) && is_string($cursor[0]) ? $cursor[0] : null);
    }

    /**
     * @param  list<string>|null  $values
     * @param  list<string>  $allowed
     * @return list<string>
     */
    private function normalizeList(?array $values, array $allowed, string $errorKey): array
    {
        if ($values === null || $values === []) {
            return [];
        }

        $values = array_values(array_unique(array_filter(array_map(
            fn ($v) => is_string($v) ? trim($v) : '',
            $values,
        ), fn (string $v): bool => $v !== '')));

        if (array_diff($values, $allowed) !== []) {
            throw ValidationException::withMessages([$errorKey => 'Unknown option. Allowed: '.implode(', ', $allowed).'.']);
        }

        return $values;
    }
}
