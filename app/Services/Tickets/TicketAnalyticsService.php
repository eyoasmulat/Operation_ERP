<?php

namespace App\Services\Tickets;

use App\Models\Status;
use App\Models\Ticket;
use App\Models\TicketEscalationLog;
use App\Models\User;
use App\Services\StatusTransitions;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class TicketAnalyticsService
{
    public function __construct(private readonly StatusTransitions $statuses) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $actor, string $period = 'monthly', ?string $dateFrom = null, ?string $dateTo = null): array
    {
        [$start, $end, $resolvedPeriod] = $this->resolveWindow($period, $dateFrom, $dateTo);

        $baseQuery = Ticket::query()
            ->visibleTo($actor)
            ->when($start !== null, fn (Builder $q) => $q->where('tickets.created_at', '>=', $start))
            ->when($end !== null, fn (Builder $q) => $q->where('tickets.created_at', '<=', $end));

        $closedStatuses = array_values(array_unique([
            ...Status::closedKeys('ticket', (array) config('tickets.statuses.closed', ['closed', 'cancelled'])),
            ...Status::closedKeys('bpo_ticket', []),
        ]));

        $total = (clone $baseQuery)->count();
        $closed = (clone $baseQuery)->whereIn('tickets.status', $closedStatuses)->count();
        $open = max(0, $total - $closed);
        $slaBreached = (clone $baseQuery)->where('tickets.sla_breached', true)->count();

        $avgResponseHours = $this->averageHours(
            (clone $baseQuery)->whereNotNull('tickets.first_responded_at')->get(['tickets.created_at', 'tickets.first_responded_at']),
            'first_responded_at'
        );
        $avgResolutionHours = $this->averageHours(
            (clone $baseQuery)->whereNotNull('tickets.resolved_at')->get(['tickets.created_at', 'tickets.resolved_at']),
            'resolved_at'
        );

        // Tickets collected per contact / reporter (top 7 + Others)
        $reporterRows = (clone $baseQuery)
            ->leftJoin('users as reporters', 'reporters.id', '=', 'tickets.reporter_user_id')
            ->selectRaw('tickets.reporter_user_id as reporter_id, COALESCE(reporters.name, ?) as reporter_name, COUNT(*) as total', ['Unknown'])
            ->groupBy('tickets.reporter_user_id', 'reporters.name')
            ->orderByDesc('total')
            ->get();

        $byContact = [];
        $othersCount = 0;
        foreach ($reporterRows as $index => $row) {
            if ($index < 7) {
                $byContact[] = [
                    'key' => 'contact_'.($row->reporter_id ?? 'none'),
                    'label' => (string) $row->reporter_name,
                    'value' => (int) $row->total,
                    'href' => '/tickets',
                ];
            } else {
                $othersCount += (int) $row->total;
            }
        }
        if ($othersCount > 0) {
            $byContact[] = [
                'key' => 'contact_others',
                'label' => 'Others',
                'value' => $othersCount,
                'href' => '/tickets',
            ];
        }

        // Tickets by Category
        $visibleTicketIds = (clone $baseQuery)->select('tickets.id');
        $byCategory = DB::table('tickets')
            ->join('ticket_categories', 'ticket_categories.id', '=', 'tickets.ticket_category_id')
            ->whereIn('tickets.id', $visibleTicketIds)
            ->selectRaw('ticket_categories.id, ticket_categories.code, ticket_categories.name, COUNT(*) as total')
            ->groupBy('ticket_categories.id', 'ticket_categories.code', 'ticket_categories.name')
            ->orderByDesc('total')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'key' => strtolower((string) $row->code),
                'label' => (string) $row->name,
                'value' => (int) $row->total,
                'href' => "/tickets?category={$row->id}",
            ])->all();

        // Tickets by Status
        $statusLabels = $this->statuses->labels('ticket');
        $byStatus = (clone $baseQuery)
            ->selectRaw('tickets.status, COUNT(*) as total')
            ->groupBy('tickets.status')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'key' => (string) $row->status,
                'label' => $statusLabels[$row->status] ?? (string) $row->status,
                'value' => (int) $row->total,
                'href' => "/tickets?status={$row->status}",
            ])->all();

        // SLA Compliance Breakdown
        $nearBreach = (clone $baseQuery)->where('tickets.sla_breached', false)->where('tickets.sla_status', 'near_breach')->count();
        $withinSla = max(0, $total - $slaBreached - $nearBreach);
        $bySla = [
            ['key' => 'resolved_within_sla', 'label' => 'Within SLA', 'value' => $withinSla, 'href' => '/tickets'],
            ['key' => 'near_breach_pending', 'label' => 'Due Soon', 'value' => $nearBreach, 'href' => '/tickets'],
            ['key' => 'overdue_breached', 'label' => 'Breached', 'value' => $slaBreached, 'href' => '/tickets'],
        ];

        // Recent Escalations
        $recentEscalations = TicketEscalationLog::query()
            ->whereIn('ticket_id', (clone $baseQuery)->select('tickets.id'))
            ->with(['ticket:id,ticket_number,title', 'rule:id,name,trigger_type'])
            ->orderByDesc('triggered_at')
            ->limit(10)
            ->get()
            ->map(fn (TicketEscalationLog $log) => [
                'id' => $log->id,
                'ticket_id' => $log->ticket_id,
                'ticket_number' => $log->ticket?->ticket_number,
                'ticket_title' => $log->ticket?->title,
                'rule_name' => $log->rule?->name,
                'trigger_type' => $log->rule?->trigger_type,
                'notified_count' => count((array) ($log->notified_user_ids ?? [])),
                'triggered_at' => $log->triggered_at?->toIso8601String(),
            ])->all();

        return [
            'period' => $resolvedPeriod,
            'date_from' => $start?->toDateString() ?? '',
            'date_to' => $end?->toDateString() ?? '',
            'kpis' => [
                'total' => $total,
                'open' => $open,
                'closed' => $closed,
                'sla_breached' => $slaBreached,
                'avg_response_hours' => $avgResponseHours,
                'avg_resolution_hours' => $avgResolutionHours,
            ],
            'by_contact' => $byContact,
            'by_category' => $byCategory,
            'by_status' => $byStatus,
            'by_sla' => $bySla,
            'recent_escalations' => $recentEscalations,
        ];
    }

    /**
     * @return array{0: ?Carbon, 1: ?Carbon, 2: string}
     */
    private function resolveWindow(string $period, ?string $dateFrom, ?string $dateTo): array
    {
        return match ($period) {
            'daily' => [now()->startOfDay(), now()->endOfDay(), 'daily'],
            'weekly' => [now()->subDays(6)->startOfDay(), now()->endOfDay(), 'weekly'],
            'all' => [null, null, 'all'],
            'custom' => [
                $dateFrom ? Carbon::parse($dateFrom)->startOfDay() : now()->subDays(29)->startOfDay(),
                $dateTo ? Carbon::parse($dateTo)->endOfDay() : now()->endOfDay(),
                'custom',
            ],
            default => [now()->subDays(29)->startOfDay(), now()->endOfDay(), 'monthly'],
        };
    }

    /**
     * @param  iterable<Ticket>  $rows
     */
    private function averageHours(iterable $rows, string $targetField): ?float
    {
        $totalMinutes = 0;
        $count = 0;

        foreach ($rows as $row) {
            $created = $row->created_at;
            $target = $row->{$targetField};
            if ($created instanceof Carbon && $target instanceof Carbon) {
                $totalMinutes += max(0, $created->diffInMinutes($target));
                $count++;
            }
        }

        if ($count === 0) {
            return null;
        }

        return round(($totalMinutes / $count) / 60, 1);
    }
}
