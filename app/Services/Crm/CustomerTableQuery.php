<?php

namespace App\Services\Crm;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class CustomerTableQuery
{
    /**
     * @return Builder<Customer>
     */
    public function baseQuery(User $user): Builder
    {
        return Customer::query()
            ->accessibleBy($user, 'crm_customers.view')
            ->with(['organization:id,name', 'contact:id,first_name,last_name', 'owner:id,name'])
            ->orderByDesc('id');
    }

    /**
     * @param  Builder<Customer>  $query
     * @param  array{
     *     status?: ?string,
     *     party_type?: ?string,
     *     owner_id?: ?int,
     *     created_from?: ?string,
     *     created_to?: ?string
     * }  $filters
     * @return Builder<Customer>
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['party_type'])) {
            $query->where('party_type', $filters['party_type']);
        }

        if (! empty($filters['owner_id'])) {
            $query->where('owner_id', $filters['owner_id']);
        }

        if (! empty($filters['created_from'])) {
            $from = Carbon::parse($filters['created_from'])->startOfDay();
            $query->where('created_at', '>=', $from);
        }

        if (! empty($filters['created_to'])) {
            $to = Carbon::parse($filters['created_to'])->endOfDay();
            $query->where('created_at', '<=', $to);
        }

        return $query;
    }

    /**
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public function applySearch(Builder $query, ?string $keyword): Builder
    {
        if (! $keyword) {
            return $query;
        }

        $like = '%'.Str::lower($keyword).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereHas('organization', fn (Builder $org) => $org->whereRaw('LOWER(name) LIKE ?', [$like]))
                ->orWhereHas('contact', function (Builder $contact) use ($like): void {
                    $contact->whereRaw('LOWER(first_name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(last_name) LIKE ?', [$like]);
                })
                ->orWhereRaw('LOWER(number) LIKE ?', [$like])
                ->orWhereRaw('LOWER(notes) LIKE ?', [$like]);
        });
    }

    /**
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'desc'): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';

        return match ($column) {
            'party' => $query->orderBy('number', $direction),
            'party_type' => $query->orderBy('party_type', $direction),
            'status' => $query->orderBy('status', $direction),
            'created_at' => $query->orderBy('created_at', $direction),
            default => $query->orderBy('id', $direction),
        };
    }
}
