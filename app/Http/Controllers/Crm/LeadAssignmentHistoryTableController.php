<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\LeadAssignmentHistoryTableFilterRequest;
use App\Models\LeadAssignmentHistory;
use App\Services\Crm\LeadAssignmentHistoryTableQuery;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\Facades\DataTables;

class LeadAssignmentHistoryTableController extends Controller
{
    public function __invoke(
        LeadAssignmentHistoryTableFilterRequest $request,
        LeadAssignmentHistoryTableQuery $tableQuery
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
            ->addColumn('lead', function (LeadAssignmentHistory $h): string {
                $name = $h->lead?->fullName() ?: 'Lead #'.$h->lead_id;
                $num = $h->lead?->number ?: '#'.$h->lead_id;

                return '<div class="flex items-center gap-1.5">'
                    .'<span class="font-semibold text-foreground">'.e($name).'</span>'
                    .'<span class="font-mono text-xs text-muted-foreground">'.e($num).'</span>'
                    .'</div>';
            })
            ->addColumn('assigned_to', function (LeadAssignmentHistory $h): string {
                return $h->newAssignedTo ? DataTableHtml::person($h->newAssignedTo->name) : '<span class="text-muted-foreground">Unassigned</span>';
            })
            ->addColumn('strategy', function (LeadAssignmentHistory $h): string {
                return DataTableHtml::badge(ucwords(str_replace('_', ' ', $h->assignment_strategy)), 'slate');
            })
            ->addColumn('assigned_by', function (LeadAssignmentHistory $h): string {
                return $h->assignedBy?->name ?: 'Automated';
            })
            ->addColumn('reason', function (LeadAssignmentHistory $h): string {
                return '<span class="text-xs text-muted-foreground">'.e($h->reason ?: 'Automated routing').'</span>';
            })
            ->addColumn('when', function (LeadAssignmentHistory $h): string {
                return $h->assigned_at ? DataTableHtml::dateTile($h->assigned_at) : '<span class="text-muted-foreground">—</span>';
            })
            ->filterColumn('lead', fn ($q, string $keyword) => $tableQuery->applySearch($q, $keyword))
            ->filterColumn('assigned_to', fn ($q, string $keyword) => $q->whereHas('newAssignedTo', fn ($uQ) => $uQ->where('name', 'like', "%{$keyword}%")))
            ->filterColumn('assigned_by', fn ($q, string $keyword) => $q->whereHas('assignedBy', fn ($uQ) => $uQ->where('name', 'like', "%{$keyword}%")))
            ->filterColumn('reason', fn ($q, string $keyword) => $q->where('reason', 'like', "%{$keyword}%"))
            ->orderColumn('strategy', 'assignment_strategy $1')
            ->orderColumn('when', 'assigned_at $1')
            ->rawColumns(['lead', 'assigned_to', 'strategy', 'reason', 'when'])
            ->toJson();
    }
}
