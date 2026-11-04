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
use BackedEnum;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ActivityService
{
    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly CrmAuditService $audit,
        private readonly LeadResponseTrackingService $responses,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $participantIds
     */
    public function create(array $data, User $actor, array $participantIds = []): Activity
    {
        $this->assertRelatedExists($data['related_type'], (int) $data['related_id']);

        try {
            return DB::transaction(function () use ($data, $actor, $participantIds) {
                $activity = Activity::query()->create([
                    ...$data,
                    'number' => $this->numbers->next('activity'),
                    'owner_id' => $data['owner_id'] ?? $actor->id,
                ]);

                $activity->participants()->sync(array_values(array_unique($participantIds)));
                $this->audit->record($activity, 'created', $actor);
                $this->responses->recordFromActivity($activity, $actor);

                return $activity;
            });
        } catch (UniqueConstraintViolationException $exception) {
            return $this->resolveDuplicate($data, $participantIds, $actor, $exception);
        }
    }

    /**
     * A repeated or concurrent submission that already holds the idempotency key loses the race on
     * the unique index; after the failed transaction rolled back, hand back the record that won -
     * but only when the actor is allowed to open it and the payload is the one that created it.
     * Unrelated unique violations (for example a number collision) are rethrown untouched.
     *
     * @param  array<string, mixed>  $data
     * @param  list<int>  $participantIds
     */
    private function resolveDuplicate(array $data, array $participantIds, User $actor, UniqueConstraintViolationException $exception): Activity
    {
        $key = $data['idempotency_key'] ?? null;

        if (! filled($key)) {
            throw $exception;
        }

        $existing = Activity::withTrashed()->where('idempotency_key', $key)->first();

        if ($existing === null) {
            throw $exception;
        }

        // Authorization first: without it the response would reveal ownership, deletion state or
        // payload equality of an Activity the actor has no right to open through someone else's key.
        if (! $this->resolvableBy($actor, $existing)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'This idempotency key has already been used.',
            ]);
        }

        if ($existing->trashed()) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'This activity was already created and has since been deleted.',
            ]);
        }

        if ($this->normalizedCreatePayload($data, $participantIds, $actor) !== $this->normalizedActivity($existing)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'This idempotency key was already used for an activity with different data.',
            ]);
        }

        return $existing;
    }

    /** The actor may resolve to an Activity they own, are assigned to, take part in, or can open per policy. */
    private function resolvableBy(User $actor, Activity $activity): bool
    {
        if ($activity->owner_id === $actor->getKey() || $activity->assigned_to_id === $actor->getKey()) {
            return true;
        }

        if ($activity->participants()->whereKey($actor->getKey())->exists()) {
            return true;
        }

        return Gate::forUser($actor)->allows('view', $activity);
    }

    /**
     * Fingerprint of what create() will actually persist (fillable columns plus participants), so a
     * replay carrying the same key but different content is rejected instead of silently resolved.
     *
     * @param  array<string, mixed>  $data
     * @param  list<int>  $participantIds
     * @return array<string, mixed>
     */
    private function normalizedCreatePayload(array $data, array $participantIds, User $actor): array
    {
        return [
            'type' => $this->normalizedEnum($data['type'] ?? null),
            'subject' => $this->normalizedText($data['subject'] ?? null),
            'body' => $this->normalizedText($data['body'] ?? null),
            'status' => $this->normalizedEnum($data['status'] ?? null) ?? ActivityStatus::Open->value,
            'outcome' => $this->normalizedText($data['outcome'] ?? null),
            'due_at' => $this->normalizedDateTime($data['due_at'] ?? null),
            'duration_minutes' => filled($data['duration_minutes'] ?? null) ? (int) $data['duration_minutes'] : null,
            'location' => $this->normalizedText($data['location'] ?? null),
            'related_type' => $this->normalizedEnum($data['related_type'] ?? null),
            'related_id' => (int) ($data['related_id'] ?? 0),
            'owner_id' => filled($data['owner_id'] ?? null) ? (int) $data['owner_id'] : (int) $actor->getKey(),
            'assigned_to_id' => filled($data['assigned_to_id'] ?? null) ? (int) $data['assigned_to_id'] : null,
            'participants' => collect($participantIds)->map(fn ($id) => (int) $id)->unique()->sort()->values()->all(),
        ];
    }

    /**
     * The stored counterpart of normalizedCreatePayload(), built from the persisted Activity.
     *
     * @return array<string, mixed>
     */
    private function normalizedActivity(Activity $activity): array
    {
        return [
            'type' => $activity->type?->value,
            'subject' => $this->normalizedText($activity->subject),
            'body' => $this->normalizedText($activity->body),
            'status' => $activity->status?->value,
            'outcome' => $this->normalizedText($activity->outcome),
            'due_at' => $this->normalizedDateTime($activity->due_at),
            'duration_minutes' => $activity->duration_minutes !== null ? (int) $activity->duration_minutes : null,
            'location' => $this->normalizedText($activity->location),
            'related_type' => $activity->related_type?->value,
            'related_id' => (int) $activity->related_id,
            'owner_id' => (int) $activity->owner_id,
            'assigned_to_id' => $activity->assigned_to_id !== null ? (int) $activity->assigned_to_id : null,
            'participants' => $activity->participants()->pluck('users.id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all(),
        ];
    }

    private function normalizedEnum(mixed $value): ?string
    {
        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        return filled($value) ? (string) $value : null;
    }

    private function normalizedText(mixed $value): ?string
    {
        return filled($value) ? trim((string) $value) : null;
    }

    private function normalizedDateTime(mixed $value): ?string
    {
        return filled($value) ? Carbon::parse($value)->format('Y-m-d H:i:s') : null;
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
            $wasCompleted = $activity->status === ActivityStatus::Completed;

            if (($data['status'] ?? null) === ActivityStatus::Completed && $activity->completed_at === null) {
                $data['completed_at'] = now();
            }

            $activity->update($data);

            if ($participantIds !== null) {
                $activity->participants()->sync(array_values(array_unique($participantIds)));
            }

            $this->audit->record($activity, 'updated', $actor, ['changes' => array_keys($data)]);

            if (! $wasCompleted && $activity->status === ActivityStatus::Completed) {
                $this->responses->recordFromActivity($activity, $actor);
            }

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
