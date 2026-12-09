<?php

namespace App\Services\Finance;

use App\Enums\Finance\AccountType;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceFiscalYear;
use App\Models\FinanceJournalLine;
use App\Models\FinanceTaxRule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class FinanceTaxRuleService
{
    public function __construct(
        private readonly FinanceSystemAccounts $accounts,
    ) {}

    /**
     * Resolve the active effective-dated tax rule for a category on a given date.
     */
    public function activeRuleFor(string $category, ?string $asOfDate = null): ?FinanceTaxRule
    {
        $date = $asOfDate ?: now()->toDateString();

        return FinanceTaxRule::query()
            ->where('tax_category', $category)
            ->effectiveOn($date)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Dynamically compute exact withholding tax for a transaction based on the active
     * effective-dated rule for the transaction date.
     *
     * @return array{
     *     applicable: bool,
     *     rate: float,
     *     threshold: float,
     *     amount: float,
     *     rule_code: ?string,
     *     rule_name: ?string,
     *     proclamation_ref: ?string,
     * }
     */
    public function computeWithholding(
        string $supplyType,
        float $subtotal,
        bool $hasTin = true,
        ?string $asOfDate = null,
    ): array {
        $category = ! $hasTin
            ? FinanceTaxRule::CATEGORY_WHT_NO_TIN
            : ($supplyType === 'goods' ? FinanceTaxRule::CATEGORY_WHT_GOODS : FinanceTaxRule::CATEGORY_WHT_SERVICES);

        $rule = $this->activeRuleFor($category, $asOfDate);

        if ($rule === null) {
            return [
                'applicable' => false,
                'rate' => 0.0,
                'threshold' => 0.0,
                'amount' => 0.0,
                'rule_code' => null,
                'rule_name' => null,
                'proclamation_ref' => null,
            ];
        }

        $rate = round((float) $rule->rate, 4);
        $threshold = round((float) ($rule->threshold_amount ?? 0), 2);
        $applicable = $subtotal >= $threshold && $rate > 0;
        $amount = $applicable ? round($subtotal * ($rate / 100), 2) : 0.0;

        return [
            'applicable' => $applicable,
            'rate' => $rate,
            'threshold' => $threshold,
            'amount' => $amount,
            'rule_code' => $rule->code,
            'rule_name' => $rule->name,
            'proclamation_ref' => $rule->proclamation_ref,
        ];
    }

    /**
     * Compute exact GL-backed tax liability for a date range (e.g. a Fiscal Period or Fiscal Year)
     * driven entirely by the effective-dated rules in `finance_tax_rules`.
     *
     * @return array<string, mixed>
     */
    public function computeTaxPosition(
        string $startDate,
        string $endDate,
        ?int $fiscalPeriodId = null,
        bool $includeQuarterlySchedule = true,
    ): array {
        $vatRule = $this->activeRuleFor(FinanceTaxRule::CATEGORY_VAT, $endDate);
        $citRule = $this->activeRuleFor(FinanceTaxRule::CATEGORY_CIT, $endDate);
        $matRule = $this->activeRuleFor(FinanceTaxRule::CATEGORY_MAT, $endDate);
        $qtrRule = $this->activeRuleFor(FinanceTaxRule::CATEGORY_CIT_QUARTERLY_ADVANCE, $endDate);
        $whtGoodsRule = $this->activeRuleFor(FinanceTaxRule::CATEGORY_WHT_GOODS, $endDate);
        $whtServicesRule = $this->activeRuleFor(FinanceTaxRule::CATEGORY_WHT_SERVICES, $endDate);

        $baseQuery = FinanceJournalLine::query()
            ->join('finance_journal_entries', 'finance_journal_entries.id', '=', 'finance_journal_lines.journal_entry_id')
            ->join('finance_accounts', 'finance_accounts.id', '=', 'finance_journal_lines.account_id')
            ->where('finance_journal_entries.status', 'posted');

        if ($fiscalPeriodId !== null) {
            $baseQuery->where('finance_journal_entries.fiscal_period_id', $fiscalPeriodId);
        } else {
            $baseQuery->whereDate('finance_journal_entries.entry_date', '>=', $startDate)
                ->whereDate('finance_journal_entries.entry_date', '<=', $endDate);
        }

        // Exact GL Revenue (Gross Turnover) & Expenses
        $plAgg = (clone $baseQuery)
            ->select([
                'finance_accounts.type',
                DB::raw('SUM(finance_journal_lines.debit) as total_debit'),
                DB::raw('SUM(finance_journal_lines.credit) as total_credit'),
            ])
            ->whereIn('finance_accounts.type', [AccountType::Revenue->value, AccountType::Expense->value])
            ->groupBy('finance_accounts.type')
            ->get()
            ->keyBy('type');

        $revRow = $plAgg->get(AccountType::Revenue->value);
        $expRow = $plAgg->get(AccountType::Expense->value);

        $grossTurnover = round((float) ($revRow->total_credit ?? 0) - (float) ($revRow->total_debit ?? 0), 2);
        $totalExpenses = round((float) ($expRow->total_debit ?? 0) - (float) ($expRow->total_credit ?? 0), 2);
        $netProfit = round($grossTurnover - $totalExpenses, 2);

        // Exact GL Tax Accounts (VAT, WHT, & Advance CIT) from configured
        // codes plus any user account tagged with a tax system_role
        $taxAgg = $this->accounts->foldTaxAggregates((clone $baseQuery)
            ->select([
                'finance_accounts.code',
                'finance_accounts.system_role',
                DB::raw('SUM(finance_journal_lines.debit) as total_debit'),
                DB::raw('SUM(finance_journal_lines.credit) as total_credit'),
            ])
            ->where(function ($query): void {
                $query->whereIn('finance_accounts.code', $this->accounts->taxSummaryCodes())
                    ->orWhereIn('finance_accounts.system_role', $this->accounts->taxSummaryRoles());
            })
            ->groupBy('finance_accounts.code', 'finance_accounts.system_role')
            ->get());

        $vatOutput = $taxAgg['vat_payable'] ?? null;
        $vatInput = $taxAgg['input_vat'] ?? null;
        $whtPayableRow = $taxAgg['wht_payable'] ?? null;
        $whtReceivableRow = $taxAgg['wht_receivable'] ?? null;
        $advanceCitRow = $taxAgg['advance_income_tax'] ?? null;

        $netOutputVat = round((float) ($vatOutput['total_credit'] ?? 0) - (float) ($vatOutput['total_debit'] ?? 0), 2);
        $netInputVat = round((float) ($vatInput['total_debit'] ?? 0) - (float) ($vatInput['total_credit'] ?? 0), 2);
        $netVatPayable = round($netOutputVat - $netInputVat, 2);
        $vatCashToRemit = max(0.0, $netVatPayable);

        $whtPayable = round((float) ($whtPayableRow['total_credit'] ?? 0) - (float) ($whtPayableRow['total_debit'] ?? 0), 2);
        $whtCashToRemit = max(0.0, $whtPayable);

        $whtReceivable = max(0.0, round((float) ($whtReceivableRow['total_debit'] ?? 0) - (float) ($whtReceivableRow['total_credit'] ?? 0), 2));
        $advanceCitPaid = max(0.0, round((float) ($advanceCitRow['total_debit'] ?? 0) - (float) ($advanceCitRow['total_credit'] ?? 0), 2));

        // Exact Rule-Based CIT vs MAT calculation
        $citRate = $citRule ? round((float) $citRule->rate, 4) : 0.0;
        $matRate = $matRule ? round((float) $matRule->rate, 4) : 0.0;

        $regularCit = round(max(0.0, $netProfit) * ($citRate / 100), 2);
        $minimumAltTax = round(max(0.0, $grossTurnover) * ($matRate / 100), 2);

        $bindingCorporateTax = max($regularCit, $minimumAltTax);
        $bindingBasis = ($matRule !== null && $minimumAltTax > $regularCit) ? 'MAT' : 'CIT';

        $totalTaxCredits = round($whtReceivable + $advanceCitPaid, 2);
        $rawYearEndDiff = round($bindingCorporateTax - $totalTaxCredits, 2);
        $netCitPayable = max(0.0, $rawYearEndDiff);
        $citOverpaymentCredit = $rawYearEndDiff < 0 ? abs($rawYearEndDiff) : 0.0;

        $quarterlyAdvance = $includeQuarterlySchedule
            ? $this->buildQuarterlyAdvanceSchedule($startDate, $endDate, $qtrRule, $advanceCitPaid)
            : null;

        return [
            'window' => ['starts_on' => $startDate, 'ends_on' => $endDate],
            'ledger_totals' => [
                'gross_turnover' => $grossTurnover,
                'total_expenses' => $totalExpenses,
                'net_profit' => $netProfit,
            ],
            'monthly_remittance' => [
                'net_output_vat' => $netOutputVat,
                'net_input_vat' => $netInputVat,
                'net_vat_payable' => $netVatPayable,
                'vat_to_remit' => $vatCashToRemit,
                'vat_credit_carryforward' => $netVatPayable < 0 ? abs($netVatPayable) : 0.0,
                'wht_payable_to_remit' => $whtCashToRemit,
                'total_monthly_remittance' => round($vatCashToRemit + $whtCashToRemit, 2),
            ],
            'corporate_income_tax' => [
                'cit_rate' => $citRate,
                'mat_rate' => $matRate,
                'regular_cit' => $regularCit,
                'minimum_alternative_tax' => $minimumAltTax,
                'binding_tax' => $bindingCorporateTax,
                'binding_basis' => $bindingBasis,
                'wht_receivable_credit' => $whtReceivable,
                'advance_cit_paid' => $advanceCitPaid,
                'net_cit_payable' => $netCitPayable,
                'overpayment_credit' => $citOverpaymentCredit,
            ],
            'quarterly_advance' => $quarterlyAdvance,
            'applied_rules' => [
                'vat' => $this->formatRuleMeta($vatRule),
                'wht_goods' => $this->formatRuleMeta($whtGoodsRule),
                'wht_services' => $this->formatRuleMeta($whtServicesRule),
                'cit' => $this->formatRuleMeta($citRule),
                'mat' => $this->formatRuleMeta($matRule),
                'cit_quarterly_advance' => $this->formatRuleMeta($qtrRule),
            ],
        ];
    }

    /**
     * Build the 4-quarter advance CIT installment schedule (e.g. 25% of prior fiscal year's
     * exact GL CIT/MAT liability per quarter; exempt when prior-year baseline is 0).
     *
     * @return array<string, mixed>
     */
    private function buildQuarterlyAdvanceSchedule(
        string $startDate,
        string $endDate,
        ?FinanceTaxRule $qtrRule,
        float $advanceCitPaid,
    ): array {
        $priorFy = FinanceFiscalYear::query()
            ->whereDate('ends_on', '<', $startDate)
            ->orderByDesc('ends_on')
            ->first();

        if ($priorFy !== null) {
            $priorStart = $priorFy->starts_on->toDateString();
            $priorEnd = $priorFy->ends_on->toDateString();
            $priorName = $priorFy->name;
        } else {
            $priorStart = CarbonImmutable::parse($startDate)->subYear()->toDateString();
            $priorEnd = CarbonImmutable::parse($startDate)->subDay()->toDateString();
            $priorName = "{$priorStart} → {$priorEnd}";
        }

        $priorPos = $this->computeTaxPosition($priorStart, $priorEnd, null, false);
        $ledgerPriorYearTax = round((float) ($priorPos['corporate_income_tax']['binding_tax'] ?? 0), 2);
        $legacyBaselineTax = $priorFy !== null && $priorFy->legacy_final_tax_amount !== null
            ? round((float) $priorFy->legacy_final_tax_amount, 2)
            : 0.0;
        $priorYearTax = max($ledgerPriorYearTax, $legacyBaselineTax);

        $rate = $qtrRule ? round((float) $qtrRule->rate, 4) : 0.0;
        $isExemptFirstYear = $priorYearTax <= 0;
        $quarterlyInstallment = (! $isExemptFirstYear && $rate > 0)
            ? round($priorYearTax * ($rate / 100), 2)
            : 0.0;

        $start = CarbonImmutable::parse($startDate);
        $windowEnd = CarbonImmutable::parse($endDate);
        $quarters = [];
        $remainingPaidPool = $advanceCitPaid;

        for ($q = 1; $q <= 4; $q++) {
            $qStart = $start->addMonthsNoOverflow(($q - 1) * 3);
            if ($qStart->gt($windowEnd)) {
                break;
            }
            $qEnd = $q === 4 ? $windowEnd : $start->addMonthsNoOverflow($q * 3)->subDay();
            if ($qEnd->gt($windowEnd)) {
                $qEnd = $windowEnd;
            }
            $dueOn = $qEnd->addDays(30)->toDateString();

            $allocatedPaid = min($quarterlyInstallment, $remainingPaidPool);
            $remainingPaidPool = round(max(0.0, $remainingPaidPool - $allocatedPaid), 2);
            $balanceDue = round(max(0.0, $quarterlyInstallment - $allocatedPaid), 2);

            $quarters[] = [
                'quarter' => "Q{$q}",
                'starts_on' => $qStart->toDateString(),
                'ends_on' => $qEnd->toDateString(),
                'due_on' => $dueOn,
                'installment_amount' => $quarterlyInstallment,
                'paid_amount' => round($allocatedPaid, 2),
                'balance_due' => $balanceDue,
                'status' => $isExemptFirstYear
                    ? 'exempt'
                    : ($quarterlyInstallment > 0 && $balanceDue <= 0 ? 'paid' : ($allocatedPaid > 0 ? 'partial' : 'pending')),
            ];
        }

        return [
            'prior_fiscal_year_label' => $priorName,
            'prior_year_binding_tax' => $priorYearTax,
            'is_first_year_exempt' => $isExemptFirstYear,
            'rate' => $rate,
            'quarterly_installment' => $quarterlyInstallment,
            'annual_advance_total' => round($quarterlyInstallment * count($quarters), 2),
            'paid_to_date' => $advanceCitPaid,
            'quarters' => $quarters,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function formatRuleMeta(?FinanceTaxRule $rule): ?array
    {
        if ($rule === null) {
            return null;
        }

        return [
            'id' => $rule->id,
            'code' => $rule->code,
            'name' => $rule->name,
            'rate' => (float) $rule->rate,
            'threshold_amount' => $rule->threshold_amount !== null ? (float) $rule->threshold_amount : null,
            'effective_from' => $rule->effective_from->toDateString(),
            'effective_to' => $rule->effective_to?->toDateString(),
            'proclamation_ref' => $rule->proclamation_ref,
        ];
    }

    public function computeForPeriod(FinanceFiscalPeriod $period): array
    {
        return $this->computeTaxPosition(
            $period->starts_on->toDateString(),
            $period->ends_on->toDateString(),
            $period->id,
        );
    }
}
