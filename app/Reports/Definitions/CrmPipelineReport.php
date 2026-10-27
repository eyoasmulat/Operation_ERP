<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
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
        return ['period', 'user'];
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $q = $this->queries($ctx);
        $today = $ctx->todayDate();
        $soon = $ctx->today->addDays(30)->toDateString();

        $stages = DB::table('pipeline_stages')->orderBy('sort_order')->get()->keyBy('id');
        $openIds = $stages->filter(fn ($s) => ! $s->is_won && ! $s->is_lost)->keys()->map(fn ($id) => (int) $id)->all();

        $open = $q->opportunities()
            ->whereIn('opportunities.pipeline_stage_id', $openIds)
            ->selectRaw('opportunities.pipeline_stage_id as stage_id, opportunities.currency as currency, count(*) as c, sum(opportunities.estimated_amount) as amount')
            ->groupBy('opportunities.pipeline_stage_id', 'opportunities.currency')
            ->get();

        $stageRows = [];
        $perCurrency = [];

        foreach ($open as $row) {
            $stage = $stages->get((int) $row->stage_id);
            $weighted = (float) $row->amount * ((int) ($stage->win_probability ?? 0)) / 100;
            $perCurrency[$row->currency] ??= ['count' => 0, 'amount' => 0.0, 'weighted' => 0.0];
            $perCurrency[$row->currency]['count'] += (int) $row->c;
            $perCurrency[$row->currency]['amount'] += (float) $row->amount;
            $perCurrency[$row->currency]['weighted'] += $weighted;

            $stageRows[] = [
                '_order' => (int) ($stage->sort_order ?? 0),
                'stage' => $stage->name ?? 'Stage #'.$row->stage_id,
                'currency' => $row->currency,
                'count' => (int) $row->c,
                'amount' => Support::money($row->amount),
                'probability' => ((int) ($stage->win_probability ?? 0)).'%',
                'weighted' => Support::money($weighted),
            ];
        }

        usort($stageRows, fn (array $a, array $b) => [$a['_order'], $a['currency']] <=> [$b['_order'], $b['currency']]);
        $stageRows = array_map(function (array $row): array {
            unset($row['_order']);

            return $row;
        }, $stageRows);

        $won = $this->closed($ctx, 'won_at');
        $lost = $this->closed($ctx, 'lost_at');
        $wonCount = (int) array_sum(array_column($won, 'count'));
        $lostCount = (int) array_sum(array_column($lost, 'count'));

        $r = ReportResult::make();
        ksort($perCurrency);

        foreach (array_slice($perCurrency, 0, 3, true) as $currency => $v) {
            $r->card('Open pipeline ('.$currency.')', Support::money($v['amount']), $v['count'].' deals, weighted '.Support::money($v['weighted']));
        }

        if ($perCurrency === []) {
            $r->card('Open pipeline', 0, 'No open deals');
        }

        $r->card('Deals won in period', $wonCount, $this->totals($won), 'good')
            ->card('Deals lost in period', $lostCount, $this->totals($lost), $lostCount > 0 ? 'warn' : 'neutral')
            ->card('Win rate', Support::pct($wonCount, $wonCount + $lostCount), 'Won ÷ (won + lost) in the period');

        $r->section('Open pipeline by stage', [
            'stage' => 'Stage', 'currency' => 'Currency', 'count' => 'Deals', 'amount' => 'Value', 'probability' => 'Win probability', 'weighted' => 'Weighted value',
        ], $stageRows, 'Weighted value = value × the stage\'s win probability. Stages are the configured pipeline stages.');

        $r->section('Won and lost in the period', ['result' => 'Result', 'currency' => 'Currency', 'count' => 'Deals', 'amount' => 'Value'], [
            ...array_map(fn (array $v) => ['result' => 'Won', 'currency' => $v['currency'], 'count' => $v['count'], 'amount' => Support::money($v['amount'])], $won),
            ...array_map(fn (array $v) => ['result' => 'Lost', 'currency' => $v['currency'], 'count' => $v['count'], 'amount' => Support::money($v['amount'])], $lost),
        ]);

        $ownerRows = $q->opportunities()
            ->whereIn('opportunities.pipeline_stage_id', $openIds)
            ->selectRaw('opportunities.owner_id as owner_id, opportunities.currency as currency, count(*) as c, sum(opportunities.estimated_amount) as amount')
            ->groupBy('opportunities.owner_id', 'opportunities.currency')
            ->get();
        $names = Support::userNames($ownerRows->pluck('owner_id'));

        $r->section('Open pipeline by owner', ['owner' => 'Owner', 'currency' => 'Currency', 'count' => 'Deals', 'amount' => 'Value'], $ownerRows
            ->map(fn ($row) => ['owner' => $names[(int) $row->owner_id] ?? '—', 'currency' => $row->currency, 'count' => (int) $row->c, 'amount' => Support::money($row->amount)])
            ->sortBy('owner')->values()->all());

        $closing = $q->opportunities()
            ->join('pipeline_stages', 'pipeline_stages.id', '=', 'opportunities.pipeline_stage_id')
            ->whereIn('opportunities.pipeline_stage_id', $openIds)
            ->whereNotNull('opportunities.expected_close_date')
            ->where('opportunities.expected_close_date', '<=', $soon)
            ->select('opportunities.id', 'opportunities.number', 'opportunities.name', 'opportunities.estimated_amount', 'opportunities.currency', 'opportunities.expected_close_date', 'opportunities.owner_id', 'pipeline_stages.name as stage_name')
            ->orderBy('opportunities.expected_close_date')
            ->limit($ctx->limit + 1)
            ->get();

        $truncated = $closing->count() > $ctx->limit;
        $closing = $closing->take($ctx->limit);
        $closeNames = Support::userNames($closing->pluck('owner_id'));
        $overdueClose = $closing->filter(fn ($o) => $o->expected_close_date < $today)->count();

        $r->card('Past expected close date', $overdueClose, null, $overdueClose > 0 ? 'bad' : 'good');
        $r->section('Closing within 30 days or already late', [
            'number' => 'Opportunity', 'name' => 'Name', 'stage' => 'Stage', 'amount' => 'Value', 'currency' => 'Currency', 'close' => 'Expected close', 'timing' => 'Timing', 'owner' => 'Owner',
        ], $closing->map(function ($o) use ($today, $closeNames) {
            $days = (int) Support::days($today, $o->expected_close_date);

            return [
                'number' => Support::link((string) $o->number, '/crm/opportunities/'.$o->id),
                'name' => $o->name,
                'stage' => $o->stage_name,
                'amount' => Support::money($o->estimated_amount),
                'currency' => $o->currency,
                'close' => Support::date($o->expected_close_date),
                'timing' => $days < 0 ? abs($days).' days late' : 'in '.$days.' days',
                'owner' => $closeNames[(int) $o->owner_id] ?? '—',
            ];
        })->all(), null, $truncated);

        if ($ctx->user->can('crm_leads.view')) {
            $created = $ctx->applyPeriod($q->leads(), 'leads.created_at', true)->count();
            $converted = $ctx->applyPeriod($q->leads()->whereNotNull('leads.converted_at'), 'leads.converted_at', true)->count();
            $byStatus = $q->leads()->selectRaw('leads.status as status, count(*) as c')->groupBy('leads.status')->orderBy('leads.status')->get();

            $r->card('New leads in period', $created)
                ->card('Leads converted in period', $converted, Support::pct($converted, $created).' of new leads', 'good');
            $r->section('Leads by status', ['status' => 'Status', 'count' => 'Leads'], $byStatus->map(fn ($s) => ['status' => Support::humanize($s->status), 'count' => (int) $s->c])->all(), 'All current leads you can see.');
        }

        return $r;
    }

    /** @return list<array{currency: string, count: int, amount: float}> */
    private function closed(ReportContext $ctx, string $column): array
    {
        return $ctx->applyPeriod($this->queries($ctx)->opportunities()->whereNotNull("opportunities.{$column}"), "opportunities.{$column}", true)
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
