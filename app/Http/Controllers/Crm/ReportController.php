<?php

namespace App\Http\Controllers\Crm;

use App\Enums\ActivityType;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        // Placeholder gate until a dedicated reports permission exists.
        abort_unless($request->user()->can('crm_reports.view'), 403);
        $user = $request->user();

        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $from = Carbon::parse($request->filled('from') ? $request->query('from') : now()->subDays(29)->toDateString())->startOfDay();
        $to = Carbon::parse($request->filled('to') ? $request->query('to') : now()->toDateString())->endOfDay();
        $now = now()->toDateTimeString();

        // Leads (created in the period)
        $leads = fn () => Lead::query()->accessibleBy($user, 'crm_leads.view')->toBase()->whereBetween('created_at', [$from, $to]);
        $leadTotal = $leads()->count();
        $leadConverted = $leads()->whereNotNull('converted_at')->count();

        $leadsByStatus = $leads()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total, $status) => ['status' => $status, 'total' => (int) $total])
            ->values();

        $leadsBySource = Lead::query()->accessibleBy($user, 'crm_leads.view')->toBase()
            ->leftJoin('lead_sources', 'lead_sources.id', '=', 'leads.source_id')
            ->whereBetween('leads.created_at', [$from, $to])
            ->selectRaw("coalesce(lead_sources.name, 'No source') as source, count(*) as total")
            ->groupBy('lead_sources.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($r) => ['source' => $r->source, 'total' => (int) $r->total])
            ->values();

        // Pipeline: open opportunities now, won and lost in the period
        $openPipeline = Opportunity::query()->accessibleBy($user, 'crm_opportunities.view')->toBase()
            ->join('pipeline_stages', 'pipeline_stages.id', '=', 'opportunities.pipeline_stage_id')
            ->where('pipeline_stages.is_won', false)
            ->where('pipeline_stages.is_lost', false)
            ->selectRaw('pipeline_stages.name as stage, pipeline_stages.sort_order, opportunities.currency, count(*) as total, coalesce(sum(opportunities.estimated_amount), 0) as amount')
            ->groupBy('pipeline_stages.id', 'pipeline_stages.name', 'pipeline_stages.sort_order', 'opportunities.currency')
            ->orderBy('pipeline_stages.sort_order')
            ->get()
            ->map(fn ($r) => ['stage' => $r->stage, 'currency' => $r->currency, 'total' => (int) $r->total, 'amount' => (float) $r->amount])
            ->values();

        $outcome = fn (string $column) => Opportunity::query()->accessibleBy($user, 'crm_opportunities.view')->toBase()
            ->whereNotNull($column)
            ->whereBetween($column, [$from, $to])
            ->selectRaw('currency, count(*) as total, coalesce(sum(estimated_amount), 0) as amount')
            ->groupBy('currency')
            ->get()
            ->map(fn ($r) => ['currency' => $r->currency, 'total' => (int) $r->total, 'amount' => (float) $r->amount])
            ->values();

        $won = $outcome('won_at');
        $lost = $outcome('lost_at');
        $wonCount = $won->sum('total');
        $lostCount = $lost->sum('total');

        // Activities
        $activityRows = Activity::query()->accessibleBy($user, 'crm_activities.view')->toBase()
            ->whereNull('completed_at')
            ->selectRaw('coalesce(assigned_to_id, owner_id) as user_id, sum(case when due_at < ? then 1 else 0 end) as overdue, sum(case when due_at >= ? then 1 else 0 end) as upcoming', [$now, $now])
            ->groupByRaw('coalesce(assigned_to_id, owner_id)')
            ->get();

        $callsMeetings = Activity::query()->accessibleBy($user, 'crm_activities.view')->toBase()
            ->whereIn('type', [ActivityType::Call->value, ActivityType::Meeting->value])
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('type, count(*) as total, sum(case when completed_at is not null then 1 else 0 end) as completed')
            ->groupBy('type')
            ->get()
            ->map(fn ($r) => ['type' => $r->type, 'total' => (int) $r->total, 'completed' => (int) $r->completed])
            ->values();

        // Tickets
        $tickets = fn () => Ticket::query()->visibleTo($user)->whereNotNull('tickets.customer_id')->toBase()->whereBetween('tickets.created_at', [$from, $to]);

        $ticketsByStatus = $tickets()
            ->selectRaw('tickets.status as status, count(*) as total')->groupBy('tickets.status')->pluck('total', 'status')
            ->map(fn ($total, $status) => ['status' => $status, 'total' => (int) $total])->values();

        $ticketsByPriority = $tickets()
            ->selectRaw('tickets.priority as priority, count(*) as total')->groupBy('tickets.priority')->pluck('total', 'priority')
            ->map(fn ($total, $priority) => ['priority' => $priority, 'total' => (int) $total])->values();

        $openTicketRows = Ticket::query()->visibleTo($user)->whereNotNull('tickets.customer_id')->toBase()
            ->whereNotIn('tickets.status', (array) config('tickets.statuses.closed'))
            ->selectRaw('tickets.owner_user_id as assigned_to_id, count(*) as total')
            ->groupBy('tickets.owner_user_id')
            ->get();

        // Customers. Year-month bucket of "created_at", written for whichever database the app runs on.
        $monthBucket = match (DB::connection()->getDriverName()) {
            'sqlite' => "strftime('%Y-%m', customers.created_at)",
            'pgsql' => "to_char(customers.created_at, 'YYYY-MM')",
            'sqlsrv' => "FORMAT(customers.created_at, 'yyyy-MM')",
            default => "DATE_FORMAT(customers.created_at, '%Y-%m')",
        };

        $customersByMonth = Customer::query()->accessibleBy($user, 'crm_customers.view')->toBase()
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw("{$monthBucket} as month, count(*) as total")
            ->groupByRaw($monthBucket)
            ->orderBy('month')
            ->get()
            ->map(fn ($r) => ['month' => $r->month, 'total' => (int) $r->total])
            ->values();

        $userNames = User::query()
            ->whereIn('id', $activityRows->pluck('user_id')->merge($openTicketRows->pluck('assigned_to_id'))->filter()->unique()->values())
            ->pluck('name', 'id');

        $nameOf = fn ($id) => $id ? ($userNames[$id] ?? "User #{$id}") : 'Unassigned';

        return Inertia::render('crm/reports/index', [
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'leads' => [
                'total' => $leadTotal,
                'converted' => $leadConverted,
                'conversion_rate' => $leadTotal > 0 ? round($leadConverted / $leadTotal * 100, 1) : 0,
                'by_status' => $leadsByStatus,
                'by_source' => $leadsBySource,
            ],
            'pipeline' => [
                'open' => $openPipeline,
                'won' => $won,
                'lost' => $lost,
                'win_rate' => ($wonCount + $lostCount) > 0 ? round($wonCount / ($wonCount + $lostCount) * 100, 1) : 0,
            ],
            'activities' => [
                'by_user' => $activityRows->map(fn ($r) => [
                    'user' => $nameOf($r->user_id),
                    'overdue' => (int) $r->overdue,
                    'upcoming' => (int) $r->upcoming,
                ])->values(),
                'calls_meetings' => $callsMeetings,
            ],
            'tickets' => [
                'by_status' => $ticketsByStatus,
                'by_priority' => $ticketsByPriority,
                'open_by_assignee' => $openTicketRows->map(fn ($r) => [
                    'user' => $nameOf($r->assigned_to_id),
                    'total' => (int) $r->total,
                ])->values(),
            ],
            'customers' => ['by_month' => $customersByMonth],
        ]);
    }
}
