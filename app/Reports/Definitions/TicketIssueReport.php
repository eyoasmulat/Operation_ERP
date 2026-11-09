<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;

final class TicketIssueReport extends Report
{
    public function key(): string
    {
        return 'tickets';
    }

    public function title(): string
    {
        return 'Ticket and issue report';
    }

    public function description(): string
    {
        return 'Issues, risks, blockers and requests: volumes, status, severity, ageing and resolution time.';
    }

    public function group(): string
    {
        return 'Operations';
    }

    public function requires(): array
    {
        return ['tickets.view'];
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $q = $this->queries($ctx);
        $today = $ctx->todayDate();
        $closed = Support::ticketClosed();
        $high = Support::highSeverity();
        $cap = (int) config('reports.aggregate_limit', 50000);

        $base = fn () => $q->tickets()->join('ticket_types', 'ticket_types.id', '=', 'tickets.ticket_type_id');

        // Everything reported in the period, plus everything still open (so ageing is complete).
        $rows = $base()
            ->where(function ($where) use ($ctx, $closed): void {
                $where->whereNotIn('tickets.status', $closed);

                if ($ctx->hasPeriod()) {
                    $where->orWhere(fn ($w) => $w->where('tickets.reported_on', '>=', $ctx->fromDate())->where('tickets.reported_on', '<=', $ctx->toDate()));
                } else {
                    $where->orWhereRaw('1 = 1');
                }
            })
            ->select('tickets.id', 'tickets.status', 'tickets.severity', 'tickets.priority', 'tickets.reported_on', 'tickets.resolved_at', 'tickets.target_resolution_on', 'ticket_types.name as type_name', 'ticket_types.kind')
            ->limit($cap + 1)
            ->get();

        $capped = $rows->count() > $cap;
        $rows = $rows->take($cap);

        $from = $ctx->fromDate();
        $to = $ctx->toDate();
        $inPeriod = fn ($t) => ! $ctx->hasPeriod() || ($t->reported_on >= $from && $t->reported_on <= $to);

        $reported = 0;
        $resolvedInPeriod = 0;
        $openNow = 0;
        $pastTarget = 0;
        $openHigh = 0;
        $reopened = 0;
        $byKind = [];
        $bySeverity = [];
        $byStatus = [];
        $ageing = ['0–7 days' => 0, '8–30 days' => 0, '31–90 days' => 0, 'Over 90 days' => 0];

        foreach ($rows as $t) {
            $isOpen = ! in_array($t->status, $closed, true);
            $counted = $inPeriod($t);

            if ($counted) {
                $reported++;
                $byKind[$t->kind.'|'.$t->type_name] ??= ['kind' => $t->kind, 'type' => $t->type_name, 'reported' => 0, 'open' => 0, 'resolved' => 0];
                $byKind[$t->kind.'|'.$t->type_name]['reported']++;
                $byKind[$t->kind.'|'.$t->type_name][$isOpen ? 'open' : 'resolved']++;

                $bySeverity[$t->severity] ??= ['reported' => 0, 'open' => 0];
                $bySeverity[$t->severity]['reported']++;
                $bySeverity[$t->severity]['open'] += $isOpen ? 1 : 0;

                $byStatus[$t->status] = ($byStatus[$t->status] ?? 0) + 1;
            }

            if ($t->resolved_at !== null) {
                $resolvedDay = substr($t->resolved_at, 0, 10);

                if (! $ctx->hasPeriod() || ($resolvedDay >= $from && $resolvedDay <= $to)) {
                    $resolvedInPeriod++;
                }
            }

            if ($isOpen) {
                $openNow++;
                $openHigh += in_array($t->severity, $high, true) ? 1 : 0;
                $reopened += $t->status === 'reopened' ? 1 : 0;

                if ($t->target_resolution_on !== null && $t->target_resolution_on < $today) {
                    $pastTarget++;
                }

                $age = (int) Support::days($t->reported_on, $today);
                $ageing[$age <= 7 ? '0–7 days' : ($age <= 30 ? '8–30 days' : ($age <= 90 ? '31–90 days' : 'Over 90 days'))]++;
            }
        }

        $r = ReportResult::make()->skipSectionCharts()
            ->chart('In this period', [
                ['key' => 'active', 'label' => 'Reported', 'value' => $reported],
                ['key' => 'resolved', 'label' => 'Resolved', 'value' => $resolvedInPeriod],
                ['key' => 'open', 'label' => 'Open now', 'value' => $openNow],
                ['key' => 'critical', 'label' => 'Open high severity', 'value' => $openHigh],
                ['key' => 'overdue', 'label' => 'Past target date', 'value' => $pastTarget],
            ], 'column');

        $statusPoints = [];

        foreach ($byStatus as $status => $count) {
            $statusPoints[] = ['key' => (string) $status, 'label' => Support::statusLabel('ticket', (string) $status), 'value' => $count];
        }

        if ($statusPoints !== []) {
            $r->chart('By status', $statusPoints, 'donut');
        }

        $severityPoints = [];

        foreach ($bySeverity as $severity => $v) {
            if ($v['reported'] > 0) {
                $severityPoints[] = ['key' => (string) $severity, 'label' => Support::humanize((string) $severity), 'value' => $v['reported']];
            }
        }

        if ($severityPoints !== []) {
            $r->chart('By severity', $severityPoints, 'donut');
        }

        $r->chart('Age of open tickets', array_map(
            fn (string $bucket, int $count) => ['key' => $bucket, 'label' => $bucket, 'value' => $count],
            array_keys($ageing),
            array_values($ageing),
        ), 'donut');

        $kindRows = array_map(fn (array $k) => [
            'kind' => Support::humanize($k['kind']), 'type' => $k['type'], 'reported' => $k['reported'], 'open' => $k['open'], 'resolved' => $k['resolved'],
        ], array_values($byKind));
        usort($kindRows, fn (array $a, array $b) => [$a['kind'], $a['type']] <=> [$b['kind'], $b['type']]);

        $r->section('By type', ['kind' => 'Kind', 'type' => 'Type', 'reported' => 'Reported', 'open' => 'Still open', 'resolved' => 'Closed or resolved'], $kindRows);

        if ($reopened > 0) {
            $r->note($reopened.' open tickets were reopened.');
        }

        $listing = $q->tickets();

        if ($ctx->hasPeriod()) {
            $listing->where('tickets.reported_on', '>=', $ctx->fromDate())->where('tickets.reported_on', '<=', $ctx->toDate());
        }

        $this->ticketSection($r, 'Tickets reported in the period', $listing, $ctx);

        if ($capped) {
            $r->note('More than '.number_format($cap).' tickets matched; figures cover the first '.number_format($cap).'.');
        }

        return $r;
    }
}
