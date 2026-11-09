<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The four small number cards shown above each CRM list.
 *
 * Every count goes through accessibleBy(), exactly like the list itself, so a user only ever sees
 * numbers for records they are allowed to open.
 */
final class CrmStats
{
    /** @return list<array{label: string, value: int|string}> */
    public static function leads($user): array
    {
        $base = fn () => Lead::query()->accessibleBy($user, 'crm_leads.view');

        $total = $base()->count();
        $converted = $base()->where('status', 'converted')->count();

        return [
            ['label' => 'Total Leads', 'value' => $total],
            ['label' => 'Unassigned', 'value' => $base()->whereNull('assigned_to_id')->whereIn('status', ['new', 'contacted', 'qualified'])->count()],
            ['label' => 'Qualified', 'value' => $base()->where('status', 'qualified')->count()],
            ['label' => 'Conversion', 'value' => ($total > 0 ? (int) round($converted / $total * 100) : 0).'%'],
        ];
    }

    /** @return list<array{label: string, value: int|string}> */
    public static function organizations($user): array
    {
        $base = fn () => Organization::query()->accessibleBy($user, 'crm_organizations.view');

        return [
            ['label' => 'Organizations', 'value' => $base()->count()],
            ['label' => 'With contacts', 'value' => $base()->whereHas('contacts')->count()],
            ['label' => 'Customers', 'value' => $base()->whereHas('customers')->count()],
            ['label' => 'Added this month', 'value' => $base()->where('created_at', '>=', Carbon::now()->startOfMonth())->count()],
        ];
    }

    /** @return list<array{label: string, value: int|string}> */
    public static function contacts($user): array
    {
        $base = fn () => Contact::query()->accessibleBy($user, 'crm_contacts.view');

        return [
            ['label' => 'Contacts', 'value' => $base()->count()],
            ['label' => 'Organizations', 'value' => $base()->whereNotNull('organization_id')->distinct()->count('organization_id')],
            ['label' => 'No owner', 'value' => $base()->whereNull('owner_id')->count()],
            ['label' => 'Added this month', 'value' => $base()->where('created_at', '>=', Carbon::now()->startOfMonth())->count()],
        ];
    }

    /** @return list<array{label: string, value: int|string}> */
    public static function customers($user): array
    {
        $base = fn () => Customer::query()->accessibleBy($user, 'crm_customers.view');

        return [
            ['label' => 'Customers', 'value' => $base()->count()],
            ['label' => 'Active', 'value' => $base()->where('status', 'active')->count()],
            ['label' => 'Organizations', 'value' => $base()->where('party_type', 'organization')->count()],
            ['label' => 'Individuals', 'value' => $base()->where('party_type', 'individual')->count()],
        ];
    }

    /** @return list<array{label: string, value: int|string}> */
    public static function opportunities($user): array
    {
        $base = fn () => Opportunity::query()->accessibleBy($user, 'crm_opportunities.view');
        $open = fn () => $base()->whereNull('won_at')->whereNull('lost_at');
        $quarter = Carbon::now()->startOfQuarter();

        return [
            ['label' => 'Open', 'value' => $open()->count()],
            self::pipelineCard($open()),
            ['label' => 'Won this quarter', 'value' => $base()->where('won_at', '>=', $quarter)->count()],
            ['label' => 'Lost this quarter', 'value' => $base()->where('lost_at', '>=', $quarter)->count()],
        ];
    }

    /** @return list<array{label: string, value: int|string}> */
    public static function activities($user): array
    {
        $base = fn () => Activity::query()->accessibleBy($user, 'crm_activities.view');
        $now = Carbon::now();

        return [
            ['label' => 'Activities', 'value' => $base()->count()],
            ['label' => 'Due today', 'value' => $base()->whereNull('completed_at')->whereBetween('due_at', [$now->copy()->startOfDay(), $now->copy()->endOfDay()])->count()],
            ['label' => 'Overdue', 'value' => $base()->whereNull('completed_at')->where('due_at', '<', $now)->count()],
            ['label' => 'Done this month', 'value' => $base()->where('completed_at', '>=', $now->copy()->startOfMonth())->count()],
        ];
    }

    /**
     * Open pipeline value, summed per currency so amounts in different currencies are never added together.
     *
     * @param  Builder<Opportunity>  $open
     * @return array{label: string, value: string}
     */
    private static function pipelineCard(Builder $open): array
    {
        $totals = $open->toBase()
            ->reorder()
            ->selectRaw('currency, coalesce(sum(estimated_amount), 0) as amount')
            ->groupBy('currency')
            ->orderBy('currency')
            ->pluck('amount', 'currency');

        if ($totals->count() <= 1) {
            return [
                'label' => 'Pipeline ('.($totals->keys()->first() ?? CrmOptions::defaultCurrency()).')',
                'value' => self::compact((float) ($totals->first() ?? 0)),
            ];
        }

        return [
            'label' => 'Pipeline',
            'value' => $totals->map(fn ($amount, $currency) => self::compact((float) $amount).' '.$currency)->implode(' · '),
        ];
    }

    /** 2400000 becomes "2.4M", 480000 becomes "480K". */
    private static function compact(float $amount): string
    {
        if ($amount >= 1_000_000) {
            return rtrim(rtrim(number_format($amount / 1_000_000, 1, '.', ''), '0'), '.').'M';
        }

        if ($amount >= 1_000) {
            return number_format((int) round($amount / 1_000)).'K';
        }

        return number_format((int) round($amount));
    }
}
