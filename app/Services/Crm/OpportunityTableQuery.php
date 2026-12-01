<?php

namespace App\Services\Crm;

use App\Models\Opportunity;
use App\Models\User;
use App\Support\DataTableOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class OpportunityTableQuery
{
    /**
     * @return Builder<Opportunity>
     */
    public function baseQuery(User $user): Builder
    {
        return Opportunity::query()
            ->accessibleBy($user, 'crm_opportunities.view')
            ->with([
                'stage:id,name,is_won,is_lost',
                'customer.organization:id,name',
                'customer.contact:id,first_name,last_name',
                'owner:id,name',
            ])
            ->orderByDesc('id');
    }

    /**
     * @param  Builder<Opportunity>  $query
     * @param  array{
     *     stage_id?: ?int,
     *     opportunity_status?: ?string,
     *     owner_id?: ?int,
     *     close_date_from?: ?string,
     *     close_date_to?: ?string
     * }  $filters
     * @return Builder<Opportunity>
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['stage_id'])) {
            $query->where('pipeline_stage_id', $filters['stage_id']);
        }

        if (! empty($filters['opportunity_status'])) {
            match ($filters['opportunity_status']) {
                'open' => $query->whereNull('won_at')->whereNull('lost_at'),
                'won' => $query->whereNotNull('won_at'),
                'lost' => $query->whereNotNull('lost_at'),
                default => null,
            };
        }

        if (! empty($filters['owner_id'])) {
            $query->where('owner_id', $filters['owner_id']);
        }

        if (! empty($filters['organizational_unit_id'])) {
            $query->where('opportunities.organizational_unit_id', (int) $filters['organizational_unit_id']);
        }

        if (! empty($filters['close_date_from'])) {
            $from = Carbon::parse($filters['close_date_from'])->toDateString();
            $query->where('expected_close_date', '>=', $from);
        }

        if (! empty($filters['close_date_to'])) {
            $to = Carbon::parse($filters['close_date_to'])->toDateString();
            $query->where('expected_close_date', '<=', $to);
        }

        return $query;
    }

    /**
     * @param  Builder<Opportunity>  $query
     * @return Builder<Opportunity>
     */
    public function applySearch(Builder $query, ?string $keyword): Builder
    {
        if (! $keyword) {
            return $query;
        }

        $like = '%'.Str::lower($keyword).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw('LOWER(name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(number) LIKE ?', [$like])
                ->orWhereHas('customer', function (Builder $cust) use ($like): void {
                    $cust->whereHas('organization', fn (Builder $org) => $org->whereRaw('LOWER(name) LIKE ?', [$like]))
                        ->orWhereHas('contact', function (Builder $contact) use ($like): void {
                            $contact->whereRaw('LOWER(first_name) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(last_name) LIKE ?', [$like]);
                        });
                });
        });
    }

    /**
     * @param  Builder<Opportunity>  $query
     * @return Builder<Opportunity>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'desc'): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';
        $model = new Opportunity;

        return match ($column) {
            'name' => $query->orderBy('name', $direction),
            'stage' => $query->orderBy(DataTableOrder::byRelation($model->stage(), 'name'), $direction),
            'amount' => $query->orderBy('estimated_amount', $direction),
            'customer' => $query->orderBy(DataTableOrder::byRelation($model->customer(), 'number'), $direction),
            'close_date' => $query->orderBy('expected_close_date', $direction),
            'created_at' => $query->orderBy('created_at', $direction),
            default => $query->orderBy('id', $direction),
        };
    }
}
