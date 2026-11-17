<?php

namespace App\Services\Crm;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class LeadAssignmentAgentTableQuery
{
    /**
     * SQL expression for active leads count respecting soft deletes.
     */
    public function activeLeadsCountSql(): string
    {
        $activeStatuses = Lead::activeStatuses();
        $escaped = array_map(fn ($s) => "'".addslashes((string) $s)."'", $activeStatuses);
        $inList = implode(',', $escaped);

        return "(SELECT COUNT(*) FROM leads WHERE (leads.assigned_to_id = users.id OR (leads.assigned_to_id IS NULL AND leads.owner_id = users.id)) AND leads.status IN ({$inList}) AND leads.deleted_at IS NULL)";
    }

    /**
     * @return Builder<User>
     */
    public function baseQuery(): Builder
    {
        $query = User::query()
            ->whereNull('deactivated_at')
            ->with('crmCapacity')
            ->select('users.*')
            ->selectRaw("{$this->activeLeadsCountSql()} as active_leads_count")
            ->orderBy('users.name', 'asc');

        return LeadAssignmentService::filterCrmUsers($query);
    }

    /**
     * @param  Builder<User>  $query
     * @param  array{
     *     status?: ?string
     * }  $filters
     * @return Builder<User>
     */
    public function applyFilters(Builder $query, array $filters, int $defaultCap = 50): Builder
    {
        if (! empty($filters['status'])) {
            $status = $filters['status'];
            $activeCountSql = $this->activeLeadsCountSql();
            $capSql = 'COALESCE((SELECT max_active_leads FROM crm_user_capacities WHERE crm_user_capacities.user_id = users.id), ?)';

            if ($status === 'unavailable') {
                $query->whereHas('crmCapacity', fn ($q) => $q->where('is_available', false));
            } elseif ($status === 'available') {
                $query->where(function (Builder $q): void {
                    $q->whereDoesntHave('crmCapacity')
                        ->orWhereHas('crmCapacity', fn ($sub) => $sub->where('is_available', true));
                })->whereRaw("{$activeCountSql} < {$capSql}", [$defaultCap]);
            } elseif ($status === 'at_capacity') {
                $query->whereRaw("{$activeCountSql} >= {$capSql}", [$defaultCap]);
            }
        }

        return $query;
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function applySearch(Builder $query, ?string $search): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($search): void {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%");
        });
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'asc'): Builder
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        return match ($column) {
            'agent' => $query->orderBy('name', $direction),
            'active_leads' => $query->orderBy('active_leads_count', $direction),
            default => $query->orderBy('name', 'asc'),
        };
    }
}
