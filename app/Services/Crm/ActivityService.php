<?php

namespace App\Services\Crm;

use App\Enums\ActivityStatus;
use App\Enums\CrmEntityType;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ActivityService
{
    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly CrmAuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $participantIds
     */
    public function create(array $data, User $actor, array $participantIds = []): Activity
    {
        $this->assertRelatedExists($data['related_type'], (int) $data['related_id']);

        if (! empty($data['idempotency_key'])) {
            $existing = Activity::query()->where('idempotency_key', $data['idempotency_key'])->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($data, $actor, $participantIds) {
            $activity = Activity::query()->create([
                ...$data,
                'number' => $this->numbers->next('activity'),
                'owner_id' => $data['owner_id'] ?? $actor->id,
            ]);

            $activity->participants()->sync(array_values(array_unique($participantIds)));
            $this->audit->record($activity, 'created', $actor);

            return $activity;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>|null  $participantIds
     */
    public function update(Activity $activity, array $data, User $actor, ?array $participantIds = null): Activity
    {
        if (isset($data['related_type'], $data['related_id'])) {
            $this->assertRelatedExists($data['related_type'], (int) $data['related_id']);
        }

        return DB::transaction(function () use ($activity, $data, $actor, $participantIds) {
            if (($data['status'] ?? null) === ActivityStatus::Completed && $activity->completed_at === null) {
                $data['completed_at'] = now();
            }

            $activity->update($data);

            if ($participantIds !== null) {
                $activity->participants()->sync(array_values(array_unique($participantIds)));
            }

            $this->audit->record($activity, 'updated', $actor, ['changes' => array_keys($data)]);

            return $activity->refresh();
        });
    }

    public function complete(Activity $activity, User $actor): Activity
    {
        return $this->update($activity, [
            'status' => ActivityStatus::Completed,
            'completed_at' => now(),
        ], $actor);
    }

    private function assertRelatedExists(CrmEntityType|string $type, int $id): void
    {
        $entity = $type instanceof CrmEntityType ? $type : CrmEntityType::from($type);
        $class = match ($entity) {
            CrmEntityType::Lead => Lead::class,
            CrmEntityType::Contact => Contact::class,
            CrmEntityType::Organization => Organization::class,
            CrmEntityType::Customer => Customer::class,
            CrmEntityType::Opportunity => Opportunity::class,
        };

        if (! $class::query()->whereKey($id)->exists()) {
            throw ValidationException::withMessages([
                'related_id' => 'The selected record does not exist or is not accessible.',
            ]);
        }
    }
}
