<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Opportunity;
use App\Support\DataTableOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class OpportunityTableController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Opportunity::class);

        $stageId = $request->integer('stage') ?: null;
        $status = $request->query('status');

        $opportunities = Opportunity::query()->accessibleBy($request->user(), 'crm_opportunities.view')
            ->with(['stage:id,name', 'customer:id,number'])
            ->when($stageId !== null && $status === null, fn (Builder $q) => $q->where('pipeline_stage_id', $stageId))
            ->when(filled($status) && $status !== 'all', fn (Builder $q) => $q->where('pipeline_stage_id', $status))
            ->orderByDesc('id');

        $model = new Opportunity;

        return DataTables::eloquent($opportunities)
            ->editColumn('number', fn (Opportunity $opportunity) => '<a data-inertia-link href="/crm/opportunities/'.e((string) $opportunity->id).'" class="font-medium text-brand-teal hover:text-brand-teal-hover">'
                .e($opportunity->number).'</a>')
            ->editColumn('name', fn (Opportunity $opportunity) => $opportunity->name)
            ->addColumn('stage', fn (Opportunity $opportunity) => $opportunity->stage?->name ?? '—')
            ->addColumn('amount', function (Opportunity $opportunity): string {
                $currency = $opportunity->currency ?? 'USD';
                $amount = number_format((float) ($opportunity->estimated_amount ?? 0), 0, '.', ',');

                return "{$currency} {$amount}";
            })
            ->addColumn('customer', fn (Opportunity $opportunity) => $opportunity->customer?->number ?? '—')
            ->filterColumn('number', function ($query, string $keyword): void {
                $query->whereRaw('LOWER(number) LIKE ?', ['%'.Str::lower($keyword).'%']);
            })
            ->filterColumn('name', function ($query, string $keyword): void {
                $query->whereRaw('LOWER(name) LIKE ?', ['%'.Str::lower($keyword).'%']);
            })
            ->orderColumn('stage', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->stage(), 'name'), $dir))
            ->orderColumn('amount', 'estimated_amount $1')
            ->orderColumn('customer', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->customer(), 'number'), $dir))
            ->rawColumns(['number'])
            ->only(['number', 'name', 'stage', 'amount', 'customer'])
            ->toJson();
    }
}
