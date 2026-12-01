<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class CrmCustomerHealthReport extends Report
{
    public function key(): string
    {
        return 'crm-customer-health';
    }

    public function title(): string
    {
        return 'Customer Health & Churn Risk Scorecard';
    }

    public function description(): string
    {
        return 'Evaluates active customer account condition, unresolved critical support tickets, recent touchpoints, and churn risk levels.';
    }

    public function group(): string
    {
        return 'CRM';
    }

    public function requires(): array
    {
        return ['crm_customers.view'];
    }

    public function defaultPreset(): string
    {
        return 'all';
    }

    public function filters(): array
    {
        return ['period', 'unit', 'user'];
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $today = $ctx->todayDate();
        $now = now();
        $cap = (int) config('reports.aggregate_limit', 50000);

        $query = $this->queries($ctx)->customers()
            ->leftJoin('organizations', 'organizations.id', '=', 'customers.organization_id')
            ->leftJoin('contacts', 'contacts.id', '=', 'customers.contact_id')
            ->select([
                'customers.id',
                'customers.number',
                'customers.status',
                'customers.owner_id',
                'customers.created_at',
                'organizations.name as org_name',
                'contacts.first_name as contact_first_name',
                'contacts.last_name as contact_last_name',
            ]);

        $customers = $query->orderBy('customers.id', 'asc')->limit($cap + 1)->get();
        $all = $customers->take($cap);
        $truncated = $customers->count() > $ctx->limit;
        $customerIds = $all->pluck('id')->all();

        $r = ReportResult::make()->skipSectionCharts();

        if ($all->isEmpty()) {
            $r->card('Active Customers', 0, 'No active customer accounts', 'neutral');
            $r->card('High-Risk Accounts', 0, 'Accounts requiring urgent intervention', 'neutral');
            $r->card('Medium-Risk Accounts', 0, 'Accounts with warning indicators', 'neutral');
            $r->card('Healthy Accounts', 0, 'Accounts in good standing', 'neutral');
            $r->card('Open Critical Tickets', 0, 'Unresolved high/critical tickets', 'neutral');
            $r->card('No Contact (>30d)', 0, 'Accounts with stale communication', 'neutral');

            $r->section('Customer Health & Churn Risk Scorecard', [
                'customer' => 'Customer',
                'owner' => 'Account Owner',
                'risk' => 'Risk Level',
                'open_tickets' => 'Open Tickets',
                'critical_tickets' => 'Critical Tickets',
                'last_activity' => 'Last Activity',
                'expiring' => 'Expiring Services',
                'status' => 'Status',
            ], [], 'No customer accounts match criteria.');

            return $r;
        }

        // Open tickets by customer
        $ticketsByCustomer = DB::table('tickets')
            ->whereIn('customer_id', $customerIds)
            ->whereNotIn('status', Support::ticketClosed())
            ->whereNotIn('status', ['closed', 'resolved', 'cancelled'])
            ->selectRaw('customer_id, count(*) as open_count, sum(case when severity in ("critical", "high") or priority in ("critical", "high") then 1 else 0 end) as critical_count')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        // Recent activity touchpoints (via polymorphic related_id/related_type or activity_links)
        $directActivities = DB::table('activities')
            ->whereIn('related_id', $customerIds)
            ->whereIn('related_type', ['customer', \App\Models\Customer::class])
            ->whereNull('deleted_at')
            ->selectRaw('related_id as customer_id, max(created_at) as last_activity_at')
            ->groupBy('related_id')
            ->pluck('last_activity_at', 'customer_id');

        $linkedActivities = collect();
        if (Schema::hasTable('activity_links')) {
            $linkedActivities = DB::table('activity_links')
                ->join('activities', 'activities.id', '=', 'activity_links.activity_id')
                ->whereIn('activity_links.customer_id', $customerIds)
                ->whereNull('activities.deleted_at')
                ->selectRaw('activity_links.customer_id, max(activities.created_at) as last_activity_at')
                ->groupBy('activity_links.customer_id')
                ->pluck('last_activity_at', 'customer_id');
        }

        $activitiesByCustomer = [];
        foreach ($customerIds as $cId) {
            $d1 = $directActivities[$cId] ?? null;
            $d2 = $linkedActivities[$cId] ?? null;
            if ($d1 && $d2) {
                $activitiesByCustomer[$cId] = $d1 > $d2 ? $d1 : $d2;
            } else {
                $activitiesByCustomer[$cId] = $d1 ?: $d2;
            }
        }

        // Expiring services within 60 days
        $expiringServices = DB::table('contracted_services')
            ->whereIn('customer_id', $customerIds)
            ->whereNotNull('ends_on')
            ->whereBetween('ends_on', [$today, Carbon::parse($today)->addDays(60)->toDateString()])
            ->selectRaw('customer_id, count(*) as expiring_count')
            ->groupBy('customer_id')
            ->pluck('expiring_count', 'customer_id');

        $users = Support::userNames($all->pluck('owner_id')->filter()->unique());

        $totalActive = 0;
        $highRiskCount = 0;
        $mediumRiskCount = 0;
        $healthyCount = 0;
        $totalCriticalTickets = 0;
        $staleContactCount = 0;

        $rows = $all->map(function ($c) use ($users, $ticketsByCustomer, $activitiesByCustomer, $expiringServices, $today, $now, &$totalActive, &$highRiskCount, &$mediumRiskCount, &$healthyCount, &$totalCriticalTickets, &$staleContactCount) {
            $customerName = trim((string) ($c->org_name ?: ($c->contact_first_name . ' ' . $c->contact_last_name)));
            if ($customerName === '') {
                $customerName = 'Customer #' . $c->id;
            }

            $tInfo = $ticketsByCustomer[$c->id] ?? null;
            $openT = (int) ($tInfo->open_count ?? 0);
            $critT = (int) ($tInfo->critical_count ?? 0);
            $totalCriticalTickets += $critT;

            $lastAct = $activitiesByCustomer[$c->id] ?? null;
            $daysSinceAct = $lastAct ? (int) Carbon::parse($lastAct)->diffInDays($now) : ($c->created_at ? (int) Carbon::parse($c->created_at)->diffInDays($now) : 999);
            if ($daysSinceAct > 30) {
                $staleContactCount++;
            }

            $expCount = (int) ($expiringServices[$c->id] ?? 0);

            // Risk Assessment Logic
            if ($critT > 0 || $daysSinceAct > 45 || $expCount > 0) {
                $risk = 'High Risk';
                $highRiskCount++;
            } elseif ($openT >= 2 || $daysSinceAct > 20) {
                $risk = 'Medium Risk';
                $mediumRiskCount++;
            } else {
                $risk = 'Healthy';
                $healthyCount++;
            }

            if ($c->status === 'active' || $c->status === 'customer') {
                $totalActive++;
            }

            return [
                'customer' => Support::link($c->number ? $c->number . ' · ' . $customerName : $customerName, '/crm/customers/' . $c->id),
                'owner' => $c->owner_id ? ($users[(int) $c->owner_id] ?? 'User #' . $c->owner_id) : 'Unassigned',
                'risk' => $risk,
                'open_tickets' => $openT,
                'critical_tickets' => $critT,
                'last_activity' => $lastAct ? Support::date($lastAct) . ' (' . $daysSinceAct . 'd ago)' : 'No recent contact',
                'expiring' => $expCount > 0 ? $expCount . ' service(s) expiring' : 'None',
                'status' => ucfirst((string) ($c->status ?: 'Active')),
            ];
        });

        $r->card('Active Customers', $totalActive > 0 ? $totalActive : $all->count(), 'Engaged accounts in portfolio', 'neutral');
        $r->card('High-Risk Accounts', $highRiskCount, 'Urgent intervention needed', $highRiskCount > 0 ? 'bad' : 'good');
        $r->card('Medium-Risk Accounts', $mediumRiskCount, 'Warning signs detected', $mediumRiskCount > 0 ? 'warn' : 'good');
        $r->card('Healthy Accounts', $healthyCount, 'Accounts in good operational standing', 'good');
        $r->card('Open Critical Tickets', $totalCriticalTickets, 'High/critical unresolved support issues', $totalCriticalTickets > 0 ? 'bad' : 'good');
        $r->card('No Contact (>30d)', $staleContactCount, 'Stale customer relationships', $staleContactCount > 0 ? 'warn' : 'good');

        $r->chart('Customer health risk tiers', [
            ['key' => 'healthy', 'label' => 'Healthy Accounts', 'value' => $healthyCount],
            ['key' => 'medium', 'label' => 'Medium Risk', 'value' => $mediumRiskCount],
            ['key' => 'high', 'label' => 'High Risk / Churn Alert', 'value' => $highRiskCount],
        ], 'donut', 'Accounts');

        $r->section(
            'Customer Health & Churn Risk Scorecard',
            [
                'customer' => 'Customer',
                'owner' => 'Account Owner',
                'risk' => 'Risk Level',
                'open_tickets' => 'Open Tickets',
                'critical_tickets' => 'Critical Tickets',
                'last_activity' => 'Last Touchpoint',
                'expiring' => 'Expiring Contracts',
                'status' => 'Status',
            ],
            $rows->take($ctx->limit)->all(),
            'Customer health ratings evaluated from support escalations, contract expiry, and touchpoint discipline.',
            $truncated
        );

        return $r;
    }
}
