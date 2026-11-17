<?php

namespace App\Services\Workflow;

use App\Models\Lead;
use App\Models\StatusTransition;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowEscalation;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

/**
 * Runtime side of the dynamic workflow engine: safe conditions, whitelist actions,
 * transition notifications and escalations. Domain services still own entity-specific rules.
 */
final class WorkflowEngine
{
    public function __construct(
        private readonly SafeConditionEvaluator $conditions,
        private readonly NotificationDispatcher $notifications,
        private readonly WorkflowService $workflows,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  model field values used for conditions
     */
    public function assertTransition(string $type, string $from, string $to, array $attributes): void
    {
        if (! $this->definitionIsLive($type)) {
            return;
        }

        $rule = $this->rule($type, $from, $to);

        if ($rule === null || blank($rule->conditions)) {
            return;
        }

        $config = $this->workflows->type($type);
        $this->conditions->assert(
            (array) $rule->conditions,
            $attributes,
            $config['condition_fields'],
        );
    }

    /**
     * After a successful status change: run whitelist actions, notify, schedule or clear escalations.
     *
     * @param  array<string, mixed>  $context
     */
    public function afterTransition(string $type, Model $entity, string $from, string $to, User $actor, array $context = []): void
    {
        if (! $this->definitionIsLive($type)) {
            $this->resolveEscalations($type, (int) $entity->getKey());

            return;
        }

        $rule = $this->rule($type, $from, $to);

        $this->resolveEscalations($type, (int) $entity->getKey());

        if ($rule !== null) {
            $this->runActions($type, $entity, (array) ($rule->actions ?? []));
            $this->notifyTargets($type, $entity, $actor, (array) ($rule->notify_targets ?? []), 'transition', $from, $to, $context);
            $this->scheduleEscalation($type, $entity, $to, $rule);
        }
    }

    /** @return array{notified: int, failed: int} */
    public function processDueEscalations(): array
    {
        $notified = 0;
        $failed = 0;

        $due = WorkflowEscalation::query()
            ->with('transition')
            ->whereNull('resolved_at')
            ->whereNull('notified_at')
            ->where('due_at', '<=', now())
            ->orderBy('due_at')
            ->limit(200)
            ->get();

        foreach ($due as $escalation) {
            try {
                $entity = $this->findEntity($escalation->entity_type, (int) $escalation->entity_id);

                if ($entity === null || (string) $entity->getAttribute('status') !== $escalation->status_key) {
                    $escalation->forceFill(['resolved_at' => now()])->save();

                    continue;
                }

                if (! $this->definitionIsLive($escalation->entity_type)) {
                    $escalation->forceFill(['resolved_at' => now()])->save();

                    continue;
                }

                $targets = (array) ($escalation->transition?->escalate_targets ?? []);
                $actor = User::query()->find($entity->getAttribute('updated_by')) ?? User::query()->orderBy('id')->first();

                if ($actor === null) {
                    $escalation->forceFill(['notified_at' => now()])->save();
                    $notified++;

                    continue;
                }

                $this->notifyTargets(
                    $escalation->entity_type,
                    $entity,
                    $actor,
                    $targets !== [] ? $targets : ['owner', 'reviewer', 'assignee', 'lead'],
                    'escalation',
                    $escalation->status_key,
                    $escalation->status_key,
                );

                $escalation->forceFill(['notified_at' => now()])->save();
                $notified++;
            } catch (\Throwable) {
                $failed++;
            }
        }

        return ['notified' => $notified, 'failed' => $failed];
    }

    public function definitionIsLive(string $type): bool
    {
        $workflow = Workflow::query()->where('entity_type', $type)->first();

        return $workflow !== null && $workflow->isCurrentlyEffective();
    }

    private function rule(string $type, string $from, string $to): ?StatusTransition
    {
        return StatusTransition::query()
            ->where(['type' => $type, 'from_key' => $from, 'to_key' => $to])
            ->first();
    }

    /** @param  list<string>  $actions */
    private function runActions(string $type, Model $entity, array $actions): void
    {
        if ($actions === []) {
            return;
        }

        $allowed = $this->workflows->type($type)['actions'];
        $dirty = false;

        foreach ($actions as $action) {
            if (! in_array($action, $allowed, true)) {
                continue;
            }

            match ($action) {
                'set_completed_at' => $entity->setAttribute('completed_at', $entity->getAttribute('completed_at') ?? now()),
                'clear_completed_at' => $entity->setAttribute('completed_at', null),
                'set_actual_end_date' => $entity->setAttribute('actual_end_date', $entity->getAttribute('actual_end_date') ?? now()->toDateString()),
                'clear_actual_end_date' => $entity->setAttribute('actual_end_date', null),
                'set_decided_at' => $entity->setAttribute('decided_at', $entity->getAttribute('decided_at') ?? now()),
                'clear_decision' => $entity->forceFill(['decided_at' => null, 'decided_by' => null, 'decision_note' => null]),
                'set_resolved_at' => $entity->setAttribute('resolved_at', $entity->getAttribute('resolved_at') ?? now()),
                'clear_resolved_at' => $entity->setAttribute('resolved_at', null),
                default => null,
            };

            $dirty = true;
        }

        if ($dirty && $entity->isDirty()) {
            $entity->save();
        }
    }

    /**
     * @param  list<string>  $targets
     * @param  array<string, mixed>  $context
     */
    private function notifyTargets(
        string $type,
        Model $entity,
        User $actor,
        array $targets,
        string $kind,
        string $from,
        string $to,
        array $context = [],
    ): void {
        $targets = array_values(array_unique(array_filter($targets)));

        if ($targets === []) {
            return;
        }

        $users = $this->resolveUsers($entity, $targets, $actor);

        if ($users === []) {
            return;
        }

        $label = $this->entityLabel($entity);
        $event = $kind === 'escalation' ? 'workflow.escalation' : 'workflow.transition';
        $title = $kind === 'escalation'
            ? 'Workflow reminder: '.$label
            : 'Status updated: '.$label;
        $body = $kind === 'escalation'
            ? "“{$label}” has been in “{$from}” longer than the configured time."
            : "“{$label}” moved from {$from} to {$to}".($actor->name ? " by {$actor->name}" : '').'.';

        $this->notifications->send(
            $event,
            $users,
            $title,
            $body,
            $this->entityUrl($type, $entity),
            ['entity_type' => $type, 'entity_id' => $entity->getKey(), 'from' => $from, 'to' => $to, ...$context],
            $entity::class,
            $entity->getKey(),
        );
    }

    private function scheduleEscalation(string $type, Model $entity, string $to, StatusTransition $rule): void
    {
        $hours = $rule->escalate_after_hours;

        if ($hours === null || $hours < 1) {
            return;
        }

        WorkflowEscalation::query()->create([
            'entity_type' => $type,
            'entity_id' => $entity->getKey(),
            'status_key' => $to,
            'status_transition_id' => $rule->getKey(),
            'due_at' => now()->addHours($hours),
        ]);
    }

    private function resolveEscalations(string $type, int $entityId): void
    {
        WorkflowEscalation::query()
            ->where('entity_type', $type)
            ->where('entity_id', $entityId)
            ->whereNull('resolved_at')
            ->update(['resolved_at' => now()]);
    }

    /**
     * @param  list<string>  $targets
     * @return list<User>
     */
    private function resolveUsers(Model $entity, array $targets, User $actor): array
    {
        $map = [
            'assignee' => $entity->getAttribute('assignee_user_id') ?? $entity->getAttribute('assigned_to_id'),
            'owner' => $entity->getAttribute('owner_user_id') ?? $entity->getAttribute('owner_id'),
            'reviewer' => $entity->getAttribute('reviewer_user_id'),
            'lead' => $entity->getAttribute('lead_user_id'),
            'organizer' => $entity->getAttribute('organizer_user_id'),
            'uploader' => $entity->getAttribute('uploaded_by'),
            'reporter' => $entity->getAttribute('reporter_user_id'),
            'actor' => $actor->getKey(),
        ];

        $ids = [];

        foreach ($targets as $target) {
            if (! array_key_exists($target, $map) || $map[$target] === null || $map[$target] === '') {
                continue;
            }

            $ids[] = (int) $map[$target];
        }

        if ($ids === []) {
            return [];
        }

        return User::query()->whereIn('id', array_unique($ids))->get()->all();
    }

    private function findEntity(string $type, int $id): ?Model
    {
        $class = $this->workflows->type($type)['model'];

        return $class::query()->find($id);
    }

    private function entityLabel(Model $entity): string
    {
        if ($entity instanceof Lead) {
            $name = trim(($entity->first_name ?? '').' '.($entity->last_name ?? ''));

            return $name ?: ($entity->number ?? 'Lead #'.$entity->getKey());
        }

        foreach (['title', 'name', 'document_number', 'ticket_number'] as $attr) {
            $value = $entity->getAttribute($attr);

            if (filled($value)) {
                return (string) $value;
            }
        }

        return class_basename($entity).' #'.$entity->getKey();
    }

    private function entityUrl(string $type, Model $entity): ?string
    {
        $route = match ($type) {
            'project' => 'projects.show',
            'task' => 'tasks.show',
            'document' => 'documents.show',
            'ticket' => 'tickets.show',
            'meeting' => 'meetings.show',
            'weekly_plan' => 'weekly-plans.show',
            'lead' => 'crm.leads.show',
            default => null,
        };

        if ($route === null || ! Route::has($route)) {
            return null;
        }

        return route($route, $entity, false);
    }
}
