<?php

namespace App\Services\ExecutiveDigest;

use App\Enums\Finance\BillStatus;
use App\Enums\Finance\BudgetBatchStatus;
use App\Enums\Finance\ExpenseStatus;
use App\Enums\Finance\FiscalPeriodStatus;
use App\Enums\Finance\InvoiceStatus;
use App\Enums\Procurement\RequisitionStatus;
use App\Models\BusinessDocument;
use App\Models\ExecutiveDigestSetting;
use App\Models\FinanceBill;
use App\Models\FinanceBillPayment;
use App\Models\FinanceExpense;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceFiscalYear;
use App\Models\FinanceInvoice;
use App\Models\FinancePayment;
use App\Models\Lead;
use App\Models\LeaveRequest;
use App\Models\Opportunity;
use App\Models\ProcurementRequisition;
use App\Models\Project;
use App\Models\ProjectScopeChange;
use App\Models\ProjectTaskEscalation;
use App\Models\RevenueTargetBatch;
use App\Models\Status;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\WeeklyPlan;
use App\Services\Finance\FinanceReportService;
use App\Services\Finance\RevenueTargetService;
use App\Services\Projects\ProjectProgress;
use Carbon\CarbonImmutable;

class ExecutiveDigestSnapshotBuilder
{
    public function __construct(
        private readonly FinanceReportService $financeReports,
        private readonly RevenueTargetService $revenueTargets,
        private readonly ProjectProgress $projectProgress,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(CarbonImmutable $date, ExecutiveDigestSetting $setting): array
    {
        $sections = array_flip($setting->sections ?? []);
        $thresholds = $setting->thresholds ?? config('executive_digest.defaults.thresholds');
        $snapshot = [
            'report_date' => $date->toDateString(),
            'timezone' => $date->getTimezone()->getName(),
            'currency' => config('finance.currency', 'ETB'),
            'app_url' => rtrim((string) config('app.url'), '/'),
            'sections' => [],
            'generated_at' => now()->toIso8601String(),
        ];

        if (isset($sections['operations'])) {
            $snapshot['sections']['operations'] = $this->operations($date, (int) $thresholds['escalation_pending_hours']);
        }

        if (isset($sections['finance'])) {
            $snapshot['sections']['finance'] = $this->finance($date, (int) $thresholds['cost_center_budget_percent']);
        }

        if (isset($sections['revenue'])) {
            $snapshot['sections']['revenue'] = $this->revenue($date);
        }

        if (isset($sections['approvals'])) {
            $snapshot['sections']['approvals'] = $this->approvals($date);
        }

        $snapshot['headline'] = $this->buildHeadline($snapshot['sections']);

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $sections
     * @return array<string, mixed>
     */
    private function buildHeadline(array $sections): array
    {
        $finance = $sections['finance'] ?? null;
        $revenue = $sections['revenue'] ?? null;
        $ops = $sections['operations'] ?? null;
        $approvals = $sections['approvals'] ?? null;

        $opsRedFlags = $ops === null ? 0 : (
            (int) ($ops['at_risk_projects'] ?? 0)
            + (int) ($ops['overdue_projects'] ?? 0)
            + (int) ($ops['overdue_high_priority_tasks'] ?? 0)
            + (int) ($ops['sla_breached_open_tickets'] ?? 0)
            + (int) ($ops['pending_escalations'] ?? 0)
        );

        $totalApprovals = $approvals === null ? 0 : (int) ($approvals['total'] ?? 0);
        $netCash = $finance === null ? null : (float) ($finance['net_cash_flow'] ?? 0.0);
        $overdueAr = $finance === null ? 0.0 : (float) ($finance['overdue_ar'] ?? 0.0);
        $overdueAp = $finance === null ? 0.0 : (float) ($finance['overdue_ap'] ?? 0.0);
        $nearBudgetCount = $finance === null ? 0 : count($finance['cost_centers_near_budget'] ?? []);
        $revenuePct = ($revenue !== null && ! empty($revenue['target_batch']))
            ? (float) ($revenue['achievement_percent'] ?? 0.0)
            : null;

        $status = 'healthy';
        if (
            $opsRedFlags >= 5
            || ($ops !== null && ((int) ($ops['sla_breached_open_tickets'] ?? 0) > 0 || (int) ($ops['at_risk_projects'] ?? 0) > 0))
            || ($netCash !== null && $netCash < 0 && ($overdueAr > 0 || $overdueAp > 0))
        ) {
            $status = 'critical';
        } elseif ($opsRedFlags > 0 || $totalApprovals > 0 || $overdueAr > 0 || $overdueAp > 0 || $nearBudgetCount > 0) {
            $status = 'attention';
        }

        return [
            'status' => $status,
            'net_cash_flow' => $netCash,
            'revenue_achievement_percent' => $revenuePct,
            'ops_red_flags' => $opsRedFlags,
            'pending_approvals' => $totalApprovals,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function finance(CarbonImmutable $date, int $budgetThreshold): array
    {
        $appUrl = rtrim((string) config('app.url'), '/');
        $startOfWindow = $date->subDays(29)->startOfDay();
        $cashIn = (float) FinancePayment::query()
            ->where('amount', '>', 0)
            ->whereDate('payment_date', '>=', $startOfWindow->toDateString())
            ->whereDate('payment_date', '<=', $date->toDateString())
            ->sum('amount');
        $vendorPayments = (float) FinanceBillPayment::query()
            ->where('amount', '>', 0)
            ->whereDate('payment_date', '>=', $startOfWindow->toDateString())
            ->whereDate('payment_date', '<=', $date->toDateString())
            ->sum('amount');
        $paidExpenses = (float) FinanceExpense::query()
            ->where('status', ExpenseStatus::Paid->value)
            ->where('amount', '>', 0)
            ->where(function ($query) use ($startOfWindow, $date): void {
                $query->whereBetween('paid_at', [$startOfWindow->startOfDay(), $date->endOfDay()])
                    ->orWhere(function ($fallback) use ($startOfWindow, $date): void {
                        $fallback->whereNull('paid_at')
                            ->whereBetween('expense_date', [$startOfWindow->toDateString(), $date->toDateString()]);
                    });
            })
            ->sum('amount');

        $overdueArBase = FinanceInvoice::query()
            ->whereIn('status', [
                InvoiceStatus::Sent->value,
                InvoiceStatus::PartiallyPaid->value,
                InvoiceStatus::Overdue->value,
            ])
            ->where('balance_due', '>', 0)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $date->toDateString());

        $overdueAr = (float) (clone $overdueArBase)->sum('balance_due');
        $overdueArCount = (clone $overdueArBase)->count();
        $topOverdueInvoices = (clone $overdueArBase)
            ->with(['customer.organization:id,name', 'customer.contact:id,first_name,last_name'])
            ->orderByDesc('balance_due')
            ->limit(8)
            ->get(['id', 'invoice_number', 'customer_id', 'issue_date', 'due_date', 'total', 'balance_due', 'currency', 'status'])
            ->map(fn (FinanceInvoice $inv): array => [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'customer_name' => $inv->customer?->displayName() ?? 'Customer',
                'issue_date' => $inv->issue_date?->toDateString(),
                'due_date' => $inv->due_date?->toDateString(),
                'days_overdue' => $inv->due_date ? (int) $inv->due_date->diffInDays($date) : 0,
                'total' => round((float) ($inv->total ?? $inv->balance_due), 2),
                'balance_due' => round((float) $inv->balance_due, 2),
                'currency' => $inv->currency,
                'status' => (string) $inv->status,
                'url' => "{$appUrl}/finance/invoices/{$inv->id}",
            ])
            ->values()
            ->all();

        $overdueApBase = FinanceBill::query()
            ->whereIn('status', [
                BillStatus::Posted->value,
                BillStatus::PartiallyPaid->value,
                BillStatus::Overdue->value,
            ])
            ->where('balance_due', '>', 0)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $date->toDateString());

        $overdueAp = (float) (clone $overdueApBase)->sum('balance_due');
        $overdueApCount = (clone $overdueApBase)->count();
        $topOverdueBills = (clone $overdueApBase)
            ->with(['vendor:id,name'])
            ->orderByDesc('balance_due')
            ->limit(8)
            ->get(['id', 'bill_number', 'vendor_id', 'bill_date', 'due_date', 'total', 'balance_due', 'currency', 'status'])
            ->map(fn (FinanceBill $bill): array => [
                'id' => $bill->id,
                'bill_number' => $bill->bill_number,
                'vendor_name' => $bill->vendor?->name ?? 'Vendor',
                'bill_date' => $bill->bill_date?->toDateString(),
                'due_date' => $bill->due_date?->toDateString(),
                'days_overdue' => $bill->due_date ? (int) $bill->due_date->diffInDays($date) : 0,
                'total' => round((float) ($bill->total ?? $bill->balance_due), 2),
                'balance_due' => round((float) $bill->balance_due, 2),
                'currency' => $bill->currency,
                'status' => (string) $bill->status,
                'url' => "{$appUrl}/finance/bills/{$bill->id}",
            ])
            ->values()
            ->all();

        $fiscalYear = FinanceFiscalYear::query()
            ->where('status', FiscalPeriodStatus::Open->value)
            ->whereDate('starts_on', '<=', $date->toDateString())
            ->whereDate('ends_on', '>=', $date->toDateString())
            ->orderByDesc('starts_on')
            ->first();
        $fiscalPeriod = $fiscalYear === null
            ? FinanceFiscalPeriod::query()
                ->where('status', FiscalPeriodStatus::Open->value)
                ->whereDate('starts_on', '<=', $date->toDateString())
                ->whereDate('ends_on', '>=', $date->toDateString())
                ->orderByDesc('starts_on')
                ->first()
            : null;
        $budgets = $fiscalYear !== null
            ? $this->financeReports->budgetVsActual(fiscalYearId: (int) $fiscalYear->id)
            : ($fiscalPeriod !== null
                ? $this->financeReports->budgetVsActual(fiscalPeriodId: (int) $fiscalPeriod->id)
                : $this->financeReports->budgetVsActual());

        $nearLimit = collect($budgets['rows'])
            ->filter(fn (array $row): bool => $row['utilization_pct'] !== null && $row['utilization_pct'] >= $budgetThreshold)
            ->sortByDesc('utilization_pct')
            ->map(fn (array $row): array => [
                'name' => $row['name'],
                'manager_name' => $row['manager_name'] ?? null,
                'annual_budget' => round((float) ($row['annual_budget'] ?? 0), 2),
                'actual_expense' => round((float) ($row['actual_expense'] ?? 0), 2),
                'remaining_budget' => round((float) ($row['remaining_budget'] ?? 0), 2),
                'utilization_percent' => round((float) $row['utilization_pct'], 1),
            ])
            ->values()
            ->all();

        $cashOut = round($vendorPayments + $paidExpenses, 2);
        $cashInRounded = round($cashIn, 2);

        return [
            'period_start' => $startOfWindow->toDateString(),
            'cash_in' => $cashInRounded,
            'cash_out' => $cashOut,
            'net_cash_flow' => round($cashInRounded - $cashOut, 2),
            'overdue_ar' => round($overdueAr, 2),
            'overdue_ar_count' => $overdueArCount,
            'top_overdue_invoices' => $topOverdueInvoices,
            'overdue_ap' => round($overdueAp, 2),
            'overdue_ap_count' => $overdueApCount,
            'top_overdue_bills' => $topOverdueBills,
            'cost_centers_near_budget' => $nearLimit,
            'budget_threshold_percent' => $budgetThreshold,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function revenue(CarbonImmutable $date): array
    {
        $appUrl = rtrim((string) config('app.url'), '/');
        $defaultCurrency = (string) config('finance.currency', 'ETB');

        $openOpportunities = Opportunity::query()
            ->whereHas('stage', fn ($q) => $q->where('is_won', false)->where('is_lost', false));

        $monthStart = $date->startOfMonth()->toDateString();
        $monthEnd = $date->endOfMonth()->toDateString();
        $closingThisMonth = (clone $openOpportunities)
            ->whereNotNull('expected_close_date')
            ->whereBetween('expected_close_date', [$monthStart, $monthEnd]);

        $topOpenOpportunities = (clone $openOpportunities)
            ->with([
                'customer.organization:id,name',
                'customer.contact:id,first_name,last_name',
                'organization:id,name',
                'primaryContact:id,first_name,last_name',
                'stage:id,name,win_probability',
                'owner:id,name',
            ])
            ->orderByRaw('CASE WHEN expected_close_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expected_close_date')
            ->orderByDesc('estimated_amount')
            ->limit(8)
            ->get([
                'id', 'number', 'name', 'customer_id', 'organization_id', 'primary_contact_id',
                'pipeline_stage_id', 'owner_id', 'deal_type', 'estimated_amount', 'probability',
                'currency', 'expected_close_date',
            ])
            ->map(function (Opportunity $opp) use ($appUrl, $defaultCurrency): array {
                $account = $opp->customer?->displayName()
                    ?? $opp->organization?->name
                    ?? $opp->primaryContact?->fullName()
                    ?? 'Prospect';

                return [
                    'id' => $opp->id,
                    'number' => $opp->number,
                    'name' => $opp->name,
                    'account_name' => $account,
                    'deal_type' => $opp->deal_type,
                    'stage_name' => $opp->stage?->name ?? 'Open',
                    'owner_name' => $opp->owner?->name ?? 'Unassigned',
                    'probability' => $opp->probability ?? $opp->stage?->win_probability,
                    'expected_close_date' => $opp->expected_close_date?->toDateString(),
                    'estimated_amount' => round((float) ($opp->estimated_amount ?? 0), 2),
                    'currency' => $opp->currency ?: $defaultCurrency,
                    'url' => "{$appUrl}/crm/opportunities/{$opp->id}",
                ];
            })
            ->values()
            ->all();

        $pipeline = [
            'open_deals_count' => (clone $openOpportunities)->count(),
            'open_pipeline_value' => round((float) (clone $openOpportunities)->sum('estimated_amount'), 2),
            'closing_this_month_count' => (clone $closingThisMonth)->count(),
            'closing_this_month_value' => round((float) (clone $closingThisMonth)->sum('estimated_amount'), 2),
            'new_leads_7d' => Lead::query()->where('created_at', '>=', $date->subDays(6)->startOfDay())->count(),
            'top_open_opportunities' => $topOpenOpportunities,
        ];

        $batch = RevenueTargetBatch::query()
            ->where('status', BudgetBatchStatus::Posted->value)
            ->whereDate('starts_on', '<=', $date->toDateString())
            ->whereDate('ends_on', '>=', $date->toDateString())
            ->orderByDesc('posted_at')
            ->orderByDesc('id')
            ->first();

        if ($batch === null) {
            return [
                'target_batch' => null,
                'target_amount' => 0.0,
                'won_revenue' => 0.0,
                'won_count' => 0,
                'achievement_percent' => 0.0,
                'teams' => [],
                'pipeline' => $pipeline,
            ];
        }

        $scorecard = $this->revenueTargets->scorecard($batch);

        return [
            'target_batch' => $batch->name,
            'target_amount' => $scorecard['totals']['target_amount'],
            'won_revenue' => $scorecard['totals']['won_revenue'],
            'won_count' => $scorecard['totals']['won_count'],
            'achievement_percent' => $scorecard['totals']['achievement_pct'],
            'teams' => array_map(fn (array $row): array => [
                'name' => $row['team_name'],
                'deal_type' => $row['deal_type'],
                'target_amount' => $row['target_amount'],
                'won_revenue' => $row['won_revenue'],
                'won_count' => $row['won_count'],
                'achievement_percent' => $row['achievement_pct'],
            ], $scorecard['rows']),
            'pipeline' => $pipeline,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function operations(CarbonImmutable $date, int $pendingHours): array
    {
        $appUrl = rtrim((string) config('app.url'), '/');
        $closedProjectStatuses = Status::closedKeys('project', (array) config('projects.statuses.closed', []));
        $closedTaskStatuses = array_values(array_unique([
            ...(array) config('tasks.statuses.closed', ['completed', 'cancelled']),
            (string) config('tasks.statuses.completed', 'completed'),
        ]));
        $closedTicketStatuses = (array) config('tickets.statuses.closed', ['closed', 'cancelled']);

        $atRiskCount = Project::query()->where('status', 'at_risk')->whereNull('archived_at')->count();
        $overdueProjectsCount = Project::query()
            ->whereNotNull('planned_end_date')
            ->whereDate('planned_end_date', '<', $date->toDateString())
            ->whereNotIn('status', $closedProjectStatuses)
            ->whereNull('archived_at')
            ->count();

        $openProjectsBase = Project::query()
            ->whereNull('archived_at')
            ->whereNotIn('status', $closedProjectStatuses);

        $includedProjectsTotal = (clone $openProjectsBase)->count();
        $dateString = $date->toDateString();

        $includedProjects = (clone $openProjectsBase)
            ->select([
                'id', 'project_number', 'name', 'organizational_unit_id',
                'lead_user_id', 'owner_user_id', 'priority', 'status',
                'start_date', 'planned_end_date',
            ])
            ->with(['organizationalUnit:id,name', 'lead:id,name', 'owner:id,name'])
            ->withProgressCounts()
            ->withCount([
                'tasks as overdue_tasks_count' => fn ($q) => $q
                    ->doesntHave('subtasks')
                    ->whereNotIn('status', $closedTaskStatuses)
                    ->whereNotNull('due_date')
                    ->whereDate('due_date', '<', $dateString),
            ])
            ->orderByRaw("CASE status WHEN 'at_risk' THEN 0 WHEN 'on_hold' THEN 2 ELSE 1 END")
            ->orderByRaw('CASE WHEN planned_end_date IS NOT NULL AND planned_end_date < ? THEN 0 ELSE 1 END', [$dateString])
            ->orderByRaw('CASE WHEN planned_end_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('planned_end_date')
            ->orderBy('id')
            ->limit(15)
            ->get()
            ->map(function (Project $p) use ($appUrl, $date): array {
                $progress = $this->projectProgress->for($p);
                $daysOverdue = $p->planned_end_date && $p->planned_end_date->lt($date->startOfDay())
                    ? (int) $p->planned_end_date->diffInDays($date)
                    : 0;
                $daysRemaining = $p->planned_end_date && ! $p->planned_end_date->lt($date->startOfDay())
                    ? (int) $date->startOfDay()->diffInDays($p->planned_end_date)
                    : null;

                return [
                    'id' => $p->id,
                    'project_number' => $p->project_number,
                    'name' => $p->name,
                    'unit' => $p->organizationalUnit?->name ?? 'General',
                    'lead' => $p->lead?->name ?? $p->owner?->name ?? 'Unassigned',
                    'owner' => $p->owner?->name ?? 'Unassigned',
                    'priority' => $p->priority ?? 'medium',
                    'status' => $p->status,
                    'progress_percent' => $progress['percent'],
                    'tasks_done' => (int) ($progress['tasks']['done'] ?? 0),
                    'tasks_total' => (int) ($progress['tasks']['total'] ?? 0),
                    'overdue_tasks_count' => (int) ($p->overdue_tasks_count ?? 0),
                    'milestones_done' => (int) ($progress['milestones']['done'] ?? 0),
                    'milestones_total' => (int) ($progress['milestones']['total'] ?? 0),
                    'start_date' => $p->start_date?->toDateString(),
                    'planned_end_date' => $p->planned_end_date?->toDateString(),
                    'days_overdue' => $daysOverdue,
                    'days_remaining' => $daysRemaining,
                    'url' => "{$appUrl}/projects/{$p->id}",
                ];
            })
            ->values()
            ->all();

        $flaggedProjects = array_values(array_filter(
            $includedProjects,
            static fn (array $p): bool => $p['status'] === 'at_risk' || $p['days_overdue'] > 0,
        ));

        $overdueHighTasksBase = Task::query()
            ->whereIn('priority', ['high', 'critical'])
            ->whereNotIn('status', $closedTaskStatuses)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $dateString);

        $overdueHighTasksCount = (clone $overdueHighTasksBase)->count();
        $topOverdueTasks = (clone $overdueHighTasksBase)
            ->with(['project:id,name', 'assignee:id,name'])
            ->orderByRaw("CASE priority WHEN 'critical' THEN 1 ELSE 2 END")
            ->orderBy('due_date')
            ->limit(8)
            ->get(['id', 'task_number', 'title', 'project_id', 'assignee_user_id', 'priority', 'status', 'due_date'])
            ->map(fn (Task $t): array => [
                'id' => $t->id,
                'task_number' => $t->task_number,
                'title' => $t->title,
                'project_name' => $t->project?->name ?? 'Standalone',
                'assignee' => $t->assignee?->name ?? 'Unassigned',
                'priority' => $t->priority,
                'status' => $t->status,
                'due_date' => $t->due_date?->toDateString(),
                'days_overdue' => $t->due_date ? (int) $t->due_date->diffInDays($date) : 0,
                'url' => "{$appUrl}/tasks/{$t->id}",
            ])
            ->values()
            ->all();

        $topFlaggedTickets = Ticket::query()
            ->with(['organizationalUnit:id,name', 'owner:id,name'])
            ->whereNotIn('status', $closedTicketStatuses)
            ->where(function ($q) use ($dateString): void {
                $q->where('sla_breached', true)
                    ->orWhere(function ($sub) use ($dateString): void {
                        $sub->whereNotNull('target_resolution_on')
                            ->whereDate('target_resolution_on', '<', $dateString);
                    });
            })
            ->orderByDesc('sla_breached')
            ->orderByRaw("CASE priority WHEN 'critical' THEN 0 WHEN 'high' THEN 1 ELSE 2 END")
            ->orderBy('target_resolution_on')
            ->limit(8)
            ->get([
                'id', 'ticket_number', 'title', 'organizational_unit_id', 'owner_user_id',
                'priority', 'severity', 'status', 'sla_breached', 'target_resolution_on',
            ])
            ->map(fn (Ticket $t): array => [
                'id' => $t->id,
                'ticket_number' => $t->ticket_number,
                'title' => $t->title,
                'unit' => $t->organizationalUnit?->name ?? 'General',
                'owner' => $t->owner?->name ?? 'Unassigned',
                'priority' => $t->priority,
                'severity' => $t->severity,
                'status' => $t->status,
                'sla_breached' => (bool) $t->sla_breached,
                'target_resolution_on' => $t->target_resolution_on?->toDateString(),
                'days_overdue' => $t->target_resolution_on && $t->target_resolution_on->lt($date->startOfDay())
                    ? (int) $t->target_resolution_on->diffInDays($date)
                    : 0,
                'url' => "{$appUrl}/tickets/{$t->id}",
            ])
            ->values()
            ->all();

        $pendingEscalationsBase = ProjectTaskEscalation::query()
            ->where('status', 'submitted')
            ->where('created_at', '<=', $date->subHours($pendingHours));

        $pendingEscalationsCount = (clone $pendingEscalationsBase)->count();
        $topPendingEscalations = (clone $pendingEscalationsBase)
            ->with(['project:id,name,organizational_unit_id', 'project.organizationalUnit:id,name', 'submitter:id,name'])
            ->orderBy('created_at')
            ->limit(8)
            ->get(['id', 'escalation_number', 'curated_title', 'urgency', 'project_id', 'submitted_by', 'created_at'])
            ->map(fn (ProjectTaskEscalation $e): array => [
                'id' => $e->id,
                'escalation_number' => $e->escalation_number,
                'title' => $e->curated_title,
                'urgency' => $e->urgency ?? 'high',
                'project_name' => $e->project?->name ?? 'Project',
                'unit' => $e->project?->organizationalUnit?->name ?? 'General',
                'submitter' => $e->submitter?->name ?? 'Team Member',
                'hours_pending' => $e->created_at ? (int) $e->created_at->diffInHours($date) : 0,
                'url' => "{$appUrl}/projects/escalations/{$e->id}",
            ])
            ->values()
            ->all();

        return [
            'included_projects_total' => $includedProjectsTotal,
            'included_projects' => $includedProjects,
            'at_risk_projects' => $atRiskCount,
            'overdue_projects' => $overdueProjectsCount,
            'flagged_projects' => $flaggedProjects,
            'overdue_high_priority_tasks' => $overdueHighTasksCount,
            'top_overdue_tasks' => $topOverdueTasks,
            'overdue_open_tickets' => Ticket::query()
                ->whereNotIn('status', $closedTicketStatuses)
                ->whereNotNull('target_resolution_on')
                ->whereDate('target_resolution_on', '<', $dateString)
                ->count(),
            'sla_breached_open_tickets' => Ticket::query()
                ->whereNotIn('status', $closedTicketStatuses)
                ->where('sla_breached', true)
                ->count(),
            'top_flagged_tickets' => $topFlaggedTickets,
            'pending_escalations' => $pendingEscalationsCount,
            'top_pending_escalations' => $topPendingEscalations,
            'escalation_threshold_hours' => $pendingHours,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function approvals(CarbonImmutable $date): array
    {
        $appUrl = rtrim((string) config('app.url'), '/');
        $currency = (string) config('finance.currency', 'ETB');

        $expenseBase = FinanceExpense::query()->where('status', ExpenseStatus::Submitted->value);
        $leaveBase = LeaveRequest::query()->where('status', 'pending');
        $planBase = WeeklyPlan::query()->where('status', 'submitted');
        $docBase = BusinessDocument::query()->where('status', 'in_review');
        $scopeBase = ProjectScopeChange::query()->where('status', 'pending');
        $reqBase = ProcurementRequisition::query()->where('status', RequisitionStatus::Submitted->value);

        $counts = [
            'expense_claims' => (clone $expenseBase)->count(),
            'leave_requests' => (clone $leaveBase)->count(),
            'weekly_plans' => (clone $planBase)->count(),
            'business_documents' => (clone $docBase)->count(),
            'project_scope_changes' => (clone $scopeBase)->count(),
            'procurement_requisitions' => (clone $reqBase)->count(),
        ];

        $items = [];

        foreach ((clone $expenseBase)->with('submitter:id,name')->orderBy('created_at')->limit(3)->get(['id', 'expense_number', 'title', 'amount', 'currency', 'submitted_by_user_id', 'created_at']) as $exp) {
            $items[] = [
                'category' => 'expense_claims',
                'category_label' => 'Expense',
                'badge_bg' => '#dbeafe',
                'badge_text' => '#1e40af',
                'reference' => $exp->expense_number,
                'title' => $exp->title,
                'requester' => $exp->submitter?->name ?? 'Employee',
                'meta' => number_format((float) $exp->amount, 2).' '.($exp->currency ?: $currency),
                'submitted_at' => $exp->created_at?->toDateString(),
                'days_waiting' => $exp->created_at ? (int) $exp->created_at->diffInDays($date) : 0,
                'url' => "{$appUrl}/finance/expenses/{$exp->id}",
            ];
        }

        foreach ((clone $reqBase)->with('requester:id,name')->orderBy('submitted_at')->orderBy('created_at')->limit(3)->get(['id', 'requisition_number', 'title', 'estimated_total', 'currency', 'requested_by_user_id', 'submitted_at', 'created_at']) as $req) {
            $ts = $req->submitted_at ?? $req->created_at;
            $items[] = [
                'category' => 'procurement_requisitions',
                'category_label' => 'Procurement',
                'badge_bg' => '#ede9fe',
                'badge_text' => '#5b21b6',
                'reference' => $req->requisition_number,
                'title' => $req->title,
                'requester' => $req->requester?->name ?? 'Requester',
                'meta' => number_format((float) $req->estimated_total, 2).' '.($req->currency ?: $currency),
                'submitted_at' => $ts?->toDateString(),
                'days_waiting' => $ts ? (int) $ts->diffInDays($date) : 0,
                'url' => "{$appUrl}/procurement/requisitions/{$req->id}",
            ];
        }

        foreach ((clone $leaveBase)->with(['employee:id,full_name', 'requester:id,name', 'type:id,name'])->orderBy('created_at')->limit(3)->get(['id', 'employee_profile_id', 'leave_type_id', 'start_date', 'end_date', 'days', 'requested_by', 'created_at']) as $leave) {
            $empName = $leave->employee?->full_name ?: ($leave->requester?->name ?? 'Employee');
            $typeName = $leave->type?->name ?? 'Leave Request';
            $items[] = [
                'category' => 'leave_requests',
                'category_label' => 'Leave',
                'badge_bg' => '#cffafe',
                'badge_text' => '#155e75',
                'reference' => $leave->start_date?->toDateString().' → '.$leave->end_date?->toDateString(),
                'title' => $typeName,
                'requester' => $empName,
                'meta' => rtrim(rtrim(number_format((float) $leave->days, 1), '0'), '.').' day(s)',
                'submitted_at' => $leave->created_at?->toDateString(),
                'days_waiting' => $leave->created_at ? (int) $leave->created_at->diffInDays($date) : 0,
                'url' => "{$appUrl}/leave?status=pending",
            ];
        }

        foreach ((clone $planBase)->with(['owner:id,name', 'project:id,name'])->orderBy('created_at')->limit(3)->get(['id', 'plan_number', 'title', 'period_start', 'period_end', 'owner_user_id', 'project_id', 'created_at']) as $plan) {
            $items[] = [
                'category' => 'weekly_plans',
                'category_label' => 'Weekly Plan',
                'badge_bg' => '#d1fae5',
                'badge_text' => '#065f46',
                'reference' => $plan->plan_number,
                'title' => $plan->title ?: ($plan->project?->name ?? 'Weekly Plan'),
                'requester' => $plan->owner?->name ?? 'Owner',
                'meta' => $plan->period_start?->toDateString().' → '.$plan->period_end?->toDateString(),
                'submitted_at' => $plan->created_at?->toDateString(),
                'days_waiting' => $plan->created_at ? (int) $plan->created_at->diffInDays($date) : 0,
                'url' => "{$appUrl}/weekly-plans/{$plan->id}",
            ];
        }

        foreach ((clone $docBase)->with('owner:id,name')->orderBy('submitted_at')->orderBy('created_at')->limit(3)->get(['id', 'document_number', 'title', 'document_type', 'owner_id', 'submitted_at', 'created_at']) as $doc) {
            $ts = $doc->submitted_at ?? $doc->created_at;
            $items[] = [
                'category' => 'business_documents',
                'category_label' => 'Document',
                'badge_bg' => '#fef3c7',
                'badge_text' => '#92400e',
                'reference' => $doc->document_number,
                'title' => $doc->title,
                'requester' => $doc->owner?->name ?? 'Owner',
                'meta' => ucfirst((string) ($doc->document_type ?? 'Document')),
                'submitted_at' => $ts?->toDateString(),
                'days_waiting' => $ts ? (int) $ts->diffInDays($date) : 0,
                'url' => "{$appUrl}/documents/{$doc->id}",
            ];
        }

        foreach ((clone $scopeBase)->with(['project:id,project_number,name', 'requester:id,name'])->orderBy('created_at')->limit(3)->get(['id', 'project_id', 'title', 'requested_by', 'created_at']) as $scope) {
            $items[] = [
                'category' => 'project_scope_changes',
                'category_label' => 'Scope Change',
                'badge_bg' => '#fee2e2',
                'badge_text' => '#991b1b',
                'reference' => $scope->project?->project_number ?? 'Project',
                'title' => $scope->title,
                'requester' => $scope->requester?->name ?? 'Requester',
                'meta' => $scope->project?->name ?? 'Scope Change',
                'submitted_at' => $scope->created_at?->toDateString(),
                'days_waiting' => $scope->created_at ? (int) $scope->created_at->diffInDays($date) : 0,
                'url' => "{$appUrl}/projects/{$scope->project_id}/risks",
            ];
        }

        usort($items, static fn (array $a, array $b): int => $b['days_waiting'] <=> $a['days_waiting']);

        return [
            ...$counts,
            'total' => array_sum($counts),
            'items' => array_slice($items, 0, 12),
        ];
    }
}
