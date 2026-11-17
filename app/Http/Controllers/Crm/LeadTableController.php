<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\LeadTableFilterRequest;
use App\Models\Lead;
use App\Services\Crm\LeadTableQuery;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use App\Support\StatusTones;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\Facades\DataTables;

class LeadTableController extends Controller
{
    public function __invoke(LeadTableFilterRequest $request, LeadTableQuery $tableQuery): JsonResponse
    {
        $this->authorize('viewAny', Lead::class);

        $filters = $request->filters();
        $leads = $tableQuery->baseQuery($request->user());
        $leads = $tableQuery->applyFilters($leads, $filters, $request->user());
        $model = new Lead;

        return DataTables::eloquent($leads)
            ->filter(function ($query) use ($tableQuery, $request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                // When DataTables sends a full table request, it includes the 'columns' parameter and
                // Yajra routes global search through registered filterColumn() callbacks. When a simple
                // request is made without the DataTables schema, apply the search here to avoid double-searching.
                if ($keyword && ! $request->has('columns')) {
                    $tableQuery->applySearch($query, $keyword);
                }
            }, true)
            ->addColumn('checkbox', fn (Lead $lead) => '<input type="checkbox" class="lead-select-checkbox rounded border-input text-primary focus:ring-primary size-4 cursor-pointer" data-id="'.$lead->id.'" aria-label="Select lead '.$lead->number.'" />')
            ->addColumn('name', fn (Lead $lead) => DataTableHtml::personLink('/crm/leads/'.$lead->id, $lead->fullName(), $lead->email ?: $lead->number))
            ->addColumn('company', fn (Lead $lead) => $lead->company_name ?: '—')
            ->addColumn('source', fn (Lead $lead) => $lead->source?->name ?? '—')
            ->addColumn('owner', fn (Lead $lead) => $lead->owner?->name ?? '—')
            ->addColumn('assignee', function (Lead $lead): string {
                if ($lead->assignedTo) {
                    return e($lead->assignedTo->name);
                }

                return '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200">Unassigned</span>';
            })
            ->editColumn('status', function (Lead $lead): string {
                $value = $lead->status->value;

                return DataTableHtml::badge(StatusTones::humanize($value), match ($value) {
                    'qualified' => 'emerald',
                    'converted' => 'violet',
                    'contacted' => 'amber',
                    'unqualified' => 'red',
                    default => 'blue',
                });
            })
            ->addColumn('disqualification_reason', fn (Lead $lead) => $lead->disqualification_reason ? e($lead->disqualification_reason) : '—')
            ->addColumn('score', function (Lead $lead): string {
                $badge = match ($lead->score_badge) {
                    'hot' => '🔥 Hot',
                    'warm' => '🟡 Warm',
                    default => '❄️ Cold',
                };
                $color = match ($lead->score_badge) {
                    'hot' => 'red',
                    'warm' => 'amber',
                    default => 'slate',
                };
                $score = $lead->numerical_score ?? 15;

                return '<div class="flex items-center gap-1.5 whitespace-nowrap">'.DataTableHtml::badge($badge, $color).'<span class="text-xs text-muted-foreground font-mono">'.$score.'/100</span></div>';
            })
            ->editColumn('created_at', fn (Lead $lead) => DataTableHtml::shortDate($lead->created_at))
            ->addColumn('actions', fn (Lead $lead) => DataTableHtml::actions([
                DataTableHtml::eyeLink('/crm/leads/'.$lead->id, 'View lead'),
                DataTableHtml::editLink('/crm/leads/'.$lead->id.'/edit', 'Edit lead'),
            ]))
            ->filterColumn('name', fn ($query, string $keyword) => $tableQuery->applySearch($query, $keyword))
            ->orderColumn('name', 'last_name $1')
            ->orderColumn('company', 'company_name $1')
            ->orderColumn('source', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->source(), 'name'), $dir))
            ->orderColumn('created_at', 'created_at $1')
            ->rawColumns(['checkbox', 'name', 'status', 'score', 'assignee', 'actions'])
            ->only(['id', 'checkbox', 'name', 'company', 'source', 'owner', 'assignee', 'score', 'status', 'disqualification_reason', 'created_at', 'actions'])
            ->toJson();
    }
}
