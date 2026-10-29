<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Opportunity;
use App\Support\DataTableHtml;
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
        $ownerId = $request->integer('owner_id') ?: null;

        $opportunities = Opportunity::query()->accessibleBy($request->user(), 'crm_opportunities.view')
            ->with(['stage:id,name,is_won,is_lost', 'customer.organization:id,name', 'customer.contact:id,first_name,last_name', 'owner:id,name'])
            ->when($ownerId !== null, fn (Builder $q) => $q->where('owner_id', $ownerId))
            ->when($stageId !== null && $status === null, fn (Builder $q) => $q->where('pipeline_stage_id', $stageId))
            ->when(filled($status) && $status !== 'all', fn (Builder $q) => $q->where('pipeline_stage_id', $status))
            ->orderByDesc('id');

        $model = new Opportunity;

        return DataTables::eloquent($opportunities)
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
            ->addColumn('close_date', fn (Opportunity $opportunity) => $opportunity->expected_close_date ? \Illuminate\Support\Carbon::parse($opportunity->expected_close_date)->format('j M Y') : '—')
            ->addColumn('owner', fn (Opportunity $opportunity) => $opportunity->owner?->name ?? '—')
            ->filterColumn('name', function ($query, string $keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $query->where(function ($q) use ($like): void {
                    $q->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(number) LIKE ?', [$like]);
                });
            })
            ->orderColumn('stage', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->stage(), 'name'), $dir))
            ->orderColumn('amount', 'estimated_amount $1')
            ->orderColumn('customer', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->customer(), 'number'), $dir))
            ->orderColumn('close_date', 'expected_close_date $1')
            ->rawColumns(['name', 'stage'])
            ->only(['name', 'customer', 'stage', 'amount', 'close_date', 'owner'])
            ->toJson();
    }
}
