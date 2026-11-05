<?php

namespace App\Services\Crm;

use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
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

    public function scheduleFor(Model $record, string $event, User $actor): void
    {
        $entity = $this->entityType($record);

        $rules = FollowUpRule::query()
            ->where('is_active', true)
            ->where('trigger_entity', $entity)
            ->where('trigger_event', $event)
            ->get();

        foreach ($rules as $rule) {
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
                'owner_id' => $actor->id,
                'assigned_to_id' => $actor->id,
                'idempotency_key' => $key,
            ], $actor);
        }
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
