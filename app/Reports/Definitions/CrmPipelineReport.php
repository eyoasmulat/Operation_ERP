<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class CrmPipelineReport extends Report
{
    public function key(): string
    {
        return 'crm-pipeline';
    }

    public function title(): string
    {
        return 'CRM pipeline report';
    }

    public function description(): string
    {
        return 'Open pipeline by stage with weighted value, deals won and lost in the period, closing dates and the lead funnel.';
    }

    public function group(): string
    {
        return 'CRM';
    }

    public function requires(): array
    {
        return ['crm_opportunities.view'];
    }

    public function filters(): array
    {
        return [
            'period',
            'user',
            'pipeline_stage',
            'deal_status',
            'lead_source',
            'organization',
        ];
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $q = $this->queries($ctx);
        $today = $ctx->todayDate();
        $soon = $ctx->today->addDays(30)->toDateString();
        $in7Days = $ctx->today->addDays(7)->toDateString();

        $stages = DB::table('pipeline_stages')->orderBy('sort_order')->get()->keyBy('id');
        $openStages = $stages->filter(fn ($s) => ! $s->is_won && ! $s->is_lost);
        $wonStages = $stages->filter(fn ($s) => (bool) $s->is_won);
        $lostStages = $stages->filter(fn ($s) => (bool) $s->is_lost);

        $openIds = $openStages->keys()->map(fn ($id) => (int) $id)->all();
        $wonIds = $wonStages->keys()->map(fn ($id) => (int) $id)->all();
        $lostIds = $lostStages->keys()->map(fn ($id) => (int) $id)->all();

        $leadSources = DB::table('lead_sources')->get()->keyBy('id');

        // Scoped opportunities builder respecting filters
        $oppScoped = $q->opportunities();
        if ($ctx->pipelineStageId !== null) {
            $oppScoped->where('opportunities.pipeline_stage_id', $ctx->pipelineStageId);
        }
        if ($ctx->organizationId !== null) {
            $oppScoped->where('opportunities.organization_id', $ctx->organizationId);
        }
        if ($ctx->dealStatus !== null) {
            if ($ctx->dealStatus === 'open') {
                $oppScoped->whereIn('opportunities.pipeline_stage_id', $openIds);
            } elseif ($ctx->dealStatus === 'won') {
                $oppScoped->where(fn ($w) => $w->whereNotNull('opportunities.won_at')->orWhereIn('opportunities.pipeline_stage_id', $wonIds));
            } elseif ($ctx->dealStatus === 'lost') {
                $oppScoped->where(fn ($w) => $w->whereNotNull('opportunities.lost_at')->orWhereIn('opportunities.pipeline_stage_id', $lostIds));
            }
        }
        if ($ctx->leadSourceId !== null) {
            $oppScoped->whereExists(function ($sq) use ($ctx) {
                $sq->select(DB::raw(1))->from('leads')
                    ->whereColumn('leads.id', 'opportunities.lead_id')
                    ->where('leads.source_id', $ctx->leadSourceId);
            });
        }

        // Fetch all active open opportunities matching filters
        $openOppsQuery = (clone $oppScoped)
            ->whereIn('opportunities.pipeline_stage_id', $openIds);
        $allOpenOpps = (clone $openOppsQuery)
            ->select(
                'opportunities.id',
                'opportunities.number',
                'opportunities.name',
                'opportunities.lead_id',
                'opportunities.customer_id',
                'opportunities.organization_id',
                'opportunities.pipeline_stage_id',
                'opportunities.estimated_amount',
                'opportunities.probability',
                'opportunities.currency',
                'opportunities.expected_close_date',
                'opportunities.actual_close_date',
                'opportunities.owner_id',
                'opportunities.created_at',
                'opportunities.updated_at'
            )
            ->get();

        $openOppIds = $allOpenOpps->pluck('id')->map(fn ($id) => (int) $id)->all();

        // Stage history for open opportunities & stage durations
        $stageHistories = DB::table('opportunity_stage_histories')
            ->whereIn('opportunity_id', (clone $oppScoped)->select('opportunities.id'))
            ->orderBy('created_at')
            ->get();
        $historiesByOpp = $stageHistories->groupBy('opportunity_id');

        // Activities linked to opportunities (when user has permission)
        $activities = $ctx->user->can('crm_activities.view')
            ? $q->activities()->get()
            : collect();

        $oppActivityMap = [];
        if ($activities->isNotEmpty()) {
            foreach ($activities as $act) {
                if ($act->related_type === 'opportunity' && $act->related_id !== null) {
                    $oppId = (int) $act->related_id;
                    $oppActivityMap[$oppId][] = $act;
                }
            }

            // Also check activity_links
            $links = DB::table('activity_links')
                ->whereIn('activity_id', $activities->pluck('id')->all())
                ->whereNotNull('opportunity_id')
                ->get();
            $actsById = $activities->keyBy('id');
            foreach ($links as $link) {
                $act = $actsById->get($link->activity_id);
                if ($act) {
                    $oppActivityMap[(int) $link->opportunity_id][] = $act;
                }
            }
        }

        // Precompute activity and stage timing for open opportunities
        $stagnantCount = 0;
        $noFollowUpCount = 0;
        $closingWithin7DaysCount = 0;
        $atRiskCount = 0;
        $sumDaysInStage = 0;
        $stuckOpportunityRows = [];

        foreach ($allOpenOpps as $opp) {
            $oppId = (int) $opp->id;
            $oppActs = $oppActivityMap[$oppId] ?? [];
            $latestAct = null;
            if (! empty($oppActs)) {
                usort($oppActs, fn ($a, $b) => strcmp($b->completed_at ?? $b->created_at, $a->completed_at ?? $a->created_at));
                $latestAct = $oppActs[0];
            }

            $lastActDate = $latestAct ? substr($latestAct->completed_at ?? $latestAct->created_at, 0, 10) : substr($opp->created_at, 0, 10);
            $daysSinceAct = Support::days($lastActDate, $today);

            // Days in current stage
            $oppHistory = $historiesByOpp->get($oppId);
            $enteredStageAt = null;
            if ($oppHistory) {
                $lastTransition = $oppHistory->where('to_stage_id', $opp->pipeline_stage_id)->last();
                if ($lastTransition) {
                    $enteredStageAt = substr($lastTransition->created_at, 0, 10);
                }
            }
            if ($enteredStageAt === null) {
                $enteredStageAt = substr($opp->created_at, 0, 10);
            }
            $daysInStage = Support::days($enteredStageAt, $today);
            $sumDaysInStage += $daysInStage;

            $isStagnant = $daysSinceAct > 14;
            $isOverdue = $opp->expected_close_date !== null && $opp->expected_close_date < $today;
            $isDue7 = $opp->expected_close_date !== null && $opp->expected_close_date >= $today && $opp->expected_close_date <= $in7Days;

            if ($isStagnant) {
                $stagnantCount++;
            }
            if ($daysSinceAct > 7) {
                $noFollowUpCount++;
            }
            if ($isDue7) {
                $closingWithin7DaysCount++;
            }
            if ($isOverdue || $isStagnant) {
                $atRiskCount++;
            }

            // Record for stuck deals table if overdue or stagnant
            if ($isOverdue || $isStagnant) {
                $stuckOpportunityRows[] = [
                    'opp' => $opp,
                    'days_in_stage' => $daysInStage,
                    'days_since_act' => $daysSinceAct,
                    'last_activity_type' => $latestAct ? Support::humanize($latestAct->type) : 'None Recorded',
                    'risk_status' => $isOverdue && $isStagnant ? 'Critical (Overdue & Stagnant)' : ($isOverdue ? 'Overdue Close' : 'Stagnant (>14d)'),
                ];
            }
        }

        // Section 0: Open Pipeline by Stage calculation
        $openByStage = (clone $openOppsQuery)
            ->selectRaw('opportunities.pipeline_stage_id as stage_id, opportunities.currency as currency, count(*) as c, sum(opportunities.estimated_amount) as amount')
            ->groupBy('opportunities.pipeline_stage_id', 'opportunities.currency')
            ->get();

        $stageRows = [];
        $perCurrency = [];
        $totalOpenAmount = 0.0;
        $totalWeightedAmount = 0.0;
        $totalOpenCount = $allOpenOpps->count();

        // Calculate stage duration metrics from history
        $stageDurationMap = [];
        foreach ($stageHistories as $sh) {
            if ($sh->to_stage_id) {
                $stageDurationMap[$sh->to_stage_id][] = $sh;
            }
        }

        foreach ($openByStage as $row) {
            $stage = $stages->get((int) $row->stage_id);
            $prob = (int) ($stage->win_probability ?? 0);
            $amount = (float) $row->amount;
            $weighted = $amount * $prob / 100;

            $perCurrency[$row->currency] ??= ['count' => 0, 'amount' => 0.0, 'weighted' => 0.0];
            $perCurrency[$row->currency]['count'] += (int) $row->c;
            $perCurrency[$row->currency]['amount'] += $amount;
            $perCurrency[$row->currency]['weighted'] += $weighted;

            $totalOpenAmount += $amount;
            $totalWeightedAmount += $weighted;

            // Stage specific metrics among open opps in this stage & currency
            $stageOpps = $allOpenOpps->where('pipeline_stage_id', $row->stage_id)->where('currency', $row->currency);
            $stageOverdue = $stageOpps->filter(fn ($o) => $o->expected_close_date !== null && $o->expected_close_date < $today)->count();
            $stageStagnant = 0;
            $stageAtRisk = 0;
            $stageDaysSum = 0;
            foreach ($stageOpps as $so) {
                $soActs = $oppActivityMap[(int) $so->id] ?? [];
                $soLastAct = ! empty($soActs) ? ($soActs[0]->completed_at ?? $soActs[0]->created_at) : $so->created_at;
                $soDaysAct = Support::days(substr($soLastAct, 0, 10), $today);
                $isStag = $soDaysAct > 14;
                $isOver = $so->expected_close_date !== null && $so->expected_close_date < $today;
                if ($isStag) {
                    $stageStagnant++;
                }
                if ($isStag || $isOver) {
                    $stageAtRisk++;
                }
                $soHist = $historiesByOpp->get((int) $so->id);
                $soEntered = $soHist ? ($soHist->where('to_stage_id', $so->pipeline_stage_id)->last()?->created_at ?? $so->created_at) : $so->created_at;
                $stageDaysSum += Support::days(substr($soEntered, 0, 10), $today);
            }
            $avgDaysStage = $stageOpps->count() > 0 ? round($stageDaysSum / $stageOpps->count(), 1) : 0;

            $stageRows[] = [
                '_order' => (int) ($stage->sort_order ?? 0),
                'stage' => $stage->name ?? 'Stage #'.$row->stage_id,
                'currency' => $row->currency,
                'count' => (int) $row->c,
                'amount' => Support::money($amount),
                'probability' => $prob.'%',
                'weighted' => Support::money($weighted),
                'avg_days_in_stage' => $avgDaysStage.' days',
                'overdue_deals' => $stageOverdue,
                'stagnant_deals' => $stageStagnant,
                'at_risk_deals' => $stageAtRisk,
                'expected_close_value' => Support::money($amount),
            ];
        }

        usort($stageRows, fn (array $a, array $b) => [$a['_order'], $a['currency']] <=> [$b['_order'], $b['currency']]);
        $stageRows = array_map(function (array $row): array {
            unset($row['_order']);

            return $row;
        }, $stageRows);

        // Won & Lost in period
        $won = $this->closedWithFilter($ctx, 'won_at', $wonIds);
        $lost = $this->closedWithFilter($ctx, 'lost_at', $lostIds);
        $wonCount = (int) array_sum(array_column($won, 'count'));
        $lostCount = (int) array_sum(array_column($lost, 'count'));

        // All closed opportunities in period for detailed Win/Loss table
        $closedOpps = $ctx->applyPeriod(
            (clone $oppScoped)->where(fn ($w) => $w->whereNotNull('opportunities.won_at')->orWhereNotNull('opportunities.lost_at')),
            'opportunities.created_at',
            true
        )
            ->select(
                'opportunities.id',
                'opportunities.number',
                'opportunities.name',
                'opportunities.lead_id',
                'opportunities.organization_id',
                'opportunities.owner_id',
                'opportunities.pipeline_stage_id',
                'opportunities.estimated_amount',
                'opportunities.currency',
                'opportunities.expected_close_date',
                'opportunities.actual_close_date',
                'opportunities.won_at',
                'opportunities.lost_at',
                'opportunities.lost_reason',
                'opportunities.created_at'
            )
            ->orderByDesc('opportunities.created_at')
            ->limit($ctx->limit + 1)
            ->get();

        $closedTruncated = $closedOpps->count() > $ctx->limit;
        $closedOpps = $closedOpps->take($ctx->limit);

        // Fetch user and organization names
        $allOrgIds = $allOpenOpps->pluck('organization_id')
            ->merge($closedOpps->pluck('organization_id'))
            ->filter()
            ->unique()
            ->values();
        $orgNames = $allOrgIds->isEmpty()
            ? []
            : DB::table('organizations')->whereIn('id', $allOrgIds)->pluck('name', 'id')->all();

        $allUserIds = $allOpenOpps->pluck('owner_id')
            ->merge($closedOpps->pluck('owner_id'))
            ->merge($activities->pluck('owner_id'))
            ->merge($activities->pluck('performed_by_user_id'))
            ->filter()
            ->unique()
            ->values();
        $people = Support::userNames($allUserIds);

        // Calculate average sales cycle
        $totalSalesCycleDays = 0;
        $closedDealsWithDates = 0;
        foreach ($closedOpps as $co) {
            $endDate = $co->actual_close_date ?? ($co->won_at ? substr($co->won_at, 0, 10) : ($co->lost_at ? substr($co->lost_at, 0, 10) : null));
            if ($endDate !== null) {
                $totalSalesCycleDays += Support::days(substr($co->created_at, 0, 10), $endDate);
                $closedDealsWithDates++;
            }
        }
        $avgSalesCycle = $closedDealsWithDates > 0 ? round($totalSalesCycleDays / $closedDealsWithDates, 1) : 0;
        $avgDaysInCurrentStage = $totalOpenCount > 0 ? round($sumDaysInStage / $totalOpenCount, 1) : 0;
        $avgDealSize = $totalOpenCount > 0 ? round($totalOpenAmount / $totalOpenCount, 2) : 0.0;

        // Closing within 30 days or already late (Preserved Section 3)
        $closing = (clone $openOppsQuery)
            ->join('pipeline_stages', 'pipeline_stages.id', '=', 'opportunities.pipeline_stage_id')
            ->whereNotNull('opportunities.expected_close_date')
            ->where('opportunities.expected_close_date', '<=', $soon)
            ->select(
                'opportunities.id',
                'opportunities.number',
                'opportunities.name',
                'opportunities.estimated_amount',
                'opportunities.currency',
                'opportunities.expected_close_date',
                'opportunities.owner_id',
                'pipeline_stages.name as stage_name'
            )
            ->orderBy('opportunities.expected_close_date')
            ->limit($ctx->limit + 1)
            ->get();

        $truncatedClosing = $closing->count() > $ctx->limit;
        $closing = $closing->take($ctx->limit);
        $overdueClose = $closing->filter(fn ($o) => $o->expected_close_date < $today)->count();

        // Open pipeline by owner (Preserved Section 2)
        $ownerRows = (clone $openOppsQuery)
            ->selectRaw('opportunities.owner_id as owner_id, opportunities.currency as currency, count(*) as c, sum(opportunities.estimated_amount) as amount')
            ->groupBy('opportunities.owner_id', 'opportunities.currency')
            ->get();

        // Leads processing (if crm_leads.view)
        $leadsQuery = $q->leads();
        if ($ctx->leadSourceId !== null) {
            $leadsQuery->where('leads.source_id', $ctx->leadSourceId);
        }
        if ($ctx->organizationId !== null) {
            $leadsQuery->where('leads.organization_id', $ctx->organizationId);
        }

        $leadsCreated = 0;
        $leadsConverted = 0;
        $totalLeads = 0;
        $qualifiedLeadsCount = 0;
        $convertedToOppCount = 0;
        $convertedToCustCount = 0;
        $untouched24Count = 0;
        $untouched48Count = 0;
        $byStatus = collect();
        $sourceStats = [];

        if ($ctx->user->can('crm_leads.view')) {
            $leadsCreated = $ctx->applyPeriod(clone $leadsQuery, 'leads.created_at', true)->count();
            $leadsConverted = $ctx->applyPeriod((clone $leadsQuery)->whereNotNull('leads.converted_at'), 'leads.converted_at', true)->count();
            $byStatus = (clone $leadsQuery)->selectRaw('leads.status as status, count(*) as c')->groupBy('leads.status')->orderBy('leads.status')->get();

            $allLeads = (clone $leadsQuery)->select('id', 'source_id', 'status', 'first_response_at', 'converted_at', 'converted_opportunity_id', 'converted_customer_id', 'disqualification_reason', 'created_at')->get();
            $totalLeads = $allLeads->count();
            $now = now();

            foreach ($allLeads as $lead) {
                if (in_array($lead->status, ['qualified', 'converted'], true)) {
                    $qualifiedLeadsCount++;
                }
                if ($lead->converted_opportunity_id !== null) {
                    $convertedToOppCount++;
                }
                if ($lead->converted_customer_id !== null) {
                    $convertedToCustCount++;
                }

                $leadCreated = Carbon::parse($lead->created_at);
                if ($lead->status === 'new' && $lead->first_response_at === null) {
                    if ($now->diffInHours($leadCreated) >= 48) {
                        $untouched48Count++;
                        $untouched24Count++;
                    } elseif ($now->diffInHours($leadCreated) >= 24) {
                        $untouched24Count++;
                    }
                }

                $srcId = (int) ($lead->source_id ?: 0);
                $sourceStats[$srcId] ??= [
                    'created' => 0,
                    'qualified' => 0,
                    'converted' => 0,
                    'disqualified' => 0,
                    'loss_reasons' => [],
                ];
                $sourceStats[$srcId]['created']++;
                if (in_array($lead->status, ['qualified', 'converted'], true)) {
                    $sourceStats[$srcId]['qualified']++;
                }
                if ($lead->converted_at !== null) {
                    $sourceStats[$srcId]['converted']++;
                }
                if ($lead->status === 'unqualified') {
                    $sourceStats[$srcId]['disqualified']++;
                    if (! empty($lead->disqualification_reason)) {
                        $sourceStats[$srcId]['loss_reasons'][] = $lead->disqualification_reason;
                    }
                }
            }
        }

        $r = ReportResult::make()->skipSectionCharts();
        ksort($perCurrency);

        // Group 1: Pipeline Overview (Preserve all existing KPI cards)
        foreach (array_slice($perCurrency, 0, 3, true) as $currency => $v) {
            $r->card('Open pipeline ('.$currency.')', Support::money($v['amount']), $v['count'].' deals, weighted '.Support::money($v['weighted']), 'neutral', null, 'Pipeline Overview');
        }

        if ($perCurrency === []) {
            $r->card('Open pipeline', 0, 'No open deals', 'neutral', null, 'Pipeline Overview');
        }

        $r->card('Deals won in period', $wonCount, $this->totals($won), 'good', null, 'Pipeline Overview')
            ->card('Deals lost in period', $lostCount, $this->totals($lost), $lostCount > 0 ? 'warn' : 'neutral', null, 'Pipeline Overview')
            ->card('Win rate', Support::pct($wonCount, $wonCount + $lostCount), 'Won ÷ (won + lost) in the period', 'neutral', null, 'Pipeline Overview')
            ->card('Past expected close date', $overdueClose, null, $overdueClose > 0 ? 'bad' : 'good', null, 'Pipeline Overview');

        if ($ctx->user->can('crm_leads.view')) {
            $r->card('New leads in period', $leadsCreated, null, 'neutral', null, 'Pipeline Overview')
                ->card('Leads converted in period', $leadsConverted, Support::pct($leadsConverted, $leadsCreated).' of new leads', 'good', null, 'Pipeline Overview');
        }

        // Group 2: Pipeline Performance
        $r->card('Total Open Deals', $totalOpenCount, null, 'neutral', null, 'Pipeline Performance')
            ->card('Total Open Pipeline Value', Support::money($totalOpenAmount), count($perCurrency) > 1 ? implode(', ', array_keys($perCurrency)) : null, 'neutral', null, 'Pipeline Performance')
            ->card('Weighted Forecast', Support::money($totalWeightedAmount), 'Stage probability weighted', 'good', null, 'Pipeline Performance')
            ->card('Average Deal Size', Support::money($avgDealSize), 'Open deals average', 'neutral', null, 'Pipeline Performance')
            ->card('Average Sales Cycle (Days)', $avgSalesCycle.' days', $closedDealsWithDates.' closed deals evaluated', 'neutral', null, 'Pipeline Performance')
            ->card('Total Won Revenue', $this->totals($won), $wonCount.' won deals', 'good', null, 'Pipeline Performance')
            ->card('Total Lost Value', $this->totals($lost), $lostCount.' lost deals', $lostCount > 0 ? 'warn' : 'neutral', null, 'Pipeline Performance');

        // Group 3: Pipeline Health
        $r->card('Stagnant Deals (No Activity >14 Days)', $stagnantCount, null, $stagnantCount > 0 ? 'warn' : 'good', null, 'Pipeline Health')
            ->card('Deals Without Recent Follow-Up', $noFollowUpCount, 'No logged activity in past 7 days', $noFollowUpCount > 0 ? 'warn' : 'good', null, 'Pipeline Health')
            ->card('Deals Due for Closing Within 7 Days', $closingWithin7DaysCount, null, 'neutral', null, 'Pipeline Health')
            ->card('Deals At Risk', $atRiskCount, 'Past close date or inactive >14 days', $atRiskCount > 0 ? 'bad' : 'good', null, 'Pipeline Health')
            ->card('Average Days in Current Stage', $avgDaysInCurrentStage.' days', 'Across active open deals', 'neutral', null, 'Pipeline Health');

        // Group 4: Lead Conversion (if crm_leads.view)
        if ($ctx->user->can('crm_leads.view')) {
            $r->card('Total Qualified Leads', $qualifiedLeadsCount, null, 'neutral', null, 'Lead Conversion')
                ->card('Lead Qualification Rate (%)', Support::pct($qualifiedLeadsCount, $totalLeads), $qualifiedLeadsCount.' of '.$totalLeads.' leads', 'good', null, 'Lead Conversion')
                ->card('Lead-to-Opportunity Conversion Rate (%)', Support::pct($convertedToOppCount, $totalLeads), $convertedToOppCount.' opportunities created', 'good', null, 'Lead Conversion')
                ->card('Lead-to-Customer Conversion Rate (%)', Support::pct($convertedToCustCount, $totalLeads), $convertedToCustCount.' converted to customer', 'good', null, 'Lead Conversion')
                ->card('Untouched Leads (>24 Hours)', $untouched24Count, 'New leads waiting first response', $untouched24Count > 0 ? 'warn' : 'good', null, 'Lead Conversion')
                ->card('Untouched Leads (>48 Hours)', $untouched48Count, 'Breached 48-hour SLA', $untouched48Count > 0 ? 'bad' : 'good', null, 'Lead Conversion');
        }

        // CHARTS
        // Chart A: Opportunity Win/Loss Analysis
        $r->chart('Opportunity Win/Loss Analysis', [
            ['label' => 'Won Deals', 'value' => $wonCount],
            ['label' => 'Lost Deals', 'value' => $lostCount],
            ['label' => 'Open Deals', 'value' => $totalOpenCount],
        ], 'donut');

        // Chart B: Weighted Sales Forecast Trend by Pipeline Stage
        $stageForecastRows = [];
        foreach ($openStages as $stage) {
            $stageOpps = $allOpenOpps->where('pipeline_stage_id', $stage->id);
            $stageAmount = $stageOpps->sum('estimated_amount');
            $stageWeighted = $stageAmount * ((int) ($stage->win_probability ?? 0)) / 100;
            $stageForecastRows[] = [
                'key' => 'stage-'.$stage->id,
                'label' => $stage->name,
                'values' => [
                    'pipeline' => round($stageAmount, 2),
                    'weighted' => round($stageWeighted, 2),
                ],
            ];
        }
        $r->seriesChart('Weighted Sales Forecast by Stage', $stageForecastRows, [
            ['key' => 'pipeline', 'label' => 'Pipeline Value', 'color' => '#0057C6'],
            ['key' => 'weighted', 'label' => 'Weighted Forecast', 'color' => '#16a34a'],
        ]);

        // Chart D: Deal Velocity Analysis (Average Days in Each Stage)
        $velocityPoints = [];
        foreach ($openStages as $stage) {
            $stageOpps = $allOpenOpps->where('pipeline_stage_id', $stage->id);
            $sumDays = 0;
            foreach ($stageOpps as $so) {
                $soHist = $historiesByOpp->get((int) $so->id);
                $soEntered = $soHist ? ($soHist->where('to_stage_id', $so->pipeline_stage_id)->last()?->created_at ?? $so->created_at) : $so->created_at;
                $sumDays += Support::days(substr($soEntered, 0, 10), $today);
            }
            $avgDays = $stageOpps->count() > 0 ? round($sumDays / $stageOpps->count(), 1) : 0;
            $velocityPoints[] = [
                'key' => 'stage-vel-'.$stage->id,
                'label' => $stage->name,
                'value' => $avgDays,
            ];
        }
        $r->chart('Deal Velocity Analysis (Avg Days in Stage)', $velocityPoints, 'column');

        // Chart E: Lead Source Distribution (if crm_leads.view)
        if ($ctx->user->can('crm_leads.view')) {
            $sourcePoints = [];
            foreach ($sourceStats as $srcId => $sStat) {
                $srcName = $leadSources->get($srcId)?->name ?? ($srcId === 0 ? 'Direct / Unknown' : 'Source #'.$srcId);
                $sourcePoints[] = [
                    'key' => 'src-'.$srcId,
                    'label' => $srcName,
                    'value' => $sStat['created'],
                ];
            }
            $r->chart('Lead Source Distribution', $sourcePoints, 'donut');
        }

        // SECTIONS
        // Section 0: Open Pipeline by Stage (Preserved and Enhanced)
        $r->section('Open pipeline by stage', [
            'stage' => 'Stage',
            'currency' => 'Currency',
            'count' => 'Deals',
            'amount' => 'Value',
            'probability' => 'Win probability',
            'weighted' => 'Weighted value',
            'avg_days_in_stage' => 'Average Days in Stage',
            'overdue_deals' => 'Overdue Deals',
            'stagnant_deals' => 'Stagnant Deals',
            'at_risk_deals' => 'At-Risk Deals',
            'expected_close_value' => 'Expected Close Value',
        ], $stageRows, 'Weighted value = value × the stage\'s win probability. Stages are the configured pipeline stages.');

        // Section 1: Won and Lost in the Period (Preserved)
        $r->section('Won and lost in the period', [
            'result' => 'Result',
            'currency' => 'Currency',
            'count' => 'Deals',
            'amount' => 'Value',
        ], [
            ...array_map(fn (array $v) => ['result' => 'Won', 'currency' => $v['currency'], 'count' => $v['count'], 'amount' => Support::money($v['amount'])], $won),
            ...array_map(fn (array $v) => ['result' => 'Lost', 'currency' => $v['currency'], 'count' => $v['count'], 'amount' => Support::money($v['amount'])], $lost),
        ]);

        // Section 2: Open Pipeline by Owner (Preserved)
        $r->section('Open pipeline by owner', [
            'owner' => 'Owner',
            'currency' => 'Currency',
            'count' => 'Deals',
            'amount' => 'Value',
        ], $ownerRows
            ->map(fn ($row) => ['owner' => $people[(int) $row->owner_id] ?? '—', 'currency' => $row->currency, 'count' => (int) $row->c, 'amount' => Support::money($row->amount)])
            ->sortBy('owner')->values()->all());

        // Section 3: Closing Within 30 Days or Already Late (Preserved)
        $r->section('Closing within 30 days or already late', [
            'number' => 'Opportunity',
            'name' => 'Name',
            'stage' => 'Stage',
            'amount' => 'Value',
            'currency' => 'Currency',
            'close' => 'Expected close',
            'timing' => 'Timing',
            'owner' => 'Owner',
        ], $closing->map(function ($o) use ($today, $people) {
            $days = (int) Support::days($today, $o->expected_close_date);

            return [
                'number' => Support::link((string) $o->number, '/crm/opportunities/'.$o->id),
                'name' => $o->name,
                'stage' => $o->stage_name,
                'amount' => Support::money($o->estimated_amount),
                'currency' => $o->currency,
                'close' => Support::date($o->expected_close_date),
                'timing' => $days < 0 ? abs($days).' days late' : 'in '.$days.' days',
                'owner' => $people[(int) $o->owner_id] ?? '—',
            ];
        })->all(), null, $truncatedClosing);

        // Section 4: Leads by Status (Preserved, if crm_leads.view)
        if ($ctx->user->can('crm_leads.view')) {
            $r->section('Leads by status', [
                'status' => 'Status',
                'count' => 'Leads',
            ], $byStatus->map(fn ($s) => ['status' => Support::humanize($s->status), 'count' => (int) $s->c])->all(), 'All current leads you can see.');
        }

        // Section 5: Opportunity Win/Loss Details (New)
        $winLossDetailRows = $closedOpps->map(function ($co) use ($stages, $people, $orgNames) {
            $stage = $stages->get((int) $co->pipeline_stage_id);
            $isWon = $co->won_at !== null || ($stage && $stage->is_won);
            $outcome = $isWon ? 'Won' : 'Lost';

            $endDate = $co->actual_close_date ?? ($co->won_at ? substr($co->won_at, 0, 10) : ($co->lost_at ? substr($co->lost_at, 0, 10) : null));
            $salesCycle = $endDate !== null ? Support::days(substr($co->created_at, 0, 10), $endDate) : '—';

            return [
                'number' => Support::link((string) $co->number, '/crm/opportunities/'.$co->id),
                'name' => $co->name,
                'customer' => $orgNames[(int) $co->organization_id] ?? '—',
                'owner' => $people[(int) $co->owner_id] ?? '—',
                'stage' => $stage->name ?? 'Stage #'.$co->pipeline_stage_id,
                'amount' => Support::money($co->estimated_amount).' '.$co->currency,
                'close' => Support::date($co->expected_close_date),
                'actual_close' => Support::date($endDate),
                'outcome' => $outcome,
                'loss_reason' => $co->lost_reason ?: '—',
                'sales_cycle' => is_numeric($salesCycle) ? $salesCycle.' days' : '—',
            ];
        })->all();

        $r->section('Opportunity Win/Loss Details', [
            'number' => 'Opportunity',
            'name' => 'Opportunity Name',
            'customer' => 'Organization / Customer',
            'owner' => 'Sales Representative',
            'stage' => 'Pipeline Stage',
            'amount' => 'Deal Amount',
            'close' => 'Expected Close Date',
            'actual_close' => 'Actual Closing Date',
            'outcome' => 'Outcome',
            'loss_reason' => 'Loss Reason',
            'sales_cycle' => 'Sales Cycle (Days)',
        ], $winLossDetailRows, 'Detailed record of closed opportunities with outcomes, closing dates, sales cycles, and loss reasons.', $closedTruncated, 'No closed opportunities recorded for this period.');

        // Section 6: Sales Representative Performance (New)
        $reps = $allOpenOpps->pluck('owner_id')
            ->merge($closedOpps->pluck('owner_id'))
            ->filter()
            ->unique();
        $repRows = [];

        foreach ($reps as $repId) {
            $repId = (int) $repId;
            $repOpen = $allOpenOpps->where('owner_id', $repId);
            $repClosed = $closedOpps->where('owner_id', $repId);

            $repOpenCount = $repOpen->count();
            $repOpenVal = $repOpen->sum('estimated_amount');
            $repWeighted = $repOpen->sum(fn ($o) => $o->estimated_amount * ($stages->get($o->pipeline_stage_id)?->win_probability ?? 0) / 100);

            $repWon = $repClosed->filter(fn ($c) => $c->won_at !== null || ($stages->get($c->pipeline_stage_id)?->is_won ?? false));
            $repLost = $repClosed->filter(fn ($c) => $c->lost_at !== null || ($stages->get($c->pipeline_stage_id)?->is_lost ?? false));
            $repWonCount = $repWon->count();
            $repLostCount = $repLost->count();
            $repWonRevenue = $repWon->sum('estimated_amount');

            $repWinRate = ($repWonCount + $repLostCount) > 0 ? round(($repWonCount / ($repWonCount + $repLostCount)) * 100) : 0;
            $repAvgDeal = $repOpenCount > 0 ? round($repOpenVal / $repOpenCount, 2) : 0.0;

            $repOverdue = $repOpen->filter(fn ($o) => $o->expected_close_date !== null && $o->expected_close_date < $today)->count();
            $repStagnant = 0;
            foreach ($repOpen as $ro) {
                $roActs = $oppActivityMap[(int) $ro->id] ?? [];
                $roLast = ! empty($roActs) ? ($roActs[0]->completed_at ?? $roActs[0]->created_at) : $ro->created_at;
                if (Support::days(substr($roLast, 0, 10), $today) > 14) {
                    $repStagnant++;
                }
            }

            $repActivitiesCount = $activities->filter(fn ($a) => (int) $a->owner_id === $repId || (int) $a->performed_by_user_id === $repId)->count();

            $repRows[] = [
                'owner' => $people[$repId] ?? 'Sales Rep #'.$repId,
                'open_deals' => $repOpenCount,
                'pipeline_value' => Support::money($repOpenVal),
                'weighted_forecast' => Support::money($repWeighted),
                'won_deals' => $repWonCount,
                'won_revenue' => Support::money($repWonRevenue),
                'lost_deals' => $repLostCount,
                'win_rate' => $repWinRate.'%',
                'avg_deal_size' => Support::money($repAvgDeal),
                'activities_count' => $repActivitiesCount,
                'overdue_deals' => $repOverdue,
                'stagnant_deals' => $repStagnant,
            ];
        }

        usort($repRows, fn ($a, $b) => $b['open_deals'] <=> $a['open_deals']);

        $r->section('Sales Representative Performance', [
            'owner' => 'Sales Representative',
            'open_deals' => 'Open Deals',
            'pipeline_value' => 'Open Pipeline Value',
            'weighted_forecast' => 'Weighted Forecast',
            'won_deals' => 'Won Deals',
            'won_revenue' => 'Won Revenue',
            'lost_deals' => 'Lost Deals',
            'win_rate' => 'Win Rate (%)',
            'avg_deal_size' => 'Average Deal Size',
            'activities_count' => 'Activities Logged',
            'overdue_deals' => 'Overdue Deals',
            'stagnant_deals' => 'Stagnant Deals',
        ], $repRows, 'Accountability leaderboard and performance comparison across sales representatives.', false, 'No sales representatives active in this selection.');

        // Section 7: Stuck Deals & Pipeline Hygiene (New)
        $stuckRows = [];
        foreach ($stuckOpportunityRows as $item) {
            $opp = $item['opp'];
            $stuckRows[] = [
                'number' => Support::link((string) $opp->number, '/crm/opportunities/'.$opp->id),
                'name' => $opp->name,
                'customer' => $orgNames[(int) $opp->organization_id] ?? '—',
                'owner' => $people[(int) $opp->owner_id] ?? '—',
                'stage' => $stages->get((int) $opp->pipeline_stage_id)?->name ?? '—',
                'amount' => Support::money($opp->estimated_amount).' '.$opp->currency,
                'close' => Support::date($opp->expected_close_date),
                'days_in_stage' => $item['days_in_stage'].' days',
                'days_since_activity' => $item['days_since_act'].' days ago',
                'last_activity_type' => $item['last_activity_type'],
                'risk_status' => $item['risk_status'],
            ];
        }

        $r->section('Stuck Deals & Pipeline Hygiene', [
            'number' => 'Opportunity',
            'name' => 'Opportunity Name',
            'customer' => 'Organization / Customer',
            'owner' => 'Owner',
            'stage' => 'Current Stage',
            'amount' => 'Deal Amount',
            'close' => 'Expected Close Date',
            'days_in_stage' => 'Days in Current Stage',
            'days_since_activity' => 'Days Since Last Activity',
            'last_activity_type' => 'Last Activity Type',
            'risk_status' => 'Risk Status',
        ], $stuckRows, 'Deals that have exceeded expected closing dates or remained without activity for over 14 days.', false, 'No stuck or overdue deals identified.');

        // Section 8: Sales Activity & Follow-Up Discipline (New, if crm_activities.view)
        if ($ctx->user->can('crm_activities.view') && $activities->isNotEmpty()) {
            $activityEmployeeRows = [];
            $actsByEmployee = $activities->groupBy(fn ($a) => (int) ($a->performed_by_user_id ?: $a->owner_id));

            foreach ($actsByEmployee as $empId => $empActs) {
                $totalActs = $empActs->count();
                $completedActs = $empActs->where('status', 'completed')->count();
                $cancelledActs = $empActs->where('status', 'cancelled')->count();
                $overdueActs = $empActs->filter(fn ($a) => $a->due_at !== null && $a->status === 'pending' && substr($a->due_at, 0, 10) < $today)->count();
                $escalatedActs = $empActs->whereNotNull('escalated_at')->count();

                $calls = $empActs->where('type', 'call')->count();
                $meetings = $empActs->where('type', 'meeting')->count();
                $visits = $empActs->where('type', 'visit')->count();
                $emails = $empActs->where('type', 'email')->count();

                $activityEmployeeRows[] = [
                    'employee' => $people[$empId] ?? 'Employee #'.$empId,
                    'calls' => $calls,
                    'meetings' => $meetings,
                    'visits' => $visits,
                    'emails' => $emails,
                    'completed' => $completedActs,
                    'overdue' => $overdueActs,
                    'cancelled' => $cancelledActs,
                    'escalations' => $escalatedActs,
                ];
            }

            usort($activityEmployeeRows, fn ($a, $b) => $b['completed'] <=> $a['completed']);

            $r->section('Sales Activity & Follow-Up Discipline', [
                'employee' => 'Employee',
                'calls' => 'Calls',
                'meetings' => 'Meetings',
                'visits' => 'Visits',
                'emails' => 'Emails',
                'completed' => 'Completed Activities',
                'overdue' => 'Overdue Activities',
                'cancelled' => 'Cancelled Activities',
                'escalations' => 'Escalations Triggered',
            ], $activityEmployeeRows, 'Employee activity execution, touchpoint breakdown, and follow-up discipline tracking.', false, 'No sales activities recorded.');
        }

        // Section 9: Lead Conversion & Source Effectiveness (New, if crm_leads.view)
        if ($ctx->user->can('crm_leads.view') && ! empty($sourceStats)) {
            $leadSourceRows = [];
            foreach ($sourceStats as $srcId => $sStat) {
                $srcName = $leadSources->get($srcId)?->name ?? ($srcId === 0 ? 'Direct / Unknown' : 'Source #'.$srcId);
                $convRate = $sStat['created'] > 0 ? round(($sStat['converted'] / $sStat['created']) * 100) : 0;

                // Find won revenue attributed to opportunities created from this lead source
                $srcWonRevenue = $closedOpps->filter(function ($co) use ($srcId) {
                    return $co->won_at !== null && ! empty($co->lead_id) && DB::table('leads')->where('id', $co->lead_id)->value('source_id') == $srcId;
                })->sum('estimated_amount');

                // Top loss/disqualification reason
                $reasonCounts = array_count_values($sStat['loss_reasons']);
                arsort($reasonCounts);
                $topReason = ! empty($reasonCounts) ? array_key_first($reasonCounts) : 'None';

                $leadSourceRows[] = [
                    'source' => $srcName,
                    'leads_created' => $sStat['created'],
                    'qualified' => $sStat['qualified'],
                    'converted' => $sStat['converted'],
                    'disqualified' => $sStat['disqualified'],
                    'conversion_rate' => $convRate.'%',
                    'won_revenue' => Support::money($srcWonRevenue),
                    'top_loss_reason' => $topReason,
                ];
            }

            usort($leadSourceRows, fn ($a, $b) => $b['leads_created'] <=> $a['leads_created']);

            $r->section('Lead Conversion & Source Effectiveness', [
                'source' => 'Lead Source',
                'leads_created' => 'Leads Created',
                'qualified' => 'Qualified Leads',
                'converted' => 'Converted Leads',
                'disqualified' => 'Disqualified Leads',
                'conversion_rate' => 'Conversion Rate (%)',
                'won_revenue' => 'Won Revenue',
                'top_loss_reason' => 'Top Disqualification Reason',
            ], $leadSourceRows, 'Lead generation channel efficacy, conversion percentages, and qualification benchmarks.');
        }

        // Operational Notes
        if ($atRiskCount > 0) {
            $r->note("{$atRiskCount} open deal(s) are currently at risk (overdue close date or inactive >14 days).");
        }
        if ($untouched24Count > 0) {
            $r->note("{$untouched24Count} new lead(s) have been waiting over 24 hours for first response.");
        }

        return $r;
    }

    /**
     * @param  list<int>  $stageIds
     * @return list<array{currency: string, count: int, amount: float}>
     */
    private function closedWithFilter(ReportContext $ctx, string $column, array $stageIds): array
    {
        $q = $this->queries($ctx)->opportunities();
        if ($ctx->pipelineStageId !== null) {
            $q->where('opportunities.pipeline_stage_id', $ctx->pipelineStageId);
        }
        if ($ctx->organizationId !== null) {
            $q->where('opportunities.organization_id', $ctx->organizationId);
        }
        if ($ctx->leadSourceId !== null) {
            $q->whereExists(function ($sq) use ($ctx) {
                $sq->select(DB::raw(1))->from('leads')
                    ->whereColumn('leads.id', 'opportunities.lead_id')
                    ->where('leads.source_id', $ctx->leadSourceId);
            });
        }

        return $ctx->applyPeriod($q->where(fn ($w) => $w->whereNotNull("opportunities.{$column}")->orWhereIn('opportunities.pipeline_stage_id', $stageIds)), "opportunities.{$column}", true)
            ->selectRaw('opportunities.currency as currency, count(*) as c, sum(opportunities.estimated_amount) as amount')
            ->groupBy('opportunities.currency')
            ->orderBy('opportunities.currency')
            ->get()
            ->map(fn ($row) => ['currency' => (string) $row->currency, 'count' => (int) $row->c, 'amount' => (float) $row->amount])
            ->all();
    }

    /** @param  list<array{currency: string, count: int, amount: float}>  $rows */
    private function totals(array $rows): string
    {
        return $rows === [] ? 'No deals' : implode(', ', array_map(fn (array $v) => Support::money($v['amount']).' '.$v['currency'], $rows));
    }
}
