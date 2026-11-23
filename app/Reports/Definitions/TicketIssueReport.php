<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
        return 'Issues, risks, blockers and requests: volumes, status, severity, ageing, escalations, pause time, and SLA compliance.';
    }

    public function group(): string
    {
        return 'Operations';
    }

    public function requires(): array
    {
        return ['tickets.view'];
    }

    public function filters(): array
    {
        return ['period', 'unit', 'project', 'user', 'workflow_area', 'ticket_category', 'ticket_priority', 'ticket_status'];
    }

    public function defaultPreset(): string
    {
        return 'this_month';
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $q = $this->queries($ctx);
        $today = $ctx->todayDate();
        $todayTs = $today . ' 23:59:59';
        $nowTs = now()->toDateTimeString();
        $closed = Support::ticketClosed();
        $high = Support::highSeverity();
        $cap = (int) config('reports.aggregate_limit', 50000);

        $from = $ctx->fromDate() ?? $today;
        $to = $ctx->toDate() ?? $today;
        $hasPeriod = $ctx->hasPeriod();

        $base = fn() => $q->tickets()
            ->leftJoin('ticket_types', 'ticket_types.id', '=', 'tickets.ticket_type_id')
            ->leftJoin('ticket_categories', 'ticket_categories.id', '=', 'tickets.ticket_category_id')
            ->leftJoin('projects', 'projects.id', '=', 'tickets.project_id');

        // Everything reported in the period, or resolved in the period, plus everything currently open
        $tickets = $base()
            ->where(function ($where) use ($ctx, $closed, $hasPeriod): void {
                $where->whereNotIn('tickets.status', $closed);

                if ($hasPeriod) {
                    $where->orWhereBetween('tickets.reported_on', [$ctx->fromDate(), $ctx->toDate()])
                        ->orWhere(fn($w) => $w->whereNotNull('tickets.resolved_at')
                            ->where('tickets.resolved_at', '>=', $ctx->fromTs())
                            ->where('tickets.resolved_at', '<=', $ctx->toTs()));
                } else {
                    $where->orWhereRaw('1 = 1');
                }
            })
            ->select([
                'tickets.id',
                'tickets.ticket_number',
                'tickets.title',
                'tickets.status',
                'tickets.severity',
                'tickets.priority',
                'tickets.workflow_area',
                'tickets.ticket_type_id',
                'tickets.ticket_category_id',
                'tickets.organizational_unit_id',
                'tickets.project_id',
                'tickets.owner_user_id',
                'tickets.reported_on',
                'tickets.target_resolution_on',
                'tickets.first_response_due_at',
                'tickets.first_responded_at',
                'tickets.resolution_due_at',
                'tickets.resolved_at',
                'tickets.closed_at',
                'tickets.sla_status',
                'tickets.sla_breached',
                'tickets.sla_paused_at',
                'tickets.sla_paused_seconds',
                'tickets.sla_warning_at',
                'ticket_types.name as type_name',
                'ticket_types.kind as type_kind',
                'ticket_categories.name as category_name',
                'projects.project_number',
                'projects.name as project_name',
            ])
            ->limit($cap + 1)
            ->get();

        $capped = $tickets->count() > $cap;
        $tickets = $tickets->take($cap);
        $ticketIds = $tickets->pluck('id')->map(fn($id) => (int) $id)->all();

        $r = ReportResult::make();

        if ($tickets->isEmpty()) {
            $r->card('First-Response SLA Met', '—', 'No tickets with response targets', 'neutral')
                ->card('Resolution SLA Met', '—', 'No tickets with resolution targets', 'neutral')
                ->card('Total SLA Breaches', 0, 'No SLA breaches recorded', 'good')
                ->card('Total Escalations', 0, 'No escalation rules triggered', 'good')
                ->card('Average SLA Paused Time', '0.0h', 'No tickets on SLA pause', 'neutral');

            $r->section('Ticket category performance', [
                'unit' => 'Department',
                'category' => 'Category',
                'priority' => 'Priority',
                'total' => 'Total Tickets',
                'response_sla' => 'Response SLA Met',
                'resolution_sla' => 'Resolution SLA Met',
                'near_breach' => 'Near Breach',
                'breached' => 'Breached',
                'escalations' => 'Escalations Fired',
                'avg_pause' => 'Avg Pause Time',
            ], [], 'No tickets found matching the selected filters.', false);

            $r->section('Tickets reported in the period', [
                'number' => 'Ticket Number',
                'title' => 'Title',
                'type_category' => 'Type / Category',
                'project' => 'Project',
                'owner' => 'Owner',
                'status' => 'Status',
                'priority_severity' => 'Priority / Severity',
                'reported_on' => 'Reported Date',
                'target' => 'Target Date',
                'age' => 'Age',
                'resolution_time' => 'Resolution Time',
            ], [], 'No tickets found matching the selected filters.', false);

            $r->note('Reporting period: ' . $from . ' – ' . $to . '. No service desk tickets recorded.');

            return $r;
        }

        // Query escalation logs for these tickets
        $escalationLogs = DB::table('ticket_escalation_logs')
            ->leftJoin('ticket_escalation_rules', 'ticket_escalation_rules.id', '=', 'ticket_escalation_logs.ticket_escalation_rule_id')
            ->whereIn('ticket_escalation_logs.ticket_id', $ticketIds)
            ->select([
                'ticket_escalation_logs.id',
                'ticket_escalation_logs.ticket_id',
                'ticket_escalation_logs.ticket_escalation_rule_id',
                'ticket_escalation_logs.triggered_at',
                'ticket_escalation_logs.notified_user_ids',
                'ticket_escalation_rules.name as rule_name',
            ])
            ->get();

        $escalationCountsByTicket = [];
        foreach ($escalationLogs as $log) {
            $tid = (int) $log->ticket_id;
            $escalationCountsByTicket[$tid] = ($escalationCountsByTicket[$tid] ?? 0) + 1;
        }

        $userLookupIds = $tickets->pluck('owner_user_id')->unique()->filter()->values()->all();
        $people = Support::userNames($userLookupIds);
        $units = Support::unitNames($tickets->pluck('organizational_unit_id')->unique()->filter()->values()->all());

        // Accumulators for Period Tickets
        $inPeriod = fn($t) => !$hasPeriod || ($t->reported_on >= $from && $t->reported_on <= $to);

        $reportedCount = 0;
        $resolvedInPeriodCount = 0;
        $openNowCount = 0;

        $respApplicable = 0;
        $respMet = 0;
        $resApplicable = 0;
        $resMet = 0;
        $slaBreachesCount = 0;
        $nearBreachCount = 0;

        $totalPausedSecs = 0;
        $pausedTicketsCount = 0;
        $totalEscalationsCount = 0;

        $byStatus = [];
        $byPriority = [];
        $ageing = ['0–7 days' => 0, '8–30 days' => 0, '31–90 days' => 0, 'Over 90 days' => 0];
        $categoryGroups = [];
        $urgentAttention = [];
        $detailRows = [];

        foreach ($tickets as $t) {
            $tid = (int) $t->id;
            $isOpen = !in_array($t->status, $closed, true);
            $isReportedInPeriod = $inPeriod($t);
            $escalationsForTicket = $escalationCountsByTicket[$tid] ?? 0;

            if ($isReportedInPeriod) {
                $reportedCount++;
                $totalEscalationsCount += $escalationsForTicket;

                $byStatus[$t->status] = ($byStatus[$t->status] ?? 0) + 1;
                $priorityKey = $t->priority ?: 'medium';
                $byPriority[$priorityKey] = ($byPriority[$priorityKey] ?? 0) + 1;

                if ((int) $t->sla_paused_seconds > 0) {
                    $totalPausedSecs += (int) $t->sla_paused_seconds;
                    $pausedTicketsCount++;
                }

                // Response SLA evaluation: evaluated if already responded or deadline has passed
                $isResponseOverdue = $t->first_response_due_at !== null && $t->first_response_due_at < $nowTs;
                if ($t->first_responded_at !== null || $isResponseOverdue) {
                    $respApplicable++;
                    if ($t->first_responded_at !== null && $t->first_responded_at <= $t->first_response_due_at) {
                        $respMet++;
                    }
                }

                // Resolution SLA evaluation: evaluated if resolved or deadline has passed
                $isResolutionOverdue = $t->resolution_due_at !== null && $t->resolution_due_at < $nowTs;
                if ($t->resolved_at !== null || $isResolutionOverdue) {
                    $resApplicable++;
                    if ($t->resolved_at !== null && $t->resolved_at <= $t->resolution_due_at) {
                        $resMet++;
                    }
                }

                // SLA Breached determination
                $isResponseBreached = $t->first_response_due_at !== null
                    && ($t->first_responded_at !== null ? $t->first_responded_at > $t->first_response_due_at : $t->first_response_due_at < $nowTs);
                $isResolutionBreached = $t->resolution_due_at !== null
                    && ($t->resolved_at !== null ? $t->resolved_at > $t->resolution_due_at : $t->resolution_due_at < $nowTs);
                $isBreached = (bool) $t->sla_breached || $isResponseBreached || $isResolutionBreached;

                if ($isBreached) {
                    $slaBreachesCount++;
                }

                // Near breach determination
                $isWarning = $t->sla_status === 'warning'
                    || ($isOpen && $t->resolution_due_at !== null && !$isBreached && $t->resolution_due_at <= date('Y-m-d H:i:s', strtotime('+4 hours')));
                if ($isWarning) {
                    $nearBreachCount++;
                }

                // Category performance grouping
                $uid = (int) ($t->organizational_unit_id ?? 0);
                $catId = (int) ($t->ticket_category_id ?? 0);
                $groupKey = $uid . '|' . $catId . '|' . $priorityKey;

                $categoryGroups[$groupKey] ??= [
                    'unit_id' => $uid,
                    'unit_name' => $units[$uid] ?? 'General Organization',
                    'category_name' => (string) ($t->category_name ?: 'General / Uncategorized'),
                    'priority' => Support::humanize($t->priority),
                    'total' => 0,
                    'resp_app' => 0,
                    'resp_met' => 0,
                    'res_app' => 0,
                    'res_met' => 0,
                    'near_breach' => 0,
                    'breached' => 0,
                    'escalations' => 0,
                    'paused_secs' => 0,
                    'paused_count' => 0,
                ];

                $categoryGroups[$groupKey]['total']++;
                $categoryGroups[$groupKey]['escalations'] += $escalationsForTicket;
                if ((int) $t->sla_paused_seconds > 0) {
                    $categoryGroups[$groupKey]['paused_secs'] += (int) $t->sla_paused_seconds;
                    $categoryGroups[$groupKey]['paused_count']++;
                }
                if ($t->first_responded_at !== null || $isResponseOverdue) {
                    $categoryGroups[$groupKey]['resp_app']++;
                    if ($t->first_responded_at !== null && $t->first_responded_at <= $t->first_response_due_at) {
                        $categoryGroups[$groupKey]['resp_met']++;
                    }
                }
                if ($t->resolved_at !== null || $isResolutionOverdue) {
                    $categoryGroups[$groupKey]['res_app']++;
                    if ($t->resolved_at !== null && $t->resolved_at <= $t->resolution_due_at) {
                        $categoryGroups[$groupKey]['res_met']++;
                    }
                }
                if ($isWarning) {
                    $categoryGroups[$groupKey]['near_breach']++;
                }
                if ($isBreached) {
                    $categoryGroups[$groupKey]['breached']++;
                }

                // Detailed Row Construction
                $age = (int) Support::days($t->reported_on, $today);
                $resTime = 'Open';
                if ($t->resolved_at !== null) {
                    $diffHours = round(abs(strtotime((string) $t->resolved_at) - strtotime((string) $t->reported_on . ' 00:00:00')) / 3600, 1);
                    $resTime = $diffHours > 24 ? round($diffHours / 24, 1) . 'd' : $diffHours . 'h';
                }

                $projectLink = $t->project_id ? Support::link($t->project_number . ' · ' . $t->project_name, '/projects/' . $t->project_id) : '—';
                $ownerName = $t->owner_user_id ? ($people[(int) $t->owner_user_id] ?? 'User #' . $t->owner_user_id) : 'Unassigned';

                $detailRows[] = [
                    'number' => Support::link((string) $t->ticket_number, '/tickets/' . $t->id),
                    'title' => (string) $t->title,
                    'type_category' => ($t->type_name ?: 'General') . ' · ' . ($t->category_name ?: 'Uncategorized'),
                    'project' => $projectLink,
                    'owner' => $ownerName,
                    'status' => Support::statusLabel('ticket', $t->status),
                    'priority_severity' => Support::humanize($t->priority) . ' / ' . Support::humanize($t->severity),
                    'reported_on' => Support::date($t->reported_on),
                    'target' => Support::date($t->target_resolution_on ?? $t->resolution_due_at),
                    'age' => $age . 'd',
                    'resolution_time' => $resTime,
                ];
            }

            // Resolved in period check
            if ($t->resolved_at !== null) {
                $resolvedDate = substr((string) $t->resolved_at, 0, 10);
                if (!$hasPeriod || ($resolvedDate >= $from && $resolvedDate <= $to)) {
                    $resolvedInPeriodCount++;
                }
            }

            // Open backlog check
            if ($isOpen) {
                $openNowCount++;
                $openAge = (int) Support::days($t->reported_on, $today);
                $ageBucket = match (true) {
                    $openAge <= 7 => '0–7 days',
                    $openAge <= 30 => '8–30 days',
                    $openAge <= 90 => '31–90 days',
                    default => 'Over 90 days',
                };
                $ageing[$ageBucket]++;

                // Collect urgent attention items (breached or near-breach)
                $isResponseBreached = $t->first_response_due_at !== null
                    && ($t->first_responded_at !== null ? $t->first_responded_at > $t->first_response_due_at : $t->first_response_due_at < $nowTs);
                $isResolutionBreached = $t->resolution_due_at !== null
                    && ($t->resolved_at !== null ? $t->resolved_at > $t->resolution_due_at : $t->resolution_due_at < $nowTs);
                $isBreached = (bool) $t->sla_breached || $isResponseBreached || $isResolutionBreached;
                $isWarning = $t->sla_status === 'warning'
                    || (!$isBreached && $t->resolution_due_at !== null && $t->resolution_due_at <= date('Y-m-d H:i:s', strtotime('+4 hours')));

                if ($isBreached || $isWarning || in_array($t->priority, ['critical', 'urgent'], true)) {
                    $slaBadge = match (true) {
                        $isBreached => 'Breached SLA',
                        $isWarning => 'Warning (Near Breach)',
                        $t->sla_paused_at !== null => 'Paused',
                        default => 'On Track',
                    };

                    $actionNeeded = match (true) {
                        $isBreached => 'Immediate escalation to department lead',
                        $isWarning => 'Prioritize queue for resolution within warning window',
                        default => 'Assign dedicated technician',
                    };

                    $urgentAttention[] = [
                        'number' => Support::link((string) $t->ticket_number, '/tickets/' . $t->id),
                        'title' => (string) $t->title,
                        'category' => (string) ($t->category_name ?: 'General'),
                        'owner' => $t->owner_user_id ? ($people[(int) $t->owner_user_id] ?? 'User #' . $t->owner_user_id) : 'Unassigned',
                        'priority' => Support::humanize($t->priority),
                        'status' => Support::statusLabel('ticket', $t->status),
                        'sla_status' => $slaBadge,
                        'due_at' => Support::date($t->resolution_due_at ?? $t->target_resolution_on),
                        'action_required' => $actionNeeded,
                    ];
                }
            }
        }

        // ==========================================
        // PREVIOUS PERIOD COMPARISON FOR KPIS
        // ==========================================
        $prevRespMet = 0;
        $prevRespTotal = 0;
        $prevResMet = 0;
        $prevResTotal = 0;
        $prevBreaches = 0;
        $prevEscalations = 0;
        $prevPausedSecs = 0;
        $prevPausedCount = 0;

        if ($hasPeriod) {
            $prevPeriod = $ctx->previousPeriod();
            if ($prevPeriod !== null) {
                $prevFrom = $prevPeriod[0]->toDateString();
                $prevTo = $prevPeriod[1]->toDateString();

                $prevTickets = $q->tickets()
                    ->whereBetween('tickets.reported_on', [$prevFrom, $prevTo])
                    ->select([
                        'tickets.id',
                        'tickets.first_response_due_at',
                        'tickets.first_responded_at',
                        'tickets.resolution_due_at',
                        'tickets.resolved_at',
                        'tickets.sla_breached',
                        'tickets.sla_paused_seconds',
                    ])
                    ->get();

                $prevTids = $prevTickets->pluck('id')->map(fn($id) => (int) $id)->all();

                foreach ($prevTickets as $pt) {
                    $isPtRespOverdue = $pt->first_response_due_at !== null && $pt->first_response_due_at < $nowTs;
                    if ($pt->first_responded_at !== null || $isPtRespOverdue) {
                        $prevRespTotal++;
                        if ($pt->first_responded_at !== null && $pt->first_responded_at <= $pt->first_response_due_at) {
                            $prevRespMet++;
                        }
                    }

                    $isPtResOverdue = $pt->resolution_due_at !== null && $pt->resolution_due_at < $nowTs;
                    if ($pt->resolved_at !== null || $isPtResOverdue) {
                        $prevResTotal++;
                        if ($pt->resolved_at !== null && $pt->resolved_at <= $pt->resolution_due_at) {
                            $prevResMet++;
                        }
                    }

                    if ((bool) $pt->sla_breached || ($pt->resolution_due_at !== null && $pt->resolved_at !== null && $pt->resolved_at > $pt->resolution_due_at)) {
                        $prevBreaches++;
                    }

                    if ((int) $pt->sla_paused_seconds > 0) {
                        $prevPausedSecs += (int) $pt->sla_paused_seconds;
                        $prevPausedCount++;
                    }
                }

                if ($prevTids !== []) {
                    $prevEscalations = (int) DB::table('ticket_escalation_logs')->whereIn('ticket_id', $prevTids)->count();
                }
            }
        }

        // ==========================================
        // 1. THE FIVE SPECIFIED COMPACT KPI CARDS
        // ==========================================
        // KPI 1: First-Response SLA Met (%)
        $firstResponsePct = $respApplicable > 0 ? round(($respMet / $respApplicable) * 100) : null;
        $prevFirstResponsePct = $prevRespTotal > 0 ? round(($prevRespMet / $prevRespTotal) * 100) : null;
        $compResponse = $hasPeriod ? $this->comparison($firstResponsePct ?? 0, $prevFirstResponsePct, false, true) : null;
        $toneResponse = $firstResponsePct === null ? 'neutral' : ($firstResponsePct >= 90 ? 'good' : ($firstResponsePct >= 75 ? 'warn' : 'bad'));

        $r->card(
            'First-Response SLA Met',
            $firstResponsePct !== null ? $firstResponsePct . '%' : '—',
            $respApplicable > 0 ? "{$respMet} of {$respApplicable} first responses within SLA" : 'No tickets with response targets',
            $toneResponse,
            $compResponse
        );

        // KPI 2: Resolution SLA Met (%)
        $resolutionPct = $resApplicable > 0 ? round(($resMet / $resApplicable) * 100) : null;
        $prevResolutionPct = $prevResTotal > 0 ? round(($prevResMet / $prevResTotal) * 100) : null;
        $compResolution = $hasPeriod ? $this->comparison($resolutionPct ?? 0, $prevResolutionPct, false, true) : null;
        $toneResolution = $resolutionPct === null ? 'neutral' : ($resolutionPct >= 90 ? 'good' : ($resolutionPct >= 75 ? 'warn' : 'bad'));

        $r->card(
            'Resolution SLA Met',
            $resolutionPct !== null ? $resolutionPct . '%' : '—',
            $resApplicable > 0 ? "{$resMet} of {$resApplicable} resolutions within SLA" : 'No tickets with resolution targets',
            $toneResolution,
            $compResolution
        );

        // KPI 3: Total SLA Breaches
        $compBreaches = $hasPeriod ? $this->comparison($slaBreachesCount, $prevBreaches, true) : null;
        $r->card(
            'Total SLA Breaches',
            $slaBreachesCount,
            'Tickets with first response or resolution target violations',
            $slaBreachesCount === 0 ? 'good' : 'bad',
            $compBreaches
        );

        // KPI 4: Total Escalations
        $compEscalations = $hasPeriod ? $this->comparison($totalEscalationsCount, $prevEscalations, true) : null;
        $r->card(
            'Total Escalations',
            $totalEscalationsCount,
            'Automated escalation rules fired across period tickets',
            $totalEscalationsCount === 0 ? 'good' : 'warn',
            $compEscalations
        );

        // KPI 5: Average SLA Paused Time (Hours)
        $avgPausedHours = $pausedTicketsCount > 0 ? round(($totalPausedSecs / $pausedTicketsCount) / 3600, 1) : 0;
        $prevAvgPausedHours = $prevPausedCount > 0 ? round(($prevPausedSecs / $prevPausedCount) / 3600, 1) : null;
        $compPaused = $hasPeriod ? $this->comparison($avgPausedHours, $prevAvgPausedHours) : null;

        $r->card(
            'Average SLA Paused Time',
            $avgPausedHours > 0 ? $avgPausedHours . 'h' : '0.0h',
            $pausedTicketsCount > 0 ? "Customer pending & vendor hold duration across {$pausedTicketsCount} tickets" : 'No tickets on SLA pause',
            'neutral',
            $compPaused
        );

        // ==========================================
        // 2. ANALYTICS CHARTS (Preserved & Enhanced)
        // ==========================================
        // Chart 1: Tickets Reported vs Resolved vs Open & SLA Breached (Column Chart)
        $r->chart('Service desk ticket throughput and SLA metrics', [
            ['key' => 'reported', 'label' => 'Reported in Period', 'value' => (float) $reportedCount, 'tone' => 'neutral'],
            ['key' => 'resolved', 'label' => 'Resolved in Period', 'value' => (float) $resolvedInPeriodCount, 'tone' => 'good'],
            ['key' => 'open', 'label' => 'Open Backlog', 'value' => (float) $openNowCount, 'tone' => 'neutral'],
            ['key' => 'response_met', 'label' => 'Response SLA Met', 'value' => (float) $respMet, 'tone' => 'good'],
            ['key' => 'resolution_met', 'label' => 'Resolution SLA Met', 'value' => (float) $resMet, 'tone' => 'good'],
            ['key' => 'near_breach', 'label' => 'Near Breach Warning', 'value' => (float) $nearBreachCount, 'tone' => 'warn'],
            ['key' => 'breached', 'label' => 'Total Breached', 'value' => (float) $slaBreachesCount, 'tone' => 'bad'],
        ], 'column');

        // Chart 2: SLA Compliance & Risk Distribution (Donut Chart)
        $compliantCount = max(0, $reportedCount - $slaBreachesCount - $nearBreachCount);
        $r->chart('SLA compliance & risk breakdown', [
            ['key' => 'compliant', 'label' => 'SLA Compliant', 'value' => (float) $compliantCount, 'tone' => 'good'],
            ['key' => 'warning', 'label' => 'Near Breach Warning', 'value' => (float) $nearBreachCount, 'tone' => 'warn'],
            ['key' => 'breached', 'label' => 'SLA Breached', 'value' => (float) $slaBreachesCount, 'tone' => 'bad'],
            ['key' => 'paused', 'label' => 'SLA Paused', 'value' => (float) $pausedTicketsCount, 'tone' => 'neutral'],
        ], 'donut');

        // Chart 3: Tickets by Status (Donut Chart)
        $statusPoints = [];
        foreach ($byStatus as $st => $count) {
            $statusPoints[] = [
                'key' => (string) $st,
                'label' => Support::statusLabel('ticket', (string) $st),
                'value' => (float) $count,
                'tone' => match ($st) {
                    'resolved', 'closed' => 'good',
                    'on_hold' => 'warn',
                    default => 'neutral',
                },
            ];
        }
        if ($statusPoints !== []) {
            $r->chart('Tickets by status', $statusPoints, 'donut');
        }

        // Chart 4: Tickets by Priority (Donut Chart)
        $priorityPoints = [];
        foreach ($byPriority as $pr => $count) {
            $priorityPoints[] = [
                'key' => (string) $pr,
                'label' => Support::humanize((string) $pr),
                'value' => (float) $count,
                'tone' => match ($pr) {
                    'critical', 'urgent' => 'bad',
                    'high' => 'warn',
                    default => 'neutral',
                },
            ];
        }
        if ($priorityPoints !== []) {
            $r->chart('Tickets by priority', $priorityPoints, 'donut');
        }

        // Chart 5: Open Tickets by Age (Donut Chart)
        $r->chart('Open tickets by age', array_map(
            fn(string $bucket, int $count) => [
                'key' => $bucket,
                'label' => $bucket,
                'value' => (float) $count,
                'tone' => $bucket === 'Over 90 days' ? 'bad' : ($bucket === '31–90 days' ? 'warn' : 'good'),
            ],
            array_keys($ageing),
            array_values($ageing),
        ), 'donut');

        // ==========================================
        // 3. TABLE 1: TICKET CATEGORY PERFORMANCE (10 COLUMNS)
        // ==========================================
        $categoryRows = [];
        foreach ($categoryGroups as $grp) {
            $respRate = $grp['resp_app'] > 0 ? round(($grp['resp_met'] / $grp['resp_app']) * 100) . '%' : '—';
            $resRate = $grp['res_app'] > 0 ? round(($grp['res_met'] / $grp['res_app']) * 100) . '%' : '—';
            $avgPause = $grp['paused_count'] > 0 ? round(($grp['paused_secs'] / $grp['paused_count']) / 3600, 1) . 'h' : '0.0h';

            $categoryRows[] = [
                'unit' => $grp['unit_name'],
                'category' => $grp['category_name'],
                'priority' => $grp['priority'],
                'total' => $grp['total'],
                'response_sla' => $respRate,
                'resolution_sla' => $resRate,
                'near_breach' => $grp['near_breach'],
                'breached' => $grp['breached'],
                'escalations' => $grp['escalations'],
                'avg_pause' => $avgPause,
            ];
        }
        usort($categoryRows, fn($a, $b) => $b['total'] <=> $a['total'] ?: strcasecmp((string) $a['category'], (string) $b['category']));

        $r->section('Ticket category performance', [
            'unit' => 'Department',
            'category' => 'Ticket Category',
            'priority' => 'Priority',
            'total' => 'Total Tickets',
            'response_sla' => 'Response SLA Met',
            'resolution_sla' => 'Resolution SLA Met',
            'near_breach' => 'Near Breach',
            'breached' => 'Breached',
            'escalations' => 'Escalations Fired',
            'avg_pause' => 'Avg Pause Time',
        ], $categoryRows, 'Performance and SLA adherence aggregated by department, ticket category, and priority tier.');

        // ==========================================
        // 4. TABLE 2: TICKET DETAILS (11 COLUMNS)
        // ==========================================
        $r->section('Tickets reported in the period', [
            'number' => 'Ticket Number',
            'title' => 'Title',
            'type_category' => 'Type / Category',
            'project' => 'Project',
            'owner' => 'Owner / Assignee',
            'status' => 'Status',
            'priority_severity' => 'Priority / Severity',
            'reported_on' => 'Reported Date',
            'target' => 'Target Resolution Date',
            'age' => 'Ticket Age',
            'resolution_time' => 'Resolution Time',
        ], $detailRows, 'Comprehensive audit log of tickets reported within the selected period with age and resolution time.', $capped);

        // ==========================================
        // 5. URGENT TICKETS REQUIRING IMMEDIATE ATTENTION
        // ==========================================
        if ($urgentAttention !== []) {
            $r->section('Urgent tickets requiring immediate attention', [
                'number' => 'Ticket Number',
                'title' => 'Title',
                'category' => 'Category',
                'owner' => 'Owner / Assignee',
                'priority' => 'Priority',
                'status' => 'Status',
                'sla_status' => 'SLA Status',
                'due_at' => 'Target Resolution',
                'action_required' => 'Action Required',
            ], $urgentAttention, 'Open backlog items facing breached SLAs, near-breach warnings, or critical priority escalation.');
        }

        // ==========================================
        // 6. TICKET ESCALATION AUDIT LOG
        // ==========================================
        if ($escalationLogs->isNotEmpty()) {
            $escRows = [];
            $ticketsById = $tickets->keyBy(fn($t) => (int) $t->id);
            foreach ($escalationLogs as $log) {
                $t = $ticketsById->get((int) $log->ticket_id);
                if (!$t) {
                    continue;
                }
                $notified = is_array($log->notified_user_ids) ? count($log->notified_user_ids) : (is_string($log->notified_user_ids) ? count(json_decode($log->notified_user_ids, true) ?? []) : 0);

                $escRows[] = [
                    'ticket' => Support::link((string) $t->ticket_number, '/tickets/' . $t->id),
                    'rule' => (string) ($log->rule_name ?: 'System SLA Escalation Rule'),
                    'triggered_at' => substr((string) $log->triggered_at, 0, 16),
                    'owner' => $t->owner_user_id ? ($people[(int) $t->owner_user_id] ?? 'User #' . $t->owner_user_id) : 'Unassigned',
                    'priority' => Support::humanize($t->priority),
                    'notified' => $notified . ' recipient(s)',
                ];
            }

            $r->section('Ticket escalation audit log', [
                'ticket' => 'Ticket',
                'rule' => 'Escalation Rule Triggered',
                'triggered_at' => 'Triggered At',
                'owner' => 'Assignee',
                'priority' => 'Priority',
                'notified' => 'Stakeholders Notified',
            ], $escRows, 'Audit trail of automated notification and priority escalation events fired for active tickets.');
        }

        if ($capped) {
            $r->note('More than ' . number_format($cap) . ' tickets matched; figures cover the first ' . number_format($cap) . '. Narrow the period or filters.');
        } else {
            $r->note('Reporting period: ' . $from . ' – ' . $to . '. Figures evaluate tickets reported, resolved, or open in this period. Open ticket backlog and age reflect active records as of today (' . $today . ').');
        }

        return $r;
    }

    private function comparison(
        int|float $current,
        int|float|null $previous,
        bool $lowerIsBetter = false,
        bool $percentagePoints = false,
    ): ?array {
        if ($previous === null) {
            return null;
        }

        $difference = round($current - $previous, 1);
        $direction = $difference > 0 ? 'up' : ($difference < 0 ? 'down' : 'flat');
        $tone = $direction === 'flat'
            ? 'neutral'
            : (($direction === 'up') !== $lowerIsBetter ? 'good' : 'bad');
        $differenceLabel = ($difference > 0 ? '+' : '') . $difference . ($percentagePoints ? ' pp' : '');
        $percentChange = $previous == 0
            ? null
            : (($difference > 0 ? '+' : '') . round($difference / abs($previous) * 100, 1) . '%');
        $previousLabel = $percentagePoints ? round($previous) . '%' : $previous;

        return [
            'previous' => $previousLabel,
            'difference' => $differenceLabel,
            'percentChange' => $percentChange,
            'direction' => $direction,
            'tone' => $tone,
        ];
    }
}
