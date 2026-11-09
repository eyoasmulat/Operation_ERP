<?php

namespace App\Services\Crm;

use App\Models\Contact;
use App\Models\User;
use App\Support\DataTableOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class ContactTableQuery
{
    /**
     * @return Builder<Contact>
     */
    public function baseQuery(User $user): Builder
    {
        return Contact::query()
            ->accessibleBy($user, 'crm_contacts.view')
            ->with(['organization:id,name', 'owner:id,name'])
            ->orderBy('last_name', 'asc')->orderBy('first_name', 'asc');
    }

    /**
     * @param  Builder<Contact>  $query
     * @param  array{
     *     organization_id?: ?int,
     *     owner_id?: ?int,
     *     created_from?: ?string,
     *     created_to?: ?string
     * }  $filters
     * @return Builder<Contact>
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['organization_id'])) {
            $query->where('organization_id', $filters['organization_id']);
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
     * @param  Builder<Contact>  $query
     * @return Builder<Contact>
     */
    public function applySearch(Builder $query, ?string $keyword): Builder
    {
        if (! $keyword) {
            return $query;
        }

        $like = '%'.Str::lower($keyword).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw('LOWER(first_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                ->orWhereRaw('LOWER(phone) LIKE ?', [$like])
                ->orWhereRaw('LOWER(number) LIKE ?', [$like])
                ->orWhereRaw('LOWER(title) LIKE ?', [$like])
                ->orWhereHas('organization', fn (Builder $org) => $org->whereRaw('LOWER(name) LIKE ?', [$like]));
        });
    }

    /**
     * @param  Builder<Contact>  $query
     * @return Builder<Contact>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'asc'): Builder
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';
        $model = new Contact;

        return match ($column) {
            'organization' => $query->orderBy(DataTableOrder::byRelation($model->organization(), 'name'), $direction),
            'email' => $query->orderBy('email', $direction),
            'phone' => $query->orderBy('phone', $direction),
            'owner' => $query->orderBy(DataTableOrder::byRelation($model->owner(), 'name'), $direction),
            'created_at' => $query->orderBy('created_at', $direction),
            default => $query->orderBy('last_name', $direction)->orderBy('first_name', $direction),
        };
    }
}
