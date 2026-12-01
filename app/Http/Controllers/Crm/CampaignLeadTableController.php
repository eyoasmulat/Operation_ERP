<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\CampaignLeadTableFilterRequest;
use App\Models\Campaign;
use App\Models\CampaignLead;
use App\Services\Crm\CampaignLeadTableQuery;
use App\Support\DataTableHtml;
use App\Support\StatusTones;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\Facades\DataTables;

class CampaignLeadTableController extends Controller
{
    public function __invoke(Campaign $campaign, CampaignLeadTableFilterRequest $request, CampaignLeadTableQuery $tableQuery): JsonResponse
    {
        $this->authorize('view', $campaign);

        $filters = $request->filters();
        $query = $tableQuery->baseQuery($campaign);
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
            ->addColumn('lead', function (CampaignLead $item): string {
                $lead = $item->lead;
                if (! $lead) {
                    return '<span class="text-muted-foreground">—</span>';
                }

                $name = e(trim($lead->first_name.' '.$lead->last_name));
                $url = '/crm/leads/'.$lead->id;
                $company = $lead->company_name ? e($lead->company_name).' • ' : '';
                $num = e($lead->number);
                $email = $lead->email ? '<span class="text-[11px] text-muted-foreground">'.e($lead->email).'</span>' : '';

                return '<div class="flex flex-col">'
                    .'<a data-inertia-link href="'.e($url).'" class="font-bold text-[#0A1F44] hover:text-[#0057C6] transition-colors">'.$name.'</a>'
                    .'<span class="text-xs text-muted-foreground">'.$company.$num.'</span>'
                    .$email
                    .'</div>';
            })
            ->addColumn('touch_type', function (CampaignLead $item): string {
                $text = e(str_replace('_', ' ', strtoupper($item->touch_type)));

                return '<span class="rounded-md bg-[#E2EEFD] px-2 py-0.5 text-xs font-semibold text-[#0057C6] uppercase">'.$text.'</span>';
            })
            ->addColumn('score', function (CampaignLead $item): string {
                $lead = $item->lead;
                if (! $lead || is_null($lead->numerical_score)) {
                    return '<span class="text-xs text-muted-foreground">Unscored</span>';
                }

                $badge = e($lead->score_badge ?: 'cold');
                $score = (int) $lead->numerical_score;

                return '<div class="inline-flex items-center gap-1.5">'
                    .'<span class="font-bold text-foreground text-xs">'.$score.'</span>'
                    .'<span class="text-[10px] uppercase font-semibold text-muted-foreground">('.$badge.')</span>'
                    .'</div>';
            })
            ->editColumn('status', function (CampaignLead $item): string {
                $status = $item->member_status;
                $tone = match ($status) {
                    'converted' => 'emerald',
                    'sql_accepted' => 'teal',
                    'sql_rejected' => 'red',
                    'mql' => 'amber',
                    'responded' => 'blue',
                    default => 'slate',
                };

                return DataTableHtml::badge(StatusTones::humanize($status), $tone);
            })
            ->addColumn('reason', function (CampaignLead $item): string {
                $reason = $item->sales_handoff_reason ? '<p class="text-foreground italic line-clamp-2">"'.e($item->sales_handoff_reason).'"</p>' : '<span class="text-muted-foreground">—</span>';
                $reviewer = $item->handoffReviewedBy ? '<p class="text-[10px] text-muted-foreground mt-0.5">By '.e($item->handoffReviewedBy->name).'</p>' : '';

                return '<div class="max-w-xs text-xs">'.$reason.$reviewer.'</div>';
            })
            ->addColumn('actions', function (CampaignLead $item): string {
                $lead = $item->lead;
                if (! $lead) {
                    return '';
                }

                return '<button type="button" data-action="review-handoff" '
                    .'data-lead-id="'.e((string) $lead->id).'" '
                    .'data-lead-number="'.e($lead->number).'" '
                    .'data-lead-name="'.e(trim($lead->first_name.' '.$lead->last_name)).'" '
                    .'data-handoff-status="'.e($lead->handoff_status ?: 'sql_accepted').'" '
                    .'data-handoff-reason="'.e($lead->handoff_reason ?: '').'" '
                    .'class="rounded-xl border border-[#BED6F7] bg-white px-3 py-1.5 text-xs font-semibold text-[#0057C6] hover:bg-[#EEF4FB] shadow-xs">'
                    .'Review Handoff'
                    .'</button>';
            })
            ->orderColumn('touch_type', 'touch_type $1')
            ->orderColumn('status', 'member_status $1')
            ->rawColumns(['lead', 'touch_type', 'score', 'status', 'reason', 'actions'])
            ->only(['lead', 'touch_type', 'score', 'status', 'reason', 'actions'])
            ->toJson();
    }
}
