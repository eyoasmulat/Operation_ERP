<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\OpportunityTableFilterRequest;
use App\Models\Opportunity;
use App\Services\Crm\OpportunityTableQuery;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class OpportunityTableController extends Controller
{
    public function __invoke(OpportunityTableFilterRequest $request, OpportunityTableQuery $tableQuery): JsonResponse
    {
        $this->authorize('viewAny', Opportunity::class);

        $filters = $request->filters();
        $opportunities = $tableQuery->baseQuery($request->user());
        $opportunities = $tableQuery->applyFilters($opportunities, $filters);
        $model = new Opportunity;

        return DataTables::eloquent($opportunities)
            ->filter(function ($query) use ($tableQuery, $request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                // Full DataTables requests send columns and route search via filterColumn(). Simple requests omit columns; apply here to avoid double-searching.
                if ($keyword && ! $request->has('columns')) {
                    $tableQuery->applySearch($query, $keyword);
                }
            }, true)
            ->editColumn('name', fn (Opportunity $opportunity) => DataTableHtml::personLink('/crm/opportunities/'.$opportunity->id, (string) $opportunity->name, $opportunity->number, true))
            ->addColumn('stage', function (Opportunity $opportunity): string {
                $stage = $opportunity->stage;

                if ($stage === null) {
                    return '—';
                }

                $tone = match (true) {
                    (bool) $stage->is_won => 'emerald',
                    (bool) $stage->is_lost => 'red',
                    str_contains(Str::lower($stage->name), 'negotiat') => 'violet',
                    str_contains(Str::lower($stage->name), 'propos') => 'amber',
                    default => 'blue',
                };

                return DataTableHtml::badge($stage->name, $tone);
            })
            ->addColumn('amount', function (Opportunity $opportunity): string {
                $currency = $opportunity->currency ?? 'USD';
                $amount = number_format((float) ($opportunity->estimated_amount ?? 0), 0, '.', ',');

                return "{$currency} {$amount}";
            })
            ->addColumn('customer', fn (Opportunity $opportunity) => $opportunity->customer?->displayName() ?? '—')
            ->addColumn('close_date', fn (Opportunity $opportunity) => $opportunity->expected_close_date ? Carbon::parse($opportunity->expected_close_date)->format('j M Y') : '—')
            ->addColumn('owner', fn (Opportunity $opportunity) => $opportunity->owner?->name ?? '—')
            ->addColumn('actions', fn (Opportunity $opportunity) => DataTableHtml::actions([
                DataTableHtml::eyeLink('/crm/opportunities/'.$opportunity->id, 'View opportunity'),
                DataTableHtml::editLink('/crm/opportunities/'.$opportunity->id.'/edit', 'Edit opportunity'),
            ]))
            ->filterColumn('name', fn ($query, string $keyword) => $tableQuery->applySearch($query, $keyword))
            ->orderColumn('name', 'name $1')
            ->orderColumn('stage', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->stage(), 'name'), $dir))
            ->orderColumn('amount', 'estimated_amount $1')
            ->orderColumn('customer', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->customer(), 'number'), $dir))
            ->orderColumn('close_date', 'expected_close_date $1')
            ->orderColumn('owner', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->owner(), 'name'), $dir))
            ->rawColumns(['name', 'stage', 'actions'])
            ->only(['name', 'customer', 'stage', 'amount', 'close_date', 'owner', 'actions'])
            ->toJson();
    }
}
