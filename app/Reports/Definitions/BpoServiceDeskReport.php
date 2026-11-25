<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

final class BpoServiceDeskReport extends Report
{
    public function key(): string
    {
        return 'bpo-service-desk';
    }

    public function title(): string
    {
        return 'BPO Service Desk Operations & Agent Productivity';
    }

    public function description(): string
    {
        return 'Monitors support tickets handled by BPO agents, ticket backlog, first-response speed, closure turnaround, and SLA compliance.';
    }

    public function group(): string
    {
        return 'Operations';
    }

    public function requires(): array
    {
        return ['tickets.view'];
    }

    public function defaultPreset(): string
    {
        return 'this_month';
    }

    public function filters(): array
    {
        return [
            'period',
            'unit',
            'user',
            'ticket_category',
            'ticket_status',
            'ticket_priority',
            'workflow_area',
        ];
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $cap = (int) config('reports.aggregate_limit', 50000);

        $query = $this->queries($ctx)->tickets()
            ->leftJoin('ticket_categories', 'ticket_categories.id', '=', 'tickets.ticket_category_id')
            ->leftJoin('organizational_units', 'organizational_units.id', '=', 'tickets.organizational_unit_id')
            ->select([
                'tickets.id',
                'tickets.ticket_number',
                'tickets.workflow_area',
                'tickets.title',
                'tickets.status',
                'tickets.severity',
                'tickets.priority',
                'tickets.owner_user_id',
                'tickets.reported_on',
                'tickets.first_responded_at',
                'tickets.first_response_due_at',
                'tickets.resolved_at',
                'tickets.closed_at',
                'tickets.target_resolution_on',
                'tickets.sla_breached',
                'tickets.sla_paused_seconds',
                'tickets.created_at',
                'ticket_categories.name as category_name',
                'organizational_units.name as unit_name',
            ]);

        // Default or filter by workflow_area if specified
        if ($ctx->ticketWorkflowArea !== null) {
            $query->where('tickets.workflow_area', $ctx->ticketWorkflowArea);
        } else {
            // If BPO tickets exist, prioritize them, otherwise include service desk operations
            $hasBpo = DB::table('tickets')->where('workflow_area', 'bpo')->exists();
            if ($hasBpo) {
                $query->where('tickets.workflow_area', 'bpo');
            }
        }

        if ($ctx->hasPeriod()) {
            $query->where('tickets.reported_on', '>=', $ctx->fromDate())
                ->where('tickets.reported_on', '<=', $ctx->toDate());
        }

        if ($ctx->ticketStatus !== null) {
            $query->where('tickets.status', $ctx->ticketStatus);
        }

        if ($ctx->ticketPriority !== null) {
            $query->where('tickets.priority', $ctx->ticketPriority);
        }

        if ($ctx->ticketCategoryId !== null) {
            $query->where('tickets.ticket_category_id', $ctx->ticketCategoryId);
        }

        $tickets = $query->orderByDesc('tickets.reported_on')->limit($cap + 1)->get();
        $all = $tickets->take($cap);
        $truncated = $tickets->count() > $ctx->limit;

        $r = ReportResult::make()->skipSectionCharts();

        if ($all->isEmpty()) {
            $r->card('BPO Tickets Created', 0, 'No tickets recorded', 'neutral');
            $r->card('Open Backlog', 0, 'No unresolved tickets', 'neutral');
            $r->card('Resolved / Closed', 0, 'No resolved tickets', 'neutral');
            $r->card('Avg First Response', '—', 'Response speed', 'neutral');
            $r->card('Avg Closure Time', '—', 'Resolution turnaround', 'neutral');
            $r->card('SLA Breaches', 0, 'Tickets violating SLA', 'neutral');

            $r->section('BPO Agent Productivity & Workload', [
                'agent' => 'BPO Agent',
                'total' => 'Total Assigned',
                'open' => 'Open Backlog',
                'closed' => 'Resolved',
                'avg_response' => 'Avg Response',
                'avg_closure' => 'Avg Closure',
                'sla_breaches' => 'SLA Breaches',
            ], [], 'No agent productivity records found.');

            $r->section('BPO Service Desk Ticket Records', [
                'number' => 'Ticket #',
                'title' => 'Title',
                'category' => 'Category',
                'status' => 'Status',
                'priority' => 'Priority',
                'owner' => 'Agent',
                'first_response' => 'Response (hrs)',
                'closure_time' => 'Closure (hrs)',
                'sla' => 'SLA Status',
            ], [], 'No tickets match criteria.');

            return $r;
        }

        $users = Support::userNames($all->pluck('owner_user_id')->filter()->unique());

        $totalTickets = $all->count();
        $openBacklog = 0;
        $closedCount = 0;
        $totalResponseHours = 0.0;
        $responseCount = 0;
        $totalClosureHours = 0.0;
        $closureCount = 0;
        $slaBreachCount = 0;

        $agentStats = [];

        foreach ($all as $t) {
            $ownerId = $t->owner_user_id ? (int) $t->owner_user_id : 0;
            $agentName = $ownerId > 0 ? ($users[$ownerId] ?? 'Agent #' . $ownerId) : 'Unassigned';

            if (!isset($agentStats[$ownerId])) {
                $agentStats[$ownerId] = [
                    'agent' => $agentName,
                    'total' => 0,
                    'open' => 0,
                    'closed' => 0,
                    'resp_hours' => 0.0,
                    'resp_count' => 0,
                    'close_hours' => 0.0,
                    'close_count' => 0,
                    'breaches' => 0,
                ];
            }
            $agentStats[$ownerId]['total']++;

            $isClosed = in_array($t->status, Support::ticketClosed(), true);
            $isClosed = in_array($t->status, ['resolved', 'closed'], true);
            if ($isClosed) {
                $closedCount++;
                $agentStats[$ownerId]['closed']++;
            } else {
                $openBacklog++;
                $agentStats[$ownerId]['open']++;
            }

            if ($t->sla_breached) {
                $slaBreachCount++;
                $agentStats[$ownerId]['breaches']++;
            }

            // First response hours
            if ($t->first_responded_at && $t->reported_on) {
                $respH = max(0, Carbon::parse($t->reported_on)->diffInMinutes(Carbon::parse($t->first_responded_at)) / 60);
                $totalResponseHours += $respH;
                $responseCount++;
                $agentStats[$ownerId]['resp_hours'] += $respH;
                $agentStats[$ownerId]['resp_count']++;
            }

            // Closure hours
            $closeTimestamp = $t->resolved_at ?: $t->closed_at;
            if ($closeTimestamp && $t->reported_on) {
                $closeH = max(0, Carbon::parse($t->reported_on)->diffInMinutes(Carbon::parse($closeTimestamp)) / 60);
                $totalClosureHours += $closeH;
                $closureCount++;
                $agentStats[$ownerId]['close_hours'] += $closeH;
                $agentStats[$ownerId]['close_count']++;
            }
        }

        $avgFirstResponse = $responseCount > 0 ? round($totalResponseHours / $responseCount, 1) . 'h' : '—';
        $avgClosureTime = $closureCount > 0 ? round($totalClosureHours / $closureCount, 1) . 'h' : '—';

        $r->card('BPO Tickets Created', $totalTickets, 'Total service requests handled', 'neutral');
        $r->card('Open Backlog', $openBacklog, 'Active tickets awaiting completion', $openBacklog > 10 ? 'warn' : 'neutral');
        $r->card('Resolved / Closed', $closedCount, 'Concluded tickets', 'good');
        $r->card('Avg First Response', $avgFirstResponse, 'Speed of initial customer contact', 'neutral');
        $r->card('Avg Closure Time', $avgClosureTime, 'Average turnaround to complete tickets', 'neutral');
        $r->card('SLA Breaches', $slaBreachCount, 'Tickets violating SLA commitments', $slaBreachCount > 0 ? 'bad' : 'good');

        $r->chart('Ticket volume by status', [
            ['key' => 'open_backlog', 'label' => 'Open Backlog', 'value' => $openBacklog],
            ['key' => 'resolved_closed', 'label' => 'Resolved / Closed', 'value' => $closedCount],
            ['key' => 'sla_breached', 'label' => 'SLA Breached', 'value' => $slaBreachCount],
        ], 'donut', 'Tickets');

        // Section 1: Agent Productivity
        $agentRows = collect($agentStats)->sortByDesc('total')->map(function ($stat) {
            $avgResp = $stat['resp_count'] > 0 ? round($stat['resp_hours'] / $stat['resp_count'], 1) . 'h' : '—';
            $avgClose = $stat['close_count'] > 0 ? round($stat['close_hours'] / $stat['close_count'], 1) . 'h' : '—';

            return [
                'agent' => $stat['agent'],
                'total' => $stat['total'],
                'open' => $stat['open'],
                'closed' => $stat['closed'],
                'avg_response' => $avgResp,
                'avg_closure' => $avgClose,
                'sla_breaches' => $stat['breaches'],
            ];
        })->values()->all();

        $r->section(
            'BPO Agent Productivity & Workload',
            [
                'agent' => 'BPO Agent',
                'total' => 'Total Assigned',
                'open' => 'Open Backlog',
                'closed' => 'Resolved',
                'avg_response' => 'Avg First Response',
                'avg_closure' => 'Avg Closure Time',
                'sla_breaches' => 'SLA Breaches',
            ],
            $agentRows,
            'Support agent performance summary across assigned tickets, responsiveness, and closure SLA.',
            false
        );

        // Section 2: Ticket Records
        $ticketRows = $all->take($ctx->limit)->map(function ($t) use ($users) {
            $respH = ($t->first_responded_at && $t->reported_on)
                ? round(Carbon::parse($t->reported_on)->diffInMinutes(Carbon::parse($t->first_responded_at)) / 60, 1) . 'h'
                : '—';

            $closeTs = $t->resolved_at ?: $t->closed_at;
            $closeH = ($closeTs && $t->reported_on)
                ? round(Carbon::parse($t->reported_on)->diffInMinutes(Carbon::parse($closeTs)) / 60, 1) . 'h'
                : '—';

            $slaStatus = $t->sla_breached ? 'Breached' : (in_array($t->status, Support::ticketClosed(), true) ? 'Met' : 'Active');
            $slaStatus = $t->sla_breached ? 'Breached' : (in_array($t->status, ['resolved', 'closed'], true) ? 'Met' : 'Active');

            return [
                'number' => Support::link((string) $t->ticket_number, '/tickets/' . $t->id),
                'title' => (string) $t->title,
                'category' => (string) ($t->category_name ?: 'General'),
                'status' => Support::statusLabel('ticket', $t->status),
                'priority' => ucfirst((string) $t->priority),
                'owner' => $t->owner_user_id ? ($users[(int) $t->owner_user_id] ?? 'Agent #' . $t->owner_user_id) : 'Unassigned',
                'first_response' => $respH,
                'closure_time' => $closeH,
                'sla' => $slaStatus,
            ];
        })->all();

        $r->section(
            'BPO Service Desk Ticket Records',
            [
                'number' => 'Ticket #',
                'title' => 'Title',
                'category' => 'Category',
                'status' => 'Status',
                'priority' => 'Priority',
                'owner' => 'Agent',
                'first_response' => 'First Response',
                'closure_time' => 'Closure Time',
                'sla' => 'SLA Status',
            ],
            $ticketRows,
            'Detailed BPO service desk ticket tickets including turnaround and compliance timestamps.',
            $truncated
        );

        return $r;
    }
}
