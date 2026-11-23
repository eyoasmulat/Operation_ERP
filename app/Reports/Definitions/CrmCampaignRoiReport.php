<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use Illuminate\Support\Facades\DB;

final class CrmCampaignRoiReport extends Report
{
    public function key(): string
    {
        return 'crm-campaign-roi';
    }

    public function title(): string
    {
        return 'Campaign ROI & Attribution';
    }

    public function description(): string
    {
        return 'Measures the financial performance of marketing campaigns, lead acquisition costs (CPL), won revenue attribution, and marketing ROI.';
    }

    public function group(): string
    {
        return 'CRM';
    }

    public function requires(): array
    {
        return ['crm_campaigns.view'];
    }

    public function defaultPreset(): string
    {
        return 'all';
    }

    public function filters(): array
    {
        return ['period', 'project', 'user', 'campaign_status'];
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $cap = (int) config('reports.aggregate_limit', 50000);

        $query = $this->queries($ctx)->campaigns()
            ->select([
                'campaigns.id',
                'campaigns.number',
                'campaigns.name',
                'campaigns.type',
                'campaigns.channel',
                'campaigns.status',
                'campaigns.currency',
                'campaigns.planned_budget',
                'campaigns.actual_spend',
                'campaigns.start_date',
                'campaigns.end_date',
                'campaigns.owner_id',
                'campaigns.assigned_to_id',
                'campaigns.created_at',
            ]);

        if ($ctx->hasPeriod()) {
            $query->where('campaigns.created_at', '>=', $ctx->fromTs())
                ->where('campaigns.created_at', '<=', $ctx->toTs());
        }

        if ($ctx->campaignStatus !== null) {
            $query->where('campaigns.status', $ctx->campaignStatus);
        }

        $campaigns = $query->orderByDesc('campaigns.created_at')->limit($cap + 1)->get();
        $all = $campaigns->take($cap);
        $truncated = $campaigns->count() > $ctx->limit;
        $campaignIds = $all->pluck('id')->all();

        $r = ReportResult::make()->skipSectionCharts();

        if ($all->isEmpty()) {
            $r->card('Total Spend', '0.00', 'No campaign expenditure recorded', 'neutral');
            $r->card('Leads Generated', 0, 'No leads linked to campaigns', 'neutral');
            $r->card('Cost Per Lead (CPL)', '0.00', 'Average cost to acquire each lead', 'neutral');
            $r->card('Won Opportunities', 0, 'Deals closed won from marketing campaigns', 'neutral');
            $r->card('Attributed Revenue', '0.00', 'Total revenue generated from campaign deals', 'neutral');
            $r->card('Overall ROI', '0%', 'Return on marketing investment', 'neutral');

            $r->section('Campaign ROI & Attribution', [
                'campaign' => 'Campaign', 'channel' => 'Channel', 'status' => 'Status',
                'spend' => 'Spend', 'leads' => 'Leads', 'cpl' => 'CPL', 'won' => 'Won Deals',
                'revenue' => 'Attributed Revenue', 'roi' => 'ROI %',
            ], [], 'No marketing campaigns found matching criteria.');

            return $r;
        }

        // Count leads per campaign
        $leadsPerCampaign = DB::table('campaign_leads')
            ->whereIn('campaign_id', $campaignIds)
            ->selectRaw('campaign_id, count(distinct lead_id) as total_leads, count(distinct customer_id) as total_customers')
            ->groupBy('campaign_id')
            ->pluck('total_leads', 'campaign_id');

        // Check won opportunities attributed to campaign
        $wonOppsPerCampaign = DB::table('campaign_leads')
            ->join('opportunities', function ($j) {
                $j->on('opportunities.lead_id', '=', 'campaign_leads.lead_id')
                    ->orOn('opportunities.customer_id', '=', 'campaign_leads.customer_id');
            })
            ->whereIn('campaign_leads.campaign_id', $campaignIds)
            ->whereNotNull('opportunities.won_at')
            ->whereNull('opportunities.deleted_at')
            ->selectRaw('campaign_leads.campaign_id, count(distinct opportunities.id) as won_count, sum(opportunities.estimated_amount) as won_rev')
            ->groupBy('campaign_leads.campaign_id')
            ->get()
            ->keyBy('campaign_id');

        $users = Support::userNames($all->pluck('owner_id')->filter()->unique());

        $totalSpend = 0.0;
        $totalLeads = 0;
        $totalWonOpps = 0;
        $totalAttributedRevenue = 0.0;
        $channelCounts = [];

        $campaignRows = $all->map(function ($camp) use ($leadsPerCampaign, $wonOppsPerCampaign, &$totalSpend, &$totalLeads, &$totalWonOpps, &$totalAttributedRevenue, &$channelCounts) {
            $spend = (float) ($camp->actual_spend > 0 ? $camp->actual_spend : $camp->planned_budget);
            $leads = (int) ($leadsPerCampaign[$camp->id] ?? 0);
            $wonData = $wonOppsPerCampaign[$camp->id] ?? null;
            $wonCount = (int) ($wonData->won_count ?? 0);
            $wonRev = (float) ($wonData->won_rev ?? 0.0);

            $cpl = ($spend > 0 && $leads > 0) ? round($spend / $leads, 2) : 0.0;
            $roi = ($spend > 0 && $wonRev > 0) ? round((($wonRev - $spend) / $spend) * 100, 1) : null;

            $totalSpend += $spend;
            $totalLeads += $leads;
            $totalWonOpps += $wonCount;
            $totalAttributedRevenue += $wonRev;

            $ch = (string) ($camp->channel ?: 'Direct');
            $channelCounts[$ch] = ($channelCounts[$ch] ?? 0) + $leads;

            return [
                'id' => $camp->id,
                'campaign' => Support::link($camp->number ? $camp->number.' · '.$camp->name : $camp->name, '/crm/campaigns/'.$camp->id),
                'channel' => ucfirst(str_replace('_', ' ', (string) $camp->channel ?: 'Direct')),
                'status' => ucfirst((string) $camp->status),
                'spend' => ($camp->currency ?: 'ETB').' '.number_format($spend, 2),
                'leads' => $leads,
                'cpl' => $cpl > 0 ? ($camp->currency ?: 'ETB').' '.number_format($cpl, 2) : '—',
                'won' => $wonCount,
                'revenue' => ($camp->currency ?: 'ETB').' '.number_format($wonRev, 2),
                'roi' => $roi !== null ? ($roi >= 0 ? '+'.$roi.'%' : $roi.'%') : '—',
            ];
        });

        $overallCpl = ($totalSpend > 0 && $totalLeads > 0) ? round($totalSpend / $totalLeads, 2) : 0.0;
        $overallRoi = ($totalSpend > 0 && $totalAttributedRevenue > 0) ? round((($totalAttributedRevenue - $totalSpend) / $totalSpend) * 100, 1) : null;

        $r->card('Total Spend', number_format($totalSpend, 2), 'Total investment across campaigns', 'neutral');
        $r->card('Leads Generated', $totalLeads, 'Total acquired leads', 'good');
        $r->card('Cost Per Lead (CPL)', $overallCpl > 0 ? number_format($overallCpl, 2) : '—', 'Blended cost to acquire each lead', $overallCpl > 0 ? 'neutral' : 'good');
        $r->card('Won Opportunities', $totalWonOpps, 'Successful opportunities converted', 'good');
        $r->card('Attributed Revenue', number_format($totalAttributedRevenue, 2), 'Revenue directly tied to campaigns', 'good');
        $r->card('Overall ROI', $overallRoi !== null ? ($overallRoi >= 0 ? '+'.$overallRoi.'%' : $overallRoi.'%') : '—', 'Marketing return on investment', $overallRoi !== null && $overallRoi >= 100 ? 'good' : 'neutral');

        $chartPoints = [];
        foreach ($channelCounts as $chName => $cnt) {
            $chartPoints[] = [
                'key' => strtolower($chName),
                'label' => $chName,
                'value' => $cnt,
            ];
        }
        $r->chart('Leads generated by channel', $chartPoints, 'bar', 'Leads');

        $r->section(
            'Campaign ROI & Attribution',
            [
                'campaign' => 'Campaign',
                'channel' => 'Channel',
                'status' => 'Status',
                'spend' => 'Spend',
                'leads' => 'Leads',
                'cpl' => 'Cost Per Lead',
                'won' => 'Won Deals',
                'revenue' => 'Attributed Revenue',
                'roi' => 'ROI %',
            ],
            $campaignRows->take($ctx->limit)->all(),
            'Marketing campaigns ranked with financial attribution metrics and acquisition efficiency.',
            $truncated
        );

        return $r;
    }
}
