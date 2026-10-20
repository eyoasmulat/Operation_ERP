<?php

namespace App\Authorization;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;


final class Reach
{
    /**
     * @param  list<int>  $unitIds
     * @param  array<string, list<int>>  $scopeIds
     * @param  list<int>  $excludedUnitIds
     * @param  array<string, list<int>>  $excludedScopeIds
     * @param  array<string, list<int>>  $sharedKeys  morph class => record ids
     */
    public function __construct(
        public readonly bool $capable,
        public readonly bool $unrestricted = false,
        public readonly ?int $ownerUserId = null,
        public readonly array $unitIds = [],
        public readonly array $scopeIds = [],
        public readonly array $excludedUnitIds = [],
        public readonly array $excludedScopeIds = [],
        public readonly array $sharedKeys = [],
        public readonly ?string $deniedReason = null,
    ) {}

    public static function denied(string $reason): self
    {
        return new self(capable: false, deniedReason: $reason);
    }

    public function isDenied(): bool
    {
        return $this->deniedReason !== null;
    }

    public function covers(Model $record): bool
    {
        if ($this->isDenied()) {
            return false;
        }

        // Records without access metadata are only reachable with an unrestricted grant.
        if (! $record instanceof AccessControlled) {
            return $this->unrestricted;
        }

        $unit = $record->accessOrganizationalUnitId();
        $scopes = $record->accessScopes();

        if ($unit !== null && in_array($unit, $this->excludedUnitIds, true)) {
            return false;
        }

        foreach ($this->excludedScopeIds as $type => $ids) {
            $value = $scopes[$type] ?? null;

            if ($value !== null && in_array((int) $value, $ids, true)) {
                return false;
            }
        }

        if (in_array((int) $record->getKey(), $this->sharedKeys[$record->getMorphClass()] ?? [], true)) {
            return true;
        }

        if ($this->unrestricted) {
            return true;
        }

        if ($this->ownerUserId !== null && $record->accessOwnerUserId() === $this->ownerUserId) {
            return true;
        }

        if ($unit !== null && in_array($unit, $this->unitIds, true)) {
            return true;
        }

        foreach ($this->scopeIds as $type => $ids) {
            $value = $scopes[$type] ?? null;

            if ($value !== null && in_array((int) $value, $ids, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function constrain(Builder $query): Builder
    {
        $model = $query->getModel();

        if ($this->isDenied()) {
            return $query->whereRaw('1 = 0');
        }

        if (! $model instanceof AccessControlled) {
            return $this->unrestricted ? $query : $query->whereRaw('1 = 0');
        }

        $columns = $model::accessColumns();
        $unitColumn = isset($columns['unit']) ? $model->qualifyColumn($columns['unit']) : null;
        $ownerColumn = isset($columns['owner']) ? $model->qualifyColumn($columns['owner']) : null;

        // Exclusions first: they apply no matter how the record would otherwise be reached.
        if ($this->excludedUnitIds !== [] && $unitColumn !== null) {
            $query->where(fn (Builder $q) => $q->whereNull($unitColumn)->orWhereNotIn($unitColumn, $this->excludedUnitIds));
        }

        foreach ($this->excludedScopeIds as $type => $ids) {
            if (isset($columns['scopes'][$type])) {
                $column = $model->qualifyColumn($columns['scopes'][$type]);
                $query->where(fn (Builder $q) => $q->whereNull($column)->orWhereNotIn($column, $ids));
            }
        }

        if ($this->unrestricted) {
            return $query;
        }

        $shared = $this->sharedKeys[$model->getMorphClass()] ?? [];

        return $query->where(function (Builder $q) use ($model, $unitColumn, $ownerColumn, $columns, $shared): void {
            $any = false;

            if ($this->ownerUserId !== null && $ownerColumn !== null) {
                $q->orWhere($ownerColumn, $this->ownerUserId);
                $any = true;
            }

            if ($this->unitIds !== [] && $unitColumn !== null) {
                $q->orWhereIn($unitColumn, $this->unitIds);
                $any = true;
            }

            foreach ($this->scopeIds as $type => $ids) {
                if ($ids !== [] && isset($columns['scopes'][$type])) {
                    $q->orWhereIn($model->qualifyColumn($columns['scopes'][$type]), $ids);
                    $any = true;
                }
            }

            if ($shared !== []) {
                $q->orWhereIn($model->getQualifiedKeyName(), $shared);
                $any = true;
            }

            // An empty group would silently mean "no restriction". Fail closed instead.
            if (! $any) {
                $q->whereRaw('1 = 0');
            }
        });
    }
}
