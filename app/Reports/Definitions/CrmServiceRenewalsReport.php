<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

final class CrmServiceRenewalsReport extends Report
{
    public function key(): string
    {
        return 'crm-service-renewals';
    }

    public function title(): string
    {
        return 'Contracted Services & Renewal Pipeline';
    }

    public function description(): string
    {
        return 'Tracks active customer contracts, expiring services approaching renewal in 30/60/90 days, renewal value at risk, and unrenewed contracts.';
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
        return ['period', 'unit', 'user', 'contract_status'];
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $today = $ctx->todayDate();
        $now = now();
        $cap = (int) config('reports.aggregate_limit', 50000);

        $query = $this->queries($ctx)->contractedServices()
            ->leftJoin('organizations', 'organizations.id', '=', 'customers.organization_id')
            ->leftJoin('contacts', 'contacts.id', '=', 'customers.contact_id')
            ->leftJoin('products', 'products.id', '=', 'contracted_services.product_id')
            ->select([
                'contracted_services.id',
                'contracted_services.customer_id',
                'contracted_services.contract_reference',
                'contracted_services.status',
                'contracted_services.unit_price',
                'contracted_services.currency_code',
                'contracted_services.starts_on',
                'contracted_services.ends_on',
                'customers.number as customer_number',
                'customers.owner_id',
                'organizations.name as org_name',
                'contacts.first_name as contact_first_name',
                'contacts.last_name as contact_last_name',
                'products.name as product_name',
            ]);

        if ($ctx->hasPeriod()) {
            $query->where('contracted_services.starts_on', '<=', $ctx->toDate())
                ->where(function ($q) use ($ctx) {
                    $q->whereNull('contracted_services.ends_on')
                        ->orWhere('contracted_services.ends_on', '>=', $ctx->fromDate());
                });
        }

        if ($ctx->contractStatus !== null) {
            if ($ctx->contractStatus === 'active') {
                $query->where('contracted_services.status', 'active');
            } elseif ($ctx->contractStatus === 'renewing_30') {
                $query->whereNotNull('contracted_services.ends_on')
                    ->whereBetween('contracted_services.ends_on', [$today, Carbon::parse($today)->addDays(30)->toDateString()]);
            } elseif ($ctx->contractStatus === 'renewing_60') {
                $query->whereNotNull('contracted_services.ends_on')
                    ->whereBetween('contracted_services.ends_on', [$today, Carbon::parse($today)->addDays(60)->toDateString()]);
            } elseif ($ctx->contractStatus === 'renewing_90') {
                $query->whereNotNull('contracted_services.ends_on')
                    ->whereBetween('contracted_services.ends_on', [$today, Carbon::parse($today)->addDays(90)->toDateString()]);
            } elseif ($ctx->contractStatus === 'expired') {
                $query->whereNotNull('contracted_services.ends_on')
                    ->where('contracted_services.ends_on', '<', $today);
            } else {
                $query->where('contracted_services.status', $ctx->contractStatus);
            }
        }

        $records = $query->orderBy('contracted_services.ends_on', 'asc')->limit($cap + 1)->get();
        $all = $records->take($cap);
        $truncated = $records->count() > $ctx->limit;

        $r = ReportResult::make()->skipSectionCharts();

        if ($all->isEmpty()) {
            $r->card('Active Contracts', 0, 'No active service contracts', 'neutral');
            $r->card('Renewing in 30 Days', 0, 'No renewals due within 30 days', 'neutral');
            $r->card('Renewing in 60 Days', 0, 'No renewals due within 60 days', 'neutral');
            $r->card('Renewal Value at Risk', '0.00', 'No contract revenue at risk', 'neutral');
            $r->card('Expired Unrenewed', 0, 'No expired contracts', 'neutral');
            $r->section('Contracted Services & Renewal Pipeline', [
                'customer' => 'Customer', 'product' => 'Product / Service', 'status' => 'Status',
                'ends_on' => 'Renewal Date', 'days' => 'Days Remaining', 'value' => 'Value', 'owner' => 'Owner',
            ], [], 'No contracts match the selected filters.');

            return $r;
        }

        $users = Support::userNames($all->pluck('owner_id')->filter()->unique());

        $activeCount = 0;
        $renewing30 = 0;
        $renewing60 = 0;
        $renewing90 = 0;
        $expiredCount = 0;
        $totalValueAtRisk = 0.0;
        $totalActiveValue = 0.0;

        foreach ($all as $c) {
            $val = (float) $c->unit_price;
            $endsOn = $c->ends_on;

            if ($endsOn !== null) {
                $days = (int) Carbon::parse($today)->diffInDays(Carbon::parse($endsOn), false);

                if ($days < 0) {
                    $expiredCount++;
                    $totalValueAtRisk += $val;
                } elseif ($days <= 30) {
                    $renewing30++;
                    $renewing60++;
                    $renewing90++;
                    $totalValueAtRisk += $val;
                } elseif ($days <= 60) {
                    $renewing60++;
                    $renewing90++;
                } elseif ($days <= 90) {
                    $renewing90++;
                }
            }

            if ($c->status === 'active') {
                $activeCount++;
                $totalActiveValue += $val;
            }
        }

        $r->card('Active Contracts', $activeCount, 'Currently active contracts', 'good');
        $r->card('Renewing in 30 Days', $renewing30, 'Approaching expiration within 30d', $renewing30 > 0 ? 'bad' : 'good');
        $r->card('Renewing in 60 Days', $renewing60, 'Expiring in next 60 days', $renewing60 > 0 ? 'warn' : 'neutral');
        $r->card('Renewing in 90 Days', $renewing90, 'Expiring in next 90 days', 'neutral');
        $r->card('Renewal Value at Risk', number_format($totalValueAtRisk, 2), 'Total value of expiring & expired contracts', $totalValueAtRisk > 0 ? 'bad' : 'good');
        $r->card('Expired Unrenewed', $expiredCount, 'Contracts past renewal date', $expiredCount > 0 ? 'bad' : 'good');

        $r->chart('Renewal timeline distribution', [
            ['key' => 'renew_30', 'label' => '≤ 30 Days', 'value' => $renewing30],
            ['key' => 'renew_60', 'label' => '31 - 60 Days', 'value' => max(0, $renewing60 - $renewing30)],
            ['key' => 'renew_90', 'label' => '61 - 90 Days', 'value' => max(0, $renewing90 - $renewing60)],
            ['key' => 'expired', 'label' => 'Expired', 'value' => $expiredCount],
            ['key' => 'active_long', 'label' => '> 90 Days Active', 'value' => max(0, $activeCount - $renewing90 - $expiredCount)],
        ], 'bar', 'Contracts');

        $rows = $all->take($ctx->limit)->map(function ($c) use ($users, $today) {
            $customerName = trim((string) ($c->org_name ?: ($c->contact_first_name.' '.$c->contact_last_name)));
            if ($customerName === '') {
                $customerName = 'Customer #'.$c->customer_id;
            }

            $daysRemaining = '—';
            $urgency = 'Active';

            if ($c->ends_on !== null) {
                $days = (int) Carbon::parse($today)->diffInDays(Carbon::parse($c->ends_on), false);
                if ($days < 0) {
                    $daysRemaining = abs($days).'d overdue';
                    $urgency = 'Expired';
                } else {
                    $daysRemaining = $days.'d remaining';
                    $urgency = $days <= 30 ? 'High Risk' : ($days <= 60 ? 'Medium Risk' : 'Healthy');
                }
            }

            return [
                'customer' => Support::link($c->customer_number ? $c->customer_number.' · '.$customerName : $customerName, '/crm/customers/'.$c->customer_id),
                'product' => (string) ($c->product_name ?: ($c->contract_reference ?: 'Service #'.$c->id)),
                'status' => ucfirst((string) $c->status).' ('.$urgency.')',
                'starts_on' => Support::date($c->starts_on),
                'ends_on' => Support::date($c->ends_on),
                'days' => $daysRemaining,
                'value' => ($c->currency_code ?: 'ETB').' '.number_format((float) $c->unit_price, 2),
                'owner' => $c->owner_id ? ($users[(int) $c->owner_id] ?? 'User #'.$c->owner_id) : 'Unassigned',
            ];
        })->all();

        $r->section(
            'Contracted Services & Renewal Pipeline',
            [
                'customer' => 'Customer',
                'product' => 'Product / Service',
                'status' => 'Status',
                'starts_on' => 'Start Date',
                'ends_on' => 'Renewal Date',
                'days' => 'Days Remaining',
                'value' => 'Contract Value',
                'owner' => 'Account Owner',
            ],
            $rows,
            'Customer service contracts ordered by renewal date urgency.',
            $truncated
        );

        return $r;
    }
}
