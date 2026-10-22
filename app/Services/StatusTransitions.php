<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class StatusTransitions
{
    /** The first configured status of a type, used for new records. */
    public function initial(string $type): string
    {
        $key = DB::table('statuses')->where('type', $type)->orderBy('sort_order')->value('key');

        if ($key === null) {
            throw new InvalidArgumentException("No statuses are configured for [{$type}].");
        }

        return $key;
    }

    public function exists(string $type, string $key): bool
    {
        return DB::table('statuses')->where('type', $type)->where('key', $key)->exists();
    }

    public function can(string $type, string $from, string $to): bool
    {
        return DB::table('status_transitions')
            ->where('type', $type)
            ->where('from_key', $from)
            ->where('to_key', $to)
            ->exists();
    }

    /**
     * @throws ValidationException when the requested change is not allowed
     */
    public function assertAllowed(string $type, string $from, string $to, string $field = 'status'): void
    {
        if ($from === $to) {
            throw ValidationException::withMessages([$field => 'The record already has this status.']);
        }

        if (! $this->exists($type, $to)) {
            throw ValidationException::withMessages([$field => 'That status does not exist.']);
        }

        if (! $this->can($type, $from, $to)) {
            throw ValidationException::withMessages([
                $field => "Changing the status from {$from} to {$to} is not allowed.",
            ]);
        }
    }

    /**
     * @param array<string, mixed> $values
     *
     * @throws ValidationException
     */
    public function assertRequirements(string $type, string $from, string $to, array $values, ?User $actor = null): void
    {
        $rule = DB::table('status_transitions')
            ->where('type', $type)
            ->where('from_key', $from)
            ->where('to_key', $to)
            ->first();

        if ($rule === null) {
            return;
        }

        if ($actor !== null && filled($rule->required_permission) && ! $actor->can($rule->required_permission)) {
            throw ValidationException::withMessages(['status' => 'You are not authorized for this status transition.']);
        }

        foreach ((array) json_decode((string) ($rule->required_fields ?? '[]'), true) as $field) {
            if (! array_key_exists($field, $values) || blank($values[$field])) {
                throw ValidationException::withMessages([$field => "The {$field} field is required for this status transition."]);
            }
        }
    }

    /** @return Collection<int, object{key: string, label: string}> */
    public function allowedFrom(string $type, string $from): Collection
    {
        return DB::table('status_transitions')
            ->join('statuses', function ($join) {
                $join->on('statuses.type', '=', 'status_transitions.type')
                    ->on('statuses.key', '=', 'status_transitions.to_key');
            })
            ->where('status_transitions.type', $type)
            ->where('status_transitions.from_key', $from)
            ->orderBy('statuses.sort_order')
            ->get(['statuses.key', 'statuses.label']);
    }

    /** @return array<string, string> key => label, in display order */
    public function labels(string $type): array
    {
        return DB::table('statuses')->where('type', $type)->orderBy('sort_order')->pluck('label', 'key')->all();
    }
}
