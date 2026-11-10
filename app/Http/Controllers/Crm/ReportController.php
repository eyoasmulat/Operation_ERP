<?php

namespace App\Http\Controllers\Crm;

use App\Enums\ActivityType;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadAssignmentHistory;
use App\Models\Opportunity;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Crm\SalesMetricCohortService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function __invoke(Request $request, SalesMetricCohortService $cohortService): Response
    {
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

        // Customers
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

        $nameOf = fn ($id) => $id ? ($userNames->get($id) ?? "User #{$id}") : 'Unassigned';

        // =========================================================================
        // 1. Employee Performance (3 dimensions: Assignment, Activity, Outcomes)
        // =========================================================================

        // Dimension 1: Assignment cohort (historical volume assigned in the date range)
        $cohortAssignments = LeadAssignmentHistory::query()
            ->whereBetween('assigned_at', [$from, $to])
            ->selectRaw('COALESCE(new_assigned_to_id, new_owner_id) as user_id, count(distinct lead_id) as assigned_cohort')
            ->groupByRaw('COALESCE(new_assigned_to_id, new_owner_id)')
            ->pluck('assigned_cohort', 'user_id');

        // Current active leads workload
        $activeWorkloads = Lead::query()
            ->whereIn('status', ['new', 'contacted', 'qualified'])
            ->selectRaw('COALESCE(assigned_to_id, owner_id) as user_id, count(*) as active_count')
            ->groupByRaw('COALESCE(assigned_to_id, owner_id)')
            ->pluck('active_count', 'user_id');

        // Dimension 2: Activity executed in period (via performed_by_user_id)
        $activitiesDone = Activity::query()
            ->whereBetween('created_at', [$from, $to])
            ->whereNotNull('performed_by_user_id')
            ->selectRaw('performed_by_user_id as user_id, count(*) as total_performed')
            ->groupBy('performed_by_user_id')
            ->pluck('total_performed', 'user_id');

        // Overdue follow-ups per user
        $overduePerUser = Activity::query()
            ->where('type', ActivityType::FollowUp)
            ->whereNull('completed_at')
            ->where('due_at', '<', $now)
            ->selectRaw('COALESCE(assigned_to_id, owner_id) as user_id, count(*) as overdue_count')
            ->groupByRaw('COALESCE(assigned_to_id, owner_id)')
            ->pluck('overdue_count', 'user_id');

        // First response speed per user (avg minutes)
        $responseTimes = Lead::query()
            ->whereBetween('first_response_at', [$from, $to])
            ->whereNotNull('first_response_by')
            ->whereNotNull('first_response_time_minutes')
            ->selectRaw('first_response_by as user_id, round(avg(first_response_time_minutes), 1) as avg_mins')
            ->groupBy('first_response_by')
            ->pluck('avg_mins', 'user_id');

        // Dimension 3: Outcomes (leads qualified & opportunities won in period)
        $qualifiedPerUser = Lead::query()
            ->whereBetween('updated_at', [$from, $to])
            ->where('status', 'qualified')
            ->whereNotNull('assigned_to_id')
            ->selectRaw('assigned_to_id as user_id, count(*) as qualified_count')
            ->groupBy('assigned_to_id')
            ->pluck('qualified_count', 'user_id');

        $wonPerUser = Opportunity::query()
            ->whereBetween('won_at', [$from, $to])
            ->selectRaw('COALESCE(assigned_to_id, owner_id) as user_id, count(*) as won_count, sum(estimated_amount) as won_amount')
            ->groupByRaw('COALESCE(assigned_to_id, owner_id)')
            ->get()
            ->keyBy('user_id');

        $perfUserIds = collect()
            ->merge($cohortAssignments->keys())
            ->merge($activeWorkloads->keys())
            ->merge($activitiesDone->keys())
            ->merge($overduePerUser->keys())
            ->merge($responseTimes->keys())
            ->merge($qualifiedPerUser->keys())
            ->merge($wonPerUser->keys())
            ->filter()
            ->unique()
            ->values();

        $perfUsers = User::query()->whereIn('id', $perfUserIds)->get()->keyBy('id');

        $employeePerformance = $perfUserIds->map(function ($uid) use (
            $perfUsers,
            $cohortAssignments,
            $activeWorkloads,
            $activitiesDone,
            $overduePerUser,
            $responseTimes,
            $qualifiedPerUser,
            $wonPerUser
        ) {
            $userObj = $perfUsers->get($uid);
            $wonRow = $wonPerUser->get($uid);
            $avgResponse = $responseTimes->get($uid);

            return [
                'user_id' => $uid,
                'name' => $userObj?->name ?? "User #{$uid}",
                // Dimension 1: Assignment
                'assigned_cohort' => (int) $cohortAssignments->get($uid, 0),
                'active_workload' => (int) $activeWorkloads->get($uid, 0),
                // Dimension 2: Activity
                'activities_performed' => (int) $activitiesDone->get($uid, 0),
                'overdue_follow_ups' => (int) $overduePerUser->get($uid, 0),
                'avg_first_response_minutes' => $avgResponse !== null ? (float) $avgResponse : null,
                // Dimension 3: Outcomes
                'leads_qualified' => (int) $qualifiedPerUser->get($uid, 0),
                'opportunities_won' => (int) ($wonRow?->won_count ?? 0),
                'won_revenue' => (float) ($wonRow?->won_amount ?? 0),
            ];
        })->sortByDesc('assigned_cohort')->values();

        // =========================================================================
        // 2. Marketing Campaign Analytics (Funnel, CPL, CPQL, Attributed Revenue, ROI)
        // =========================================================================
        $campaignReports = collect();
        $campaignSummary = null;

        $campaigns = Campaign::query()
            ->with(['leads', 'opportunities'])
            ->where(function ($q) use ($from, $to) {
                $q->whereBetween('created_at', [$from, $to])
                    ->orWhereBetween('start_date', [$from->toDateString(), $to->toDateString()])
                    ->orWhereHas('leads')
                    ->orWhereHas('opportunities');
            })
            ->get();

        $campaignReports = $campaigns->map(function (Campaign $camp) {
            $spend = (float) ($camp->actual_spend > 0 ? $camp->actual_spend : $camp->planned_budget);
            $totalLeads = $camp->leads()->count();

            $qualifiedLeads = $camp->leads()
                ->where(function ($q) {
                    $q->where('leads.status', 'qualified')
                        ->orWhereIn('campaign_leads.member_status', ['mql', 'sql_accepted', 'converted']);
                })
                ->count();

            $wonOpps = $camp->opportunities()->whereNotNull('won_at')->get();
            $wonCount = $wonOpps->count();
            $attributedRevenue = (float) $wonOpps->sum('estimated_amount');

            $cpl = ($spend > 0 && $totalLeads > 0) ? round($spend / $totalLeads, 2) : 0;
            $cpql = ($spend > 0 && $qualifiedLeads > 0) ? round($spend / $qualifiedLeads, 2) : 0;
            $roi = ($spend > 0) ? round((($attributedRevenue - $spend) / $spend) * 100, 1) : null;

            return [
                'id' => $camp->id,
                'name' => $camp->name,
                'number' => $camp->number,
                'type' => $camp->type,
                'channel' => $camp->channel,
                'status' => $camp->status,
                'currency' => $camp->currency,
                'spend' => $spend,
                'total_leads' => $totalLeads,
                'qualified_leads' => $qualifiedLeads,
                'cpl' => $cpl,
                'cpql' => $cpql,
                'won_opportunities' => $wonCount,
                'attributed_revenue' => $attributedRevenue,
                'roi' => $roi,
            ];
        })->values();

        $totalSpend = (float) $campaignReports->sum('spend');
        $totalLeads = (int) $campaignReports->sum('total_leads');
        $totalQualified = (int) $campaignReports->sum('qualified_leads');
        $totalRevenue = (float) $campaignReports->sum('attributed_revenue');

        $campaignSummary = [
            'total_spend' => $totalSpend,
            'total_leads' => $totalLeads,
            'total_qualified' => $totalQualified,
            'total_revenue' => $totalRevenue,
            'overall_cpl' => ($totalSpend > 0 && $totalLeads > 0) ? round($totalSpend / $totalLeads, 2) : 0,
            'overall_cpql' => ($totalSpend > 0 && $totalQualified > 0) ? round($totalSpend / $totalQualified, 2) : 0,
            'overall_roi' => ($totalSpend > 0) ? round((($totalRevenue - $totalSpend) / $totalSpend) * 100, 1) : null,
        ];

        $responseTimeCohorts = $cohortService->getResponseTimeCohorts($from, $to, $user);
        $salesCycleCohorts = $cohortService->getSalesCycleCohorts($from, $to, $user);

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
            'employee_performance' => $employeePerformance,
            'campaign_analytics' => [
                'summary' => $campaignSummary,
                'campaigns' => $campaignReports,
            ],
            'response_time_cohorts' => $responseTimeCohorts,
            'sales_cycle_cohorts' => $salesCycleCohorts,
        ]);
    }
}
