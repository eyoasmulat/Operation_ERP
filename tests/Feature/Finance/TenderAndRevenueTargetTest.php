<?php

namespace Tests\Feature\Finance;

use App\Authorization\DataScope;
use App\Enums\Finance\BudgetBatchStatus;
use App\Enums\Finance\InvoiceStatus;
use App\Models\FinanceAccount;
use App\Models\FinanceInvoice;
use App\Models\FinanceTaxRate;
use App\Models\Opportunity;
use App\Models\OrganizationalUnit;
use App\Models\PipelineStage;
use App\Models\RevenueTargetBatch;
use App\Services\Finance\FinanceInvoiceService;
use App\Services\Finance\RevenueTargetService;
use Database\Seeders\FinanceFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class TenderAndRevenueTargetTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private OrganizationalUnit $marketingTeam;

    private OrganizationalUnit $tenderDept;

    private PipelineStage $wonStage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->seed(FinanceFoundationSeeder::class);

        $this->marketingTeam = OrganizationalUnit::query()->create([
            'name' => 'Enterprise Sales Team',
            'code' => 'SALES-ENT',
            'type' => 'team',
            'is_active' => true,
        ]);

        $this->tenderDept = OrganizationalUnit::query()->create([
            'name' => 'Tender Department',
            'code' => 'TENDER',
            'type' => 'department',
            'is_active' => true,
        ]);

        $this->wonStage = PipelineStage::query()->create([
            'name' => 'Closed Won',
            'slug' => 'closed_won',
            'sort_order' => 5,
            'win_probability' => 100,
            'is_won' => true,
            'is_active' => true,
        ]);
    }

    public function test_register_won_tender_creates_opportunity_and_unified_finance_invoice_with_vat_and_payment(): void
    {
        $user = $this->userWithPermissions([
            'finance_tenders.view',
            'finance_tenders.create',
            'finance_invoices.view',
            'finance_invoices.create',
            'finance_invoices.send',
            'finance_payments.create',
        ], DataScope::All);

        $revenueAccount = FinanceAccount::query()->where('type', 'revenue')->where('is_active', true)->firstOrFail();
        $bankAccount = FinanceAccount::query()->where('code', '1000')->firstOrFail();

        $vat = FinanceTaxRate::query()->firstOrCreate(
            ['code' => 'VAT15'],
            ['name' => 'VAT 15%', 'rate' => 15, 'is_active' => true],
        );

        $this->actingAs($user)
            ->post('/finance/tenders', [
                'title' => 'National Cloud ERP Rollout',
                'tender_reference' => 'NCB/2026/099',
                'new_organization_name' => 'Ministry of Innovation',
                'organizational_unit_id' => $this->tenderDept->id,
                'award_date' => '2026-11-15',
                'currency' => 'ETB',
                'contract_value' => 1000000,
                'create_invoice' => true,
                'send_invoice' => true,
                'revenue_account_id' => $revenueAccount->id,
                'tax_rate_id' => $vat->id,
                'issue_date' => '2026-11-15',
                'due_date' => '2026-12-15',
            ])
            ->assertRedirect();

        $opp = Opportunity::query()->where('tender_reference', 'NCB/2026/099')->firstOrFail();
        $this->assertSame('tender', $opp->deal_type);
        $this->assertSame('won', $opp->opportunity_status);
        $this->assertSame($this->tenderDept->id, $opp->organizational_unit_id);
        $this->assertSame(1000000.0, (float) $opp->estimated_amount);

        $invoice = FinanceInvoice::query()->where('opportunity_id', $opp->id)->firstOrFail();
        $this->assertSame(InvoiceStatus::Sent, $invoice->status);
        $this->assertSame(1000000.0, (float) $invoice->subtotal);
        $this->assertSame(150000.0, (float) $invoice->tax_total);
        $this->assertSame(1150000.0, (float) $invoice->total);
        $this->assertNotNull($invoice->journal_entry_id);

        // Record partial payment through standard FinanceInvoiceService
        app(FinanceInvoiceService::class)->recordPayment($invoice, [
            'payment_date' => '2026-11-20',
            'amount' => 500000,
            'payment_method' => 'bank_transfer',
            'deposit_account_id' => $bankAccount->id,
            'reference' => 'TRX-TENDER-01',
        ], $user);

        $invoice->refresh();
        $this->assertSame(500000.0, (float) $invoice->amount_paid);
        $this->assertSame(650000.0, (float) $invoice->balance_due);
    }

    public function test_dynamic_revenue_target_lifecycle_immutability_and_scorecard_accuracy(): void
    {
        $user = $this->userWithPermissions([
            'finance_tenders.view',
            'finance_tenders.create',
            'finance_settings.view',
            'finance_settings.manage',
            'finance_invoices.create',
            'finance_invoices.send',
            'finance_payments.create',
        ], DataScope::All);

        $revenueAccount = FinanceAccount::query()->where('type', 'revenue')->where('is_active', true)->firstOrFail();
        $bankAccount = FinanceAccount::query()->where('code', '1000')->firstOrFail();

        // 1. Register a Won Tender (500,000 ETB) for Tender Dept with full payment collected
        $this->actingAs($user)->post('/finance/tenders', [
            'title' => 'Water Utility SCADA Tender',
            'tender_reference' => 'ICB/2026/012',
            'new_organization_name' => 'Addis Water Authority',
            'organizational_unit_id' => $this->tenderDept->id,
            'award_date' => '2026-11-10',
            'currency' => 'ETB',
            'contract_value' => 500000,
            'create_invoice' => true,
            'send_invoice' => true,
            'revenue_account_id' => $revenueAccount->id,
            'issue_date' => '2026-11-10',
            'due_date' => '2026-12-10',
        ])->assertRedirect();

        $tenderOpp = Opportunity::query()->where('tender_reference', 'ICB/2026/012')->firstOrFail();
        $tenderInvoice = FinanceInvoice::query()->where('opportunity_id', $tenderOpp->id)->firstOrFail();
        app(FinanceInvoiceService::class)->recordPayment($tenderInvoice, [
            'payment_date' => '2026-11-18',
            'amount' => 300000,
            'payment_method' => 'bank_transfer',
            'deposit_account_id' => $bankAccount->id,
        ], $user);

        // 2. Create a Won Commercial Deal (250,000 ETB) for Enterprise Sales Team
        Opportunity::query()->create([
            'number' => 'OPP-COMM-001',
            'name' => 'Private Bank CRM License',
            'pipeline_stage_id' => $this->wonStage->id,
            'opportunity_status' => 'won',
            'deal_type' => 'commercial',
            'estimated_amount' => 250000,
            'probability' => 100,
            'currency' => 'ETB',
            'actual_close_date' => '2026-11-12',
            'won_at' => '2026-11-12 10:00:00',
            'owner_id' => $user->id,
            'organizational_unit_id' => $this->marketingTeam->id,
        ]);

        // 3. Create Quarterly (3-month) Team Revenue Target Batch as Draft
        $this->actingAs($user)
            ->post('/finance/revenue-targets', [
                'name' => 'Q4 2026 Team Revenue Targets',
                'duration_months' => 3,
                'starts_on' => '2026-10-01',
                'currency' => 'ETB',
                'allocations' => [
                    [
                        'organizational_unit_id' => $this->marketingTeam->id,
                        'deal_type' => 'commercial',
                        'target_amount' => 500000,
                    ],
                    [
                        'organizational_unit_id' => $this->tenderDept->id,
                        'deal_type' => 'tender',
                        'target_amount' => 1000000,
                    ],
                ],
            ])
            ->assertRedirect();

        $batch = RevenueTargetBatch::query()->where('name', 'Q4 2026 Team Revenue Targets')->firstOrFail();
        $this->assertSame(BudgetBatchStatus::Draft, $batch->status);
        $this->assertSame('2026-12-31', $batch->ends_on->toDateString());
        $this->assertSame(1500000.0, (float) $batch->total_target);

        // 4. Verify live scorecard numbers
        $scorecard = app(RevenueTargetService::class)->scorecard($batch);
        $this->assertSame(1500000.0, $scorecard['totals']['target_amount']);
        $this->assertSame(750000.0, $scorecard['totals']['won_revenue']);
        $this->assertSame(50.0, $scorecard['totals']['achievement_pct']);
        $this->assertSame(500000.0, $scorecard['totals']['invoiced_amount']);
        $this->assertSame(300000.0, $scorecard['totals']['collected_amount']);

        // 5. Post & Lock batch -> editing or deleting must be rejected!
        $this->actingAs($user)
            ->post("/finance/revenue-targets/{$batch->id}/post")
            ->assertRedirect();

        $batch->refresh();
        $this->assertSame(BudgetBatchStatus::Posted, $batch->status);

        $this->actingAs($user)
            ->get("/finance/revenue-targets/{$batch->id}/edit")
            ->assertForbidden();

        $this->actingAs($user)
            ->delete("/finance/revenue-targets/{$batch->id}")
            ->assertSessionHasErrors('target');
    }

    public function test_cash_and_bank_scope_excludes_non_cash_assets_and_includes_custom_bank_accounts(): void
    {
        $officeEquipment = FinanceAccount::query()->create([
            'code' => '1200',
            'name' => 'Office Equipment',
            'type' => 'asset',
            'normal_balance' => 'debit',
            'currency' => 'ETB',
            'is_system' => false,
            'is_cash_account' => false,
            'is_active' => true,
        ]);

        $cbeBank = FinanceAccount::query()->create([
            'code' => '1010',
            'name' => 'CBE Operating Bank',
            'type' => 'asset',
            'normal_balance' => 'debit',
            'currency' => 'ETB',
            'is_system' => false,
            'is_cash_account' => true,
            'is_active' => true,
        ]);

        $cashCodes = FinanceAccount::query()->active()->cashAndBank()->pluck('code')->all();

        $this->assertContains('1000', $cashCodes);
        $this->assertContains($cbeBank->code, $cashCodes);
        $this->assertNotContains('1100', $cashCodes);
        $this->assertNotContains('1150', $cashCodes);
        $this->assertNotContains('1160', $cashCodes);
        $this->assertNotContains($officeEquipment->code, $cashCodes);
    }
}
