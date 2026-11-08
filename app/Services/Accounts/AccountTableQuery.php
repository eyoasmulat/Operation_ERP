<?php

namespace App\Services\Accounts;

use App\Models\User;
use App\Support\DataTableOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class AccountTableQuery
{
    /**
     * @return Builder<User>
     */
    public function baseQuery(): Builder
    {
        return User::query()->orderBy('name', 'asc');
    }

    /**
     * @param  Builder<User>  $query
     * @param  array{
     *     status?: ?string
     * }  $filters
     * @return Builder<User>
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['status'])) {
            if ($filters['status'] === 'deactivated') {
                $query->whereNotNull('users.deactivated_at');
            } elseif ($filters['status'] === 'pending') {
                $query->whereNull('users.deactivated_at')
                    ->whereNotNull('users.invited_at')
                    ->whereNull('users.invitation_accepted_at');
            } elseif ($filters['status'] === 'active') {
                $query->whereNull('users.deactivated_at')
                    ->where(function (Builder $q): void {
                        $q->whereNull('users.invited_at')
                            ->orWhereNotNull('users.invitation_accepted_at');
                    });
            }
        }

        return $query;
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function applySearch(Builder $query, ?string $keyword): Builder
    {
        if (! $keyword) {
            return $query;
        }

        $like = '%'.Str::lower($keyword).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw('LOWER(users.name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(users.email) LIKE ?', [$like]);
        });
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'asc'): Builder
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';
        $model = new User;

        return DataTableOrder::apply(
            query: $query,
            column: $column,
            direction: $direction,
            allowedColumns: [
                'id' => 'users.id',
                'name' => 'users.name',
                'email' => 'users.email',
                'created_at' => 'users.created_at',
            ],
            defaultColumn: 'users.name',
            defaultDirection: 'asc',
            qualify: fn (string $col) => $model->qualifyColumn($col),
        );
    }
}
