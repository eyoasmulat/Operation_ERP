<?php

namespace App\Services\Crm;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class LeadTableQuery
{
    /**
     * @return Builder<Lead>
     */
    public function baseQuery(User $user): Builder
    {
        return Lead::query()
            ->accessibleBy($user, 'crm_leads.view')
            ->with(['source:id,name', 'owner:id,name', 'assignedTo:id,name'])
            ->orderByDesc('id');
    }

    /**
     * @param  Builder<Lead>  $query
     * @param  array{
     *     status?: ?string,
     *     assignment?: ?string,
     *     source_id?: ?int,
     *     owner_id?: ?int,
     *     created_from?: ?string,
     *     created_to?: ?string
     * }  $filters
     * @return Builder<Lead>
     */
    public function applyFilters(Builder $query, array $filters, ?User $user = null): Builder
    {
        if (! empty($filters['status']) && $filters['status'] !== 'all') {
            $query->where('leads.status', $filters['status']);
        }

        if (! empty($filters['source_id'])) {
            $query->where('leads.source_id', (int) $filters['source_id']);
        }

        if (! empty($filters['owner_id'])) {
            $actor = $user ?? auth()->user();
            if ($actor && ! ($actor->can('crm_leads.manage') || $actor->can('crm_settings.manage'))) {
                if ((int) $filters['owner_id'] !== (int) $actor->id) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->where('leads.owner_id', $actor->id);
                }
            } else {
                $query->where('leads.owner_id', (int) $filters['owner_id']);
            }
        }

        if (! empty($filters['organizational_unit_id'])) {
            $query->where('leads.organizational_unit_id', (int) $filters['organizational_unit_id']);
        }

        if (! empty($filters['disqualification_reason'])) {
            $query->where('leads.disqualification_reason', $filters['disqualification_reason']);
        }

        if (($filters['assignment'] ?? null) === 'unassigned') {
            $query->whereNull('leads.assigned_to_id');
        } elseif (($filters['assignment'] ?? null) === 'assigned') {
            $query->whereNotNull('leads.assigned_to_id');
        }

        $slaHealth = $filters['sla_health'] ?? null;
        if ($slaHealth === 'breached') {
            $targetMinutes = LeadResponseTrackingService::firstResponseTargetMinutes();
            $breachCutoff = now()->subMinutes($targetMinutes);
            $activeStatuses = Lead::activeStatuses();

            $query->where(function (Builder $q) use ($targetMinutes, $breachCutoff, $activeStatuses): void {
                $q->where(function (Builder $unresponded) use ($breachCutoff, $activeStatuses): void {
                    $unresponded->whereNull('leads.first_response_at')
                        ->whereNull('leads.converted_at')
                        ->whereIn('leads.status', $activeStatuses)
                        ->where('leads.created_at', '<=', $breachCutoff);
                })->orWhere(function (Builder $late) use ($targetMinutes): void {
                    $late->whereNotNull('leads.first_response_at')
                        ->where('leads.first_response_time_minutes', '>', $targetMinutes);
                });
            });
        } elseif ($slaHealth === 'stale') {
            $staleDays = LeadResponseTrackingService::staleLeadThresholdDays();
            $staleCutoff = now()->subDays($staleDays);

            $query->whereNull('leads.converted_at')
                ->whereIn('leads.status', Lead::activeStatuses())
                ->whereRaw('COALESCE(leads.last_contacted_at, leads.first_response_at, leads.created_at) <= ?', [$staleCutoff->toDateTimeString()]);
        }

        if (! empty($filters['created_from'])) {
            $query->whereDate('leads.created_at', '>=', $filters['created_from']);
        }

        if (! empty($filters['created_to'])) {
            $query->whereDate('leads.created_at', '<=', $filters['created_to']);
        }

        return $query;
    }

    /**
     * @param  Builder<Lead>  $query
     * @return Builder<Lead>
     */
    public function applySearch(Builder $query, ?string $keyword): Builder
    {
        $keyword = trim((string) $keyword);

        if ($keyword === '') {
            return $query;
        }

        $like = '%'.Str::lower($keyword).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw('LOWER(first_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(company_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                ->orWhereRaw('LOWER(number) LIKE ?', [$like]);
        });
    }

    /**
     * @param  Builder<Lead>  $query
     * @return Builder<Lead>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'desc'): Builder
    {
        $dir = strtolower($direction) === 'asc' ? 'asc' : 'desc';

        return match ($column) {
            'name' => $query->orderBy('last_name', $dir)->orderBy('first_name', $dir),
            'company' => $query->orderBy('company_name', $dir),
            'score' => $query->orderBy('numerical_score', $dir),
            'status' => $query->orderBy('status', $dir),
            'created_at' => $query->orderBy('created_at', $dir),
            default => $query->orderByDesc('id'),
        };
    }
}
