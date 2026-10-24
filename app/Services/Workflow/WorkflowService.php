<?php

namespace App\Services\Workflow;

use App\Authorization\PermissionRegistry;
use App\Models\Project;
use App\Models\StatusTransition;
use App\Models\Task;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Administration of status workflows: which moves are allowed and what each move requires.
 * The rules themselves are enforced where the status changes (ProjectService / TaskService).
 */
final class WorkflowService
{
    /** Status types an administrator can configure, with the fields a transition may require. */
    public const TYPES = [
        'project' => [
            'label' => 'Projects',
            'model' => Project::class,
            'completed' => 'projects.statuses.completed',
            'fields' => ['reason', 'lead_user_id'],
        ],
        'task' => [
            'label' => 'Tasks',
            'model' => Task::class,
            'completed' => 'tasks.statuses.completed',
            'fields' => ['reason', 'reviewer_user_id', 'assignee_user_id', 'expected_output'],
        ],
    ];

    public function __construct(
        private readonly AuditTrail $audit,
        private readonly PermissionRegistry $registry,
    ) {}

    /**
     * Creates the move, or changes what an existing move requires.
     *
     * @param  list<string>  $fields
     */
    public function saveTransition(string $type, string $from, string $to, array $fields, ?string $permission, User $actor): StatusTransition
    {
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

        return DB::transaction(function () use ($type, $from, $to, $fields, $permission, $actor): StatusTransition {
            $existing = StatusTransition::query()->where(['type' => $type, 'from_key' => $from, 'to_key' => $to])->first();
            $before = $existing === null ? null : ['required_fields' => $existing->required_fields, 'required_permission' => $existing->required_permission];

            $transition = $existing ?? new StatusTransition(['type' => $type, 'from_key' => $from, 'to_key' => $to]);
            $transition->required_fields = $fields === [] ? null : $fields;
            $transition->required_permission = $permission;
            $transition->save();

            $this->audit->record(
                $existing === null ? 'workflow.transition_added' : 'workflow.transition_changed',
                $transition,
                $before,
                ['type' => $type, 'from' => $from, 'to' => $to, 'required_fields' => $fields, 'required_permission' => $permission],
                null,
                $actor,
            );

            return $transition;
        });
    }

    /**
     * Removes a move. Refuses to remove the only way into "completed", and asks for confirmation before
     * leaving a status that still holds records with no way out.
     */
    public function deleteTransition(string $type, StatusTransition $transition, bool $confirmed, User $actor): void
    {
        $config = $this->type($type);

        if ($transition->type !== $type) {
            throw ValidationException::withMessages(['transition' => 'That move belongs to another workflow.']);
        }

        $completed = (string) config($config['completed']);

        if ($transition->to_key === $completed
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

            $this->audit->record('workflow.transition_removed', $transition, ['type' => $type, 'from' => $transition->from_key, 'to' => $transition->to_key], ['records_without_exit' => $stuck], null, $actor);
        });
    }

    /** Only the label can change: keys are referenced by code and by stored records. */
    public function renameStatus(string $type, string $key, string $label, User $actor): void
    {
        $this->type($type);
        $label = trim($label);

        if ($label === '') {
            throw ValidationException::withMessages(['label' => 'A status needs a name.']);
        }

        $row = DB::table('statuses')->where(['type' => $type, 'key' => $key])->first();

        if ($row === null) {
            throw ValidationException::withMessages(['label' => 'That status does not exist.']);
        }

        DB::table('statuses')->where('id', $row->id)->update(['label' => $label, 'updated_at' => now()]);

        $this->audit->record('workflow.status_renamed', new StatusTransition(['type' => $type, 'from_key' => $key]), ['label' => $row->label], ['label' => $label], null, $actor);
    }

    public function recordsIn(string $type, string $key): int
    {
        $model = $this->type($type)['model'];

        return $model::query()->where('status', $key)->count();
    }

    /** @return array{label: string, model: class-string, completed: string, fields: list<string>} */
    public function type(string $type): array
    {
        return self::TYPES[$type] ?? throw ValidationException::withMessages(['type' => 'Unknown workflow.']);
    }
}
