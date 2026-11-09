<?php

namespace App\Services\Crm;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class LeadAssignmentAgentTableQuery
{
    /**
     * @return Builder<User>
     */
    public function baseQuery(): Builder
    {
        $crmPermissionFilter = function ($q) {
            $q->where(function ($sub) {
                $sub->whereHas('roles.permissions', fn ($p) => $p->where('name', 'like', 'crm_%'))
                    ->orWhereHas('permissionGrants', fn ($g) => $g->where('effect', 'allow')->whereNull('revoked_at')->whereNull('expires_at')->whereHas('permission', fn ($p) => $p->where('name', 'like', 'crm_%')));
            });
        };

        $hasCrmUsers = User::query()->where($crmPermissionFilter)->exists();

        return User::query()
            ->whereNull('deactivated_at')
            ->when($hasCrmUsers, $crmPermissionFilter)
            ->with('crmCapacity')
            ->select('users.*')
            ->selectRaw('(SELECT COUNT(*) FROM leads WHERE (leads.assigned_to_id = users.id OR (leads.assigned_to_id IS NULL AND leads.owner_id = users.id)) AND leads.status IN ("new", "contacted", "qualified")) as active_leads_count')
            ->orderBy('users.name', 'asc');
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

            if ($status === 'unavailable') {
                $query->whereHas('crmCapacity', fn ($q) => $q->where('is_available', false));
            } elseif ($status === 'available') {
                $query->where(function (Builder $q): void {
                    $q->whereDoesntHave('crmCapacity')
                        ->orWhereHas('crmCapacity', fn ($sub) => $sub->where('is_available', true));
                })->havingRaw('active_leads_count < COALESCE((SELECT max_active_leads FROM crm_user_capacities WHERE crm_user_capacities.user_id = users.id), ?)', [$defaultCap]);
            } elseif ($status === 'at_capacity') {
                $query->havingRaw('active_leads_count >= COALESCE((SELECT max_active_leads FROM crm_user_capacities WHERE crm_user_capacities.user_id = users.id), ?)', [$defaultCap]);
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
