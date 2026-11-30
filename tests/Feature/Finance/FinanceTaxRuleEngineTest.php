<?php

namespace Tests\Feature\Finance;

use App\Authorization\DataScope;
use App\Models\FinanceAccount;
use App\Models\FinanceTaxRule;
use App\Services\Finance\FinanceJournalService;
use App\Services\Finance\FinanceTaxRuleService;
use Database\Seeders\FinanceFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FinanceTaxRuleEngineTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->seed(FinanceFoundationSeeder::class);
    }

    public function test_effective_dated_wht_rules_and_dynamic_law_changes(): void
    {
        $service = app(FinanceTaxRuleService::class);

        // Current Ethiopia 2025/2026 rules (Proclamation 1395/2025):
        // Goods: 3% >= 20,000; Services: 3% >= 10,000; No TIN: 30%
        $goodsBelow = $service->computeWithholding('goods', 19999.99, true, '2026-11-15');
        $this->assertFalse($goodsBelow['applicable']);
        $this->assertSame(0.0, $goodsBelow['amount']);

        $goodsAbove = $service->computeWithholding('goods', 50000.00, true, '2026-11-15');
        $this->assertTrue($goodsAbove['applicable']);
        $this->assertSame(3.0, $goodsAbove['rate']);
        $this->assertSame(1500.0, $goodsAbove['amount']);

        $servicesAbove = $service->computeWithholding('services', 10000.00, true, '2026-11-15');
        $this->assertTrue($servicesAbove['applicable']);
        $this->assertSame(300.0, $servicesAbove['amount']);

        $noTin = $service->computeWithholding('services', 5000.00, false, '2026-11-15');
        $this->assertTrue($noTin['applicable']);
        $this->assertSame(30.0, $noTin['rate']);
        $this->assertSame(1500.0, $noTin['amount']);

        // Dynamically add a new future amendment without changing any code
        $admin = $this->userWithPermissions(['finance_settings.view', 'finance_settings.manage'], DataScope::All);
        $this->actingAs($admin)->post('/finance/tax-rules', [
            'code' => 'ET-WHT-SERVICES-2027',
            'name' => 'WHT Services 2027 Amendment (4%)',
            'tax_category' => FinanceTaxRule::CATEGORY_WHT_SERVICES,
            'calculation_basis' => 'transaction_subtotal',
            'rate' => 4,
            'threshold_amount' => 15000,
            'effective_from' => '2027-01-01',
            'proclamation_ref' => 'Future Amendment 2027',
            'is_active' => true,
        ])->assertRedirect();

        // 2026 still uses 3% / 10,000; 2027 automatically switches to 4% / 15,000
        $this->assertSame(3.0, $service->computeWithholding('services', 20000.00, true, '2026-12-31')['rate']);
        $future = $service->computeWithholding('services', 20000.00, true, '2027-02-01');
        $this->assertSame(4.0, $future['rate']);
        $this->assertSame(800.0, $future['amount']);
    }

    public function test_exact_gl_backed_tax_position_computes_vat_wht_and_cit_vs_mat(): void
    {
        $user = $this->userWithPermissions(['finance_settings.view'], DataScope::All);
        $journals = app(FinanceJournalService::class);

        $cash = FinanceAccount::query()->where('code', '1000')->firstOrFail();
        $rev = FinanceAccount::query()->where('code', '4000')->firstOrFail();
        $exp = FinanceAccount::query()->where('code', '5000')->firstOrFail();
        $vatOut = FinanceAccount::query()->where('code', '2100')->firstOrFail();
        $vatIn = FinanceAccount::query()->where('code', '1160')->firstOrFail();
        $whtPay = FinanceAccount::query()->where('code', '2150')->firstOrFail();
        $whtRec = FinanceAccount::query()->where('code', '1150')->firstOrFail();

        // Sales: 1,000,000 Revenue + 150,000 Output VAT; Customer withheld 10,000 WHT Receivable
        $journals->post(
            entryDate: '2026-11-10',
            description: 'Posted sales revenue with VAT and WHT credit',
            lines: [
                ['account_id' => $cash->id, 'debit' => 1140000, 'credit' => 0],
                ['account_id' => $whtRec->id, 'debit' => 10000, 'credit' => 0],
                ['account_id' => $rev->id, 'debit' => 0, 'credit' => 1000000],
                ['account_id' => $vatOut->id, 'debit' => 0, 'credit' => 150000],
            ],
            actor: $user,
        );

        // Expenses: 950,000 Expense + 60,000 Input VAT; We withheld 12,000 WHT Payable
        $journals->post(
            entryDate: '2026-11-15',
            description: 'Posted supplier costs with Input VAT and WHT payable',
            lines: [
                ['account_id' => $exp->id, 'debit' => 950000, 'credit' => 0],
                ['account_id' => $vatIn->id, 'debit' => 60000, 'credit' => 0],
                ['account_id' => $whtPay->id, 'debit' => 0, 'credit' => 12000],
                ['account_id' => $cash->id, 'debit' => 0, 'credit' => 998000],
            ],
            actor: $user,
        );

        $pos = app(FinanceTaxRuleService::class)->computeTaxPosition('2026-11-01', '2026-11-30');

        // Monthly VAT & WHT Remittance
        $this->assertSame(150000.0, $pos['monthly_remittance']['net_output_vat']);
        $this->assertSame(60000.0, $pos['monthly_remittance']['net_input_vat']);
        $this->assertSame(90000.0, $pos['monthly_remittance']['vat_to_remit']);
        $this->assertSame(12000.0, $pos['monthly_remittance']['wht_payable_to_remit']);
        $this->assertSame(102000.0, $pos['monthly_remittance']['total_monthly_remittance']);

        // Exact CIT (30% of 50,000 profit = 15,000) vs MAT (2.5% of 1,000,000 turnover = 25,000)
        // MAT binds at 25,000; minus 10,000 WHT Receivable credit = 15,000 Net Corporate Tax Payable
        $this->assertSame(1000000.0, $pos['ledger_totals']['gross_turnover']);
        $this->assertSame(50000.0, $pos['ledger_totals']['net_profit']);
        $this->assertSame(15000.0, $pos['corporate_income_tax']['regular_cit']);
        $this->assertSame(25000.0, $pos['corporate_income_tax']['minimum_alternative_tax']);
        $this->assertSame('MAT', $pos['corporate_income_tax']['binding_basis']);
        $this->assertSame(25000.0, $pos['corporate_income_tax']['binding_tax']);
        $this->assertSame(10000.0, $pos['corporate_income_tax']['wht_receivable_credit']);
        $this->assertSame(15000.0, $pos['corporate_income_tax']['net_cit_payable']);

        $this->actingAs($user)->get('/finance/tax-rules')->assertOk();
    }

    public function test_quarterly_advance_cit_first_year_exemption_and_prior_year_25_percent_schedule(): void
    {
        $user = $this->userWithPermissions(['finance_settings.view'], DataScope::All);
        $journals = app(FinanceJournalService::class);

        $cash = FinanceAccount::query()->where('code', '1000')->firstOrFail();
        $rev = FinanceAccount::query()->where('code', '4000')->firstOrFail();
        $advCit = FinanceAccount::query()->where('code', '1170')->firstOrFail();

        // 1. First year (prior year FY 2018 EC has 0 revenue/profit) -> Exempt from quarterly advance!
        $firstYearPos = app(FinanceTaxRuleService::class)->computeTaxPosition('2026-07-08', '2027-07-07');
        $this->assertTrue($firstYearPos['quarterly_advance']['is_first_year_exempt']);
        $this->assertSame(0.0, $firstYearPos['quarterly_advance']['quarterly_installment']);

        // 2. Post prior-year profit in FY 2018 EC (2025-07-08 -> 2026-07-07):
        // 1,000,000 revenue -> 30% CIT = 300,000 -> FY 2019 EC quarterly advance = 25% = 75,000/quarter
        $journals->post(
            entryDate: '2026-01-15',
            description: 'Prior year revenue',
            lines: [
                ['account_id' => $cash->id, 'debit' => 1000000, 'credit' => 0],
                ['account_id' => $rev->id, 'debit' => 0, 'credit' => 1000000],
            ],
            actor: $user,
        );

        // Post current-year revenue (2,000,000 -> 600,000 CIT) + Q1 & Q2 advance payments (150,000 to GL 1170)
        $journals->post(
            entryDate: '2026-09-20',
            description: 'Current year revenue',
            lines: [
                ['account_id' => $cash->id, 'debit' => 2000000, 'credit' => 0],
                ['account_id' => $rev->id, 'debit' => 0, 'credit' => 2000000],
            ],
            actor: $user,
        );
        $journals->post(
            entryDate: '2026-10-25',
            description: 'Q1 & Q2 Advance CIT Paid',
            lines: [
                ['account_id' => $advCit->id, 'debit' => 150000, 'credit' => 0],
                ['account_id' => $cash->id, 'debit' => 0, 'credit' => 150000],
            ],
            actor: $user,
        );

        $yearTwoPos = app(FinanceTaxRuleService::class)->computeTaxPosition('2026-07-08', '2027-07-07');
        $this->assertFalse($yearTwoPos['quarterly_advance']['is_first_year_exempt']);
        $this->assertSame(300000.0, $yearTwoPos['quarterly_advance']['prior_year_binding_tax']);
        $this->assertSame(75000.0, $yearTwoPos['quarterly_advance']['quarterly_installment']);
        $this->assertSame('paid', $yearTwoPos['quarterly_advance']['quarters'][0]['status']);
        $this->assertSame('paid', $yearTwoPos['quarterly_advance']['quarters'][1]['status']);
        $this->assertSame('pending', $yearTwoPos['quarterly_advance']['quarters'][2]['status']);

        // Final net CIT = 600,000 binding CIT - 150,000 advance CIT paid = 450,000
        $this->assertSame(150000.0, $yearTwoPos['corporate_income_tax']['advance_cit_paid']);
        $this->assertSame(450000.0, $yearTwoPos['corporate_income_tax']['net_cit_payable']);
    }
}
