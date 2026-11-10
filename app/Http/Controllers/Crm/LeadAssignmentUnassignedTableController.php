<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\LeadAssignmentUnassignedTableFilterRequest;
use App\Models\Lead;
use App\Services\Crm\LeadAssignmentUnassignedTableQuery;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\Facades\DataTables;

class LeadAssignmentUnassignedTableController extends Controller
{
    public function __invoke(
        LeadAssignmentUnassignedTableFilterRequest $request,
        LeadAssignmentUnassignedTableQuery $tableQuery
    ): JsonResponse {
        $actor = $request->user();
        abort_unless(
            $actor && (
                $actor->can('crm_leads.manage') ||
                $actor->can('crm_settings.manage') ||
                $actor->can('crm_leads.edit') ||
                $actor->can('crm_leads.view')
            ),
            403
        );

        $filters = $request->filters();
        $query = $tableQuery->baseQuery();
        $query = $tableQuery->applyFilters($query, $filters);
        $canManage = $actor->can('crm_leads.manage') || $actor->can('crm_settings.manage');

        return DataTables::eloquent($query)
            ->filter(function ($q) use ($tableQuery, $request): void {
                $search = $request->input('search.value');
                if (! is_string($search) || $search === '') {
                    $search = is_string($request->input('search')) ? $request->input('search') : '';
                }

                // Full DataTables requests send columns and route search via filterColumn(). Simple requests omit columns; apply here to avoid double-searching.
                if ($search !== '' && ! $request->has('columns')) {
                    $tableQuery->applySearch($q, $search);
                }
            }, true)
            ->addColumn('lead', function (Lead $l): string {
                return '<div class="flex flex-col">'
                    .'<a data-inertia-link href="/crm/leads/'.e((string) $l->id).'" class="font-semibold text-primary hover:underline">'.e($l->fullName()).'</a>'
                    .'<span class="font-mono text-xs text-muted-foreground">'.e($l->number).'</span>'
                    .'</div>';
            })
            ->addColumn('company', function (Lead $l): string {
                return e($l->company_name ?: '—');
            })
            ->addColumn('source', function (Lead $l): string {
                return $l->source ? DataTableHtml::badge($l->source->name, 'blue') : '<span class="text-muted-foreground">—</span>';
            })
            ->addColumn('score', function (Lead $l): string {
                $badge = $l->score_badge ?? 'cold';
                $tone = match ($badge) {
                    'hot' => 'red',
                    'warm' => 'amber',
                    default => 'slate',
                };

                return DataTableHtml::badge(ucfirst($badge), $tone);
            })
            ->addColumn('created', function (Lead $l): string {
                return $l->created_at ? DataTableHtml::dateTile($l->created_at) : '<span class="text-muted-foreground">—</span>';
            })
            ->addColumn('actions', function (Lead $l) use ($canManage): string {
                if (! $canManage) {
                    return '';
                }

                return '<button type="button" data-action="assign-lead" data-id="'.e((string) $l->id).'" data-name="'.e($l->fullName()).'" '
                        .'aria-label="Assign lead" title="Assign lead" '
                        .'class="rounded-md border border-input bg-background px-3 py-1.5 text-xs font-semibold text-foreground hover:bg-secondary transition shadow-2xs">'
                        .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8" cy="7" r="4"/><path d="M17 11h6M20 8l3 3-3 3"/></svg>'
                        .'</button>';
            })
            ->filterColumn('lead', fn ($q, string $keyword) => $tableQuery->applySearch($q, $keyword))
            ->filterColumn('company', fn ($q, string $keyword) => $q->where('company_name', 'like', "%{$keyword}%"))
            ->filterColumn('source', fn ($q, string $keyword) => $q->whereHas('source', fn ($sQ) => $sQ->where('name', 'like', "%{$keyword}%")))
            ->orderColumn('lead', 'first_name $1, last_name $1')
            ->orderColumn('company', 'company_name $1')
            ->orderColumn('created', 'created_at $1')
            ->rawColumns(['lead', 'company', 'source', 'score', 'created', 'actions'])
            ->toJson();
    }
}
