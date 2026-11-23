<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class StatusTransitions
{
    public function initial(string $type): string
    {
        $key = DB::table('statuses')
            ->where('type', $type)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->value('key');

        if ($key === null) {
            throw new InvalidArgumentException("No active statuses are configured for [{$type}].");
        }

        return $key;
    }

    public function exists(string $type, string $key): bool
    {
        return DB::table('statuses')
            ->where('type', $type)
            ->where('key', $key)
            ->where('is_active', true)
            ->exists();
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
     * Checks what the configured transition requires: the fields that must be filled and the
     * permission that approves it.
     *
     * $can decides the permission: pass a closure that checks it for the record being changed (so
     * "approve" is judged within the record's reach). Without one, the permission is checked globally.
     *
     * @param  array<string, mixed>  $values  field => value the caller has for this change
     * @param  (callable(string): bool)|null  $can
     *
     * @throws ValidationException
     */
    public function assertRequirements(string $type, string $from, string $to, array $values, ?User $actor = null, ?callable $can = null): void
    {
        $rule = DB::table('status_transitions')
            ->where('type', $type)
            ->where('from_key', $from)
            ->where('to_key', $to)
            ->first();

        if ($rule === null) {
            return;
        }

        if (filled($rule->required_permission)) {
            $allowed = $can !== null
                ? (bool) $can((string) $rule->required_permission)
                : ($actor !== null && $actor->can($rule->required_permission));

            if (($can !== null || $actor !== null) && ! $allowed) {
                throw ValidationException::withMessages(['status' => 'This status change needs approval you do not have ('.$rule->required_permission.').']);
            }
        }

        foreach ((array) json_decode((string) ($rule->required_fields ?? '[]'), true) as $field) {
            if (! array_key_exists($field, $values) || blank($values[$field])) {
                throw ValidationException::withMessages([$field => 'This status change requires: '.str_replace('_', ' ', preg_replace('/_user_id$/', '', $field)).'.']);
            }
        }
    }

    /**
     * What each allowed move out of $from requires, so screens can say so before the person tries.
     *
     * @return array<string, array{required_fields: list<string>, required_permission: string|null}> keyed by target status
     */
    public function requirementsFrom(string $type, string $from): array
    {
        return DB::table('status_transitions')
            ->where('type', $type)
            ->where('from_key', $from)
            ->get(['to_key', 'required_fields', 'required_permission'])
            ->mapWithKeys(fn ($row) => [$row->to_key => [
                'required_fields' => array_values((array) json_decode((string) ($row->required_fields ?? '[]'), true)),
                'required_permission' => $row->required_permission,
            ]])
            ->all();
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
            ->where('statuses.is_active', true)
            ->orderBy('statuses.sort_order')
            ->get(['statuses.key', 'statuses.label']);
    }

    /** @return array<string, string> key => label, in display order */
    public function labels(string $type): array
    {
        return DB::table('statuses')->where('type', $type)->orderBy('sort_order')->pluck('label', 'key')->all();
    }
}
