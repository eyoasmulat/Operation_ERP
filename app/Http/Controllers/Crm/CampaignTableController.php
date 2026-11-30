<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\CampaignTableFilterRequest;
use App\Models\Campaign;
use App\Services\Crm\CampaignTableQuery;
use App\Support\CrmOptions;
use App\Support\DataTableHtml;
use App\Support\StatusTones;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\Facades\DataTables;

class CampaignTableController extends Controller
{
    public function __invoke(CampaignTableFilterRequest $request, CampaignTableQuery $tableQuery): JsonResponse
    {
        $this->authorize('viewAny', Campaign::class);

        $filters = $request->filters();
        $query = $tableQuery->baseQuery($request->user());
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
            ->addColumn('campaign', function (Campaign $c): string {
                $url = '/crm/campaigns/'.$c->id;
                $codePart = $c->code ? ' • '.e($c->code) : '';

                return '<div class="flex flex-col">'
                    .'<a data-inertia-link href="'.e($url).'" class="font-bold text-[#0A1F44] hover:text-[#0057C6] transition-colors">'.e($c->name).'</a>'
                    .'<span class="font-mono text-xs text-muted-foreground">'.e($c->number).$codePart.'</span>'
                    .'</div>';
            })
            ->addColumn('type_channel', function (Campaign $c): string {
                $type = e(StatusTones::humanize($c->type));
                $channel = $c->channel ? '<span class="text-xs text-muted-foreground">'.e($c->channel).'</span>' : '';

                return '<div class="flex flex-col"><span class="font-medium text-foreground">'.$type.'</span>'.$channel.'</div>';
            })
            ->editColumn('status', function (Campaign $c): string {
                $status = $c->status;
                $tone = match ($status) {
                    'active' => 'emerald',
                    'completed' => 'blue',
                    'paused' => 'amber',
                    'cancelled' => 'red',
                    'planned' => 'indigo',
                    default => 'slate',
                };

                return DataTableHtml::badge(StatusTones::humanize($status), $tone);
            })
            ->addColumn('dates', function (Campaign $c): string {
                if ($c->start_date) {
                    $start = $c->start_date->toDateString();
                    $end = $c->end_date ? ' to '.$c->end_date->toDateString() : '';

                    return '<span class="text-xs text-muted-foreground">'.e($start.$end).'</span>';
                }

                return '<span class="text-xs text-muted-foreground">Open dates</span>';
            })
            ->addColumn('budget_spend', function (Campaign $c): string {
                $spend = number_format((float) $c->actual_spend, 2);
                $budget = number_format((float) $c->planned_budget, 2);
                $curr = e($c->currency ?: CrmOptions::defaultCurrency());

                return '<div class="flex flex-col">'
                    .'<span class="font-semibold text-foreground">'.$spend.' '.$curr.'</span>'
                    .'<span class="text-xs text-muted-foreground">Budget: '.$budget.' '.$curr.'</span>'
                    .'</div>';
            })
            ->addColumn('attributed', function (Campaign $c): string {
                $leads = (int) ($c->leads_count ?? 0);
                $opps = (int) ($c->opportunities_count ?? 0);

                return '<div class="inline-flex items-center gap-1.5 text-xs">'
                    .'<span class="rounded-md bg-[#E2EEFD] px-2 py-0.5 font-semibold text-[#0057C6]">'.$leads.' leads</span>'
                    .'<span class="rounded-md bg-[#EDF4FE] px-2 py-0.5 text-[#0A1F44]">'.$opps.' opps</span>'
                    .'</div>';
            })
            ->addColumn('actions', fn (Campaign $c) => DataTableHtml::actions([
                DataTableHtml::eyeLink('/crm/campaigns/'.$c->id, 'View campaign'),
                DataTableHtml::editLink('/crm/campaigns/'.$c->id.'/edit', 'Edit campaign'),
            ]))
            ->filterColumn('campaign', fn ($q, string $keyword) => $tableQuery->applySearch($q, $keyword))
            ->orderColumn('campaign', 'name $1')
            ->orderColumn('type_channel', 'type $1')
            ->orderColumn('status', 'status $1')
            ->orderColumn('dates', 'start_date $1')
            ->orderColumn('budget_spend', 'actual_spend $1')
            ->rawColumns(['campaign', 'type_channel', 'status', 'dates', 'budget_spend', 'attributed', 'actions'])
            ->only(['campaign', 'type_channel', 'status', 'dates', 'budget_spend', 'attributed', 'actions'])
            ->toJson();
    }
}
