<?php

namespace App\Services\Crm;

use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Models\AutomationExecution;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\FollowUpRule;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\User;
use App\Services\Settings\SettingsService;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class FollowUpService
{
    /**
     * @return array<string, list<string>>
     */
    public static function supportedTriggers(): array
    {
        return [
            CrmEntityType::Lead->value => [
                'created',
                'converted',
                'status_changed',
                'status:new',
                'status:contacted',
                'status:qualified',
                'status:unqualified',
            ],
            CrmEntityType::Contact->value => [
                'created',
            ],
            CrmEntityType::Organization->value => [
                'created',
            ],
            CrmEntityType::Customer->value => [
                'created',
            ],
            CrmEntityType::Opportunity->value => [
                'created',
                'stage_changed',
                'won',
                'lost',
            ],
        ];
    }

    public static function defaultDueDays(): int
    {
        if (app()->bound(SettingsService::class)) {
            try {
                return (int) app(SettingsService::class)->get('crm.follow_up_default_due_days');
            } catch (Throwable) {
                // Fall back
            }
        }

        return (int) config('crm.sla.follow_up_default_due_days', 2);
    }

    public function __construct(private readonly ActivityService $activities) {}

    /**
     * Schedule automated follow-up rules for a given entity record and event.
     */
    public function scheduleFor(Model $record, string $event, ?User $actor = null): void
    {
        $entity = $this->entityType($record);
        $resolvedActor = $actor ?? ($record->owner ?? $record->assignedTo ?? User::query()->whereNull('deactivated_at')->first());

        $rules = FollowUpRule::query()
            ->where('is_active', true)
            ->where('trigger_entity', $entity)
            ->where('trigger_event', $event)
            ->with('actions')
            ->get();

        foreach ($rules as $rule) {
            if (! $this->matchesConditions($rule, $record)) {
                continue;
            }

            $statusSlug = $record->status instanceof \BackedEnum ? $record->status->value : ($record->status ?? 'na');
            $triggerEventId = sprintf('%s:%d:%s:%s', $entity->value, $record->getKey(), $event, $statusSlug);

            $execution = AutomationExecution::query()->firstOrCreate(
                [
                    'follow_up_rule_id' => $rule->id,
                    'trigger_event_id' => $triggerEventId,
                ],
                [
                    'entity_type' => $entity->value,
                    'entity_id' => $record->getKey(),
                    'status' => 'pending',
                    'scheduled_at' => ($rule->delay_minutes > 0) ? now()->addMinutes($rule->delay_minutes) : now(),
                    'attempt_count' => 0,
                ]
            );

            // Idempotency: if already completed or running, do not re-run
            if (! $execution->wasRecentlyCreated && in_array($execution->status, ['completed', 'running'], true)) {
                continue;
            }

            if ($rule->delay_minutes <= 0) {
                $this->executeExecution($execution, $rule, $record, $entity, $resolvedActor);
            }
        }
    }

    /**
     * Process all due pending automation executions.
     */
    public function processDueExecutions(): int
    {
        $dueExecutions = AutomationExecution::query()
            ->where('status', 'pending')
            ->where('scheduled_at', '<=', now())
            ->with(['rule.actions'])
            ->get();

        $processed = 0;

        foreach ($dueExecutions as $execution) {
            $rule = $execution->rule;
            if (! $rule || ! $rule->is_active) {
                $execution->update(['status' => 'skipped', 'error_summary' => 'Rule is inactive or missing']);

                continue;
            }

            $modelClass = match ($execution->entity_type) {
                CrmEntityType::Lead->value => Lead::class,
                CrmEntityType::Contact->value => Contact::class,
                CrmEntityType::Organization->value => Organization::class,
                CrmEntityType::Customer->value => Customer::class,
                CrmEntityType::Opportunity->value => Opportunity::class,
                default => null,
            };

            if (! $modelClass) {
                $execution->update(['status' => 'skipped', 'error_summary' => 'Unknown entity class']);

                continue;
            }

            $record = $modelClass::query()->find($execution->entity_id);
            if (! $record) {
                $execution->update(['status' => 'skipped', 'error_summary' => 'Target entity record no longer exists']);

                continue;
            }

            $entity = CrmEntityType::from($execution->entity_type);
            $actor = $record->owner ?? $record->assignedTo ?? User::query()->first();

            $this->executeExecution($execution, $rule, $record, $entity, $actor);
            $processed++;
        }

        return $processed;
    }

    private function executeExecution(
        AutomationExecution $execution,
        FollowUpRule $rule,
        Model $record,
        CrmEntityType $entity,
        ?User $actor
    ): void {
        $execution->update([
            'status' => 'running',
            'started_at' => now(),
            'attempt_count' => $execution->attempt_count + 1,
        ]);

        try {
            $this->executeActions($rule, $record, $entity, $actor);

            $execution->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);
        } catch (Throwable $e) {
            $execution->update([
                'status' => 'failed',
                'error_summary' => $e->getMessage(),
            ]);
        }
    }

    private function executeActions(
        FollowUpRule $rule,
        Model $record,
        CrmEntityType $entity,
        ?User $actor
    ): void {
        $actions = $rule->actions;
        $resolvedActor = $actor ?? User::query()->first();

        if ($actions && $actions->isNotEmpty()) {
            foreach ($actions as $action) {
                $config = $action->action_configuration ?? [];
                $subject = $config['subject'] ?? $rule->activity_subject;
                $days = isset($config['due_days']) ? (int) $config['due_days'] : ($rule->due_days ?: self::defaultDueDays());
                $due = now()->addDays($days)->startOfDay();
                $key = sprintf('followup:%d:%s:%d:%s:%d', $rule->id, $entity->value, $record->getKey(), $due->toDateString(), $action->id);

                $this->activities->create([
                    'type' => ActivityType::FollowUp,
                    'subject' => $subject,
                    'status' => 'open',
                    'due_at' => $due,
                    'related_type' => $entity,
                    'related_id' => $record->getKey(),
                    'owner_id' => $resolvedActor->id,
                    'assigned_to_id' => $resolvedActor->id,
                    'idempotency_key' => $key,
                ], $resolvedActor);
            }
        } else {
            // Legacy action fallback
            $days = $rule->due_days ?: self::defaultDueDays();
            $due = now()->addDays($days)->startOfDay();
            $key = sprintf('followup:%d:%s:%d:%s', $rule->id, $entity->value, $record->getKey(), $due->toDateString());

            $this->activities->create([
                'type' => ActivityType::FollowUp,
                'subject' => $rule->activity_subject,
                'status' => 'open',
                'due_at' => $due,
                'related_type' => $entity,
                'related_id' => $record->getKey(),
                'owner_id' => $resolvedActor->id,
                'assigned_to_id' => $resolvedActor->id,
                'idempotency_key' => $key,
            ], $resolvedActor);
        }
    }

    /**
     * Evaluate JSON conditions against entity attributes.
     */
    private function matchesConditions(FollowUpRule $rule, Model $record): bool
    {
        $conditions = $rule->conditions;
        if (! is_array($conditions) || empty($conditions)) {
            return true;
        }

        foreach ($conditions as $field => $expected) {
            if ($field === 'min_budget') {
                $budget = max(
                    (float) ($record->budget_amount ?? 0),
                    (float) ($record->budget_max ?? 0),
                    (float) ($record->estimated_amount ?? 0)
                );
                if ($budget < (float) $expected) {
                    return false;
                }

                continue;
            }

            if ($field === 'lead_source_id' || $field === 'source_id') {
                if ((string) ($record->source_id ?? '') !== (string) $expected) {
                    return false;
                }

                continue;
            }

            $actual = $record->{$field} ?? null;
            if ($actual instanceof \BackedEnum) {
                $actual = $actual->value;
            }

            if (is_array($expected)) {
                if (! in_array($actual, $expected, true)) {
                    return false;
                }
            } elseif ((string) $actual !== (string) $expected) {
                return false;
            }
        }

        return true;
    }

    private function entityType(Model $record): CrmEntityType
    {
        return match ($record::class) {
            Lead::class => CrmEntityType::Lead,
            Contact::class => CrmEntityType::Contact,
            Organization::class => CrmEntityType::Organization,
            Customer::class => CrmEntityType::Customer,
            Opportunity::class => CrmEntityType::Opportunity,
            default => throw new \InvalidArgumentException('Unsupported follow-up entity.'),
        };
    }
}
