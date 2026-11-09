<?php

namespace App\Services\Crm;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class OrganizationTableQuery
{
    /**
     * @return Builder<Organization>
     */
    public function baseQuery(User $user): Builder
    {
        return Organization::query()
            ->accessibleBy($user, 'crm_organizations.view')
            ->withCount(['contacts', 'customers'])
            ->with(['owner:id,name'])
            ->orderBy('name', 'asc');
    }

    /**
     * @param  Builder<Organization>  $query
     * @param  array{
     *     industry?: ?string,
     *     city?: ?string,
     *     created_from?: ?string,
     *     created_to?: ?string
     * }  $filters
     * @return Builder<Organization>
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['industry'])) {
            $industry = $filters['industry'];
            $query->where(fn ($sub) => $sub->where('industry', $industry)->orWhere('industry_id', $industry));
        }

        if (! empty($filters['city'])) {
            $query->where('city', $filters['city']);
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
     * @param  Builder<Organization>  $query
     * @return Builder<Organization>
     */
    public function applySearch(Builder $query, ?string $keyword): Builder
    {
        if (! $keyword) {
            return $query;
        }

        $like = '%'.Str::lower($keyword).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw('LOWER(name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                ->orWhereRaw('LOWER(number) LIKE ?', [$like])
                ->orWhereRaw('LOWER(industry) LIKE ?', [$like])
                ->orWhereRaw('LOWER(city) LIKE ?', [$like])
                ->orWhereRaw('LOWER(phone) LIKE ?', [$like])
                ->orWhereRaw('LOWER(website) LIKE ?', [$like]);
        });
    }

    /**
     * @param  Builder<Organization>  $query
     * @return Builder<Organization>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'asc'): Builder
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        return match ($column) {
            'industry' => $query->orderBy('industry', $direction),
            'city' => $query->orderBy('city', $direction),
            'contacts' => $query->orderBy('contacts_count', $direction),
            'customers' => $query->orderBy('customers_count', $direction),
            'created_at' => $query->orderBy('created_at', $direction),
            default => $query->orderBy('name', $direction),
        };
    }
}
