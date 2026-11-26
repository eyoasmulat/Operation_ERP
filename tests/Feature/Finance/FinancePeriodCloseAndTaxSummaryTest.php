<?php

namespace Tests\Feature\Finance;

use App\Enums\Finance\BillStatus;
use App\Enums\Finance\ExpenseStatus;
use App\Enums\Finance\FiscalPeriodStatus;
use App\Enums\Finance\InvoiceStatus;
use App\Models\Customer;
use App\Models\FinanceAccount;
use App\Models\FinanceBankAccount;
use App\Models\FinanceBankReconciliation;
use App\Models\FinanceBill;
use App\Models\FinanceExpense;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceInvoice;
use App\Models\FinanceTaxRate;
use App\Models\FinanceVendor;
use App\Models\User;
use App\Services\Finance\FinanceBillService;
use App\Services\Finance\FinanceInvoiceService;
use Database\Seeders\FinanceFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FinancePeriodCloseAndTaxSummaryTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->seed(FinanceFoundationSeeder::class);
    }

    private function financeUser(): User
    {
        return $this->userWithPermissions([
            'finance_settings.view',
            'finance_settings.manage',
        ]);
    }

    private function createPeriod(string $name, string $startsOn, string $endsOn, FiscalPeriodStatus $status = FiscalPeriodStatus::Open): FinanceFiscalPeriod
    {
        return FinanceFiscalPeriod::query()->create([
            'name' => $name,
            'fiscal_year' => (int) substr($startsOn, 0, 4),
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'status' => $status->value,
        ]);
    }

    public function test_close_review_detects_drafts_pending_expenses_and_bank_reconciliation_status(): void
    {
        $user = $this->financeUser();
        // Close any seeded earlier periods so our test period is the earliest open period
        FinanceFiscalPeriod::query()->update(['status' => FiscalPeriodStatus::Closed->value]);

        $period = $this->createPeriod('Jan 2025', '2025-01-01', '2025-01-31');

        $customer = Customer::factory()->create(['owner_id' => $user->id]);
        $vendor = FinanceVendor::query()->create([
            'vendor_number' => 'VND-001',
            'name' => 'Addis Office Supplies',
            'currency' => 'ETB',
            'is_active' => true,
        ]);

        // 1. Draft invoice dated inside the period
        $draftInvoice = FinanceInvoice::query()->create([
            'invoice_number' => 'INV-DRAFT-001',
            'customer_id' => $customer->id,
            'issue_date' => '2025-01-15',
            'due_date' => '2025-01-30',
            'status' => InvoiceStatus::Draft->value,
            'currency' => 'ETB',
            'subtotal' => 1000.00,
            'tax_total' => 150.00,
            'total' => 1150.00,
            'amount_paid' => 0.00,
            'balance_due' => 1150.00,
            'created_by' => $user->id,
        ]);

        // 2. Draft bill dated inside the period
        $draftBill = FinanceBill::query()->create([
            'bill_number' => 'BILL-DRAFT-001',
            'vendor_id' => $vendor->id,
            'bill_date' => '2025-01-18',
            'due_date' => '2025-02-18',
            'status' => BillStatus::Draft->value,
            'currency' => 'ETB',
            'subtotal' => 500.00,
            'tax_total' => 75.00,
            'total' => 575.00,
            'amount_paid' => 0.00,
            'balance_due' => 575.00,
            'created_by' => $user->id,
        ]);

        // 3. Pending (submitted) expense dated inside the period
        $expenseAccount = FinanceAccount::query()->where('code', '5000')->firstOrFail();
        $pendingExpense = FinanceExpense::query()->create([
            'expense_number' => 'EXP-PEND-001',
            'submitted_by_user_id' => $user->id,
            'expense_account_id' => $expenseAccount->id,
            'title' => 'Fuel & Transport',
            'expense_date' => '2025-01-20',
            'amount' => 450.00,
            'currency' => 'ETB',
            'status' => ExpenseStatus::Submitted->value,
        ]);

        // 4. Two active bank accounts: one reconciled through period end, one NOT reconciled
        $bankGl = FinanceAccount::query()->where('code', '1000')->firstOrFail();
        $reconciledBank = FinanceBankAccount::query()->create([
            'account_code' => 'BNK-01',
            'name' => 'CBE Operating',
            'bank_name' => 'Commercial Bank of Ethiopia',
            'account_number' => '1000123456',
            'gl_account_id' => $bankGl->id,
            'currency' => 'ETB',
            'opening_balance' => 0,
            'is_active' => true,
            'created_by' => $user->id,
        ]);
        $unreconciledBank = FinanceBankAccount::query()->create([
            'account_code' => 'BNK-02',
            'name' => 'Awash Payroll',
            'bank_name' => 'Awash Bank',
            'account_number' => '2000654321',
            'gl_account_id' => $bankGl->id,
            'currency' => 'ETB',
            'opening_balance' => 0,
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        FinanceBankReconciliation::query()->create([
            'reconciliation_number' => 'REC-2025-01',
            'bank_account_id' => $reconciledBank->id,
            'statement_date' => '2025-01-31',
            'statement_ending_balance' => 10000.00,
            'book_balance' => 10000.00,
            'cleared_balance' => 10000.00,
            'difference' => 0.00,
            'status' => FinanceBankReconciliation::STATUS_COMPLETED,
            'completed_at' => now(),
            'completed_by' => $user->id,
            'created_by' => $user->id,
        ]);

        $response = $this->actingAs($user)
            ->getJson(route('finance.fiscal-periods.close-review', $period))
            ->assertOk();

        $response
            ->assertJsonPath('can_close', true)
            ->assertJsonPath('blocking_reason', null)
            ->assertJsonPath('warnings_count', 4) // 1 draft inv + 1 draft bill + 1 pending exp + 1 unreconciled bank
            ->assertJsonPath('draft_invoices.count', 1)
            ->assertJsonPath('draft_invoices.items.0.number', $draftInvoice->invoice_number)
            ->assertJsonPath('draft_bills.count', 1)
            ->assertJsonPath('draft_bills.items.0.number', $draftBill->bill_number)
            ->assertJsonPath('pending_expenses.count', 1)
            ->assertJsonPath('pending_expenses.items.0.number', $pendingExpense->expense_number)
            ->assertJsonPath('bank_reconciliations.total_accounts', 2)
            ->assertJsonPath('bank_reconciliations.reconciled_count', 1)
            ->assertJsonPath('bank_reconciliations.unreconciled_count', 1);
    }

    public function test_close_review_blocks_future_periods_and_out_of_order_closing(): void
    {
        $user = $this->financeUser();
        FinanceFiscalPeriod::query()->update(['status' => FiscalPeriodStatus::Closed->value]);

        $earlierOpen = $this->createPeriod('Jan 2025', '2025-01-01', '2025-01-31');
        $laterPeriod = $this->createPeriod('Feb 2025', '2025-02-01', '2025-02-28');
        $futurePeriod = $this->createPeriod(
            'Future Month',
            now()->addMonth()->startOfMonth()->toDateString(),
            now()->addMonth()->endOfMonth()->toDateString(),
        );

        // Out-of-order: earlier period is still open
        $this->actingAs($user)
            ->getJson(route('finance.fiscal-periods.close-review', $laterPeriod))
            ->assertOk()
            ->assertJsonPath('can_close', false)
            ->assertJsonPath('blocking_reason', 'Close earlier open fiscal periods before closing this period.');

        // Future period: ends_on > today
        $this->actingAs($user)
            ->getJson(route('finance.fiscal-periods.close-review', $futurePeriod))
            ->assertOk()
            ->assertJsonPath('can_close', false)
            ->assertJsonFragment(['can_close' => false]);

        $this->assertStringContainsString(
            'before its end date',
            (string) $this->actingAs($user)
                ->getJson(route('finance.fiscal-periods.close-review', $futurePeriod))
                ->json('blocking_reason'),
        );

        // Earliest open past period IS allowed to close
        $this->actingAs($user)
            ->getJson(route('finance.fiscal-periods.close-review', $earlierOpen))
            ->assertOk()
            ->assertJsonPath('can_close', true);
    }

    public function test_tax_summary_calculates_vat_credit_notes_and_withholding_tax_schedules(): void
    {
        $user = $this->financeUser();
        FinanceFiscalPeriod::query()->update(['status' => FiscalPeriodStatus::Closed->value]);

        $period = $this->createPeriod('Mar 2025', '2025-03-01', '2025-03-31');

        $customer = Customer::factory()->create(['owner_id' => $user->id]);
        $vendor = FinanceVendor::query()->create([
            'vendor_number' => 'VND-TAX-01',
            'name' => 'Ethio Cloud Services',
            'currency' => 'ETB',
            'is_active' => true,
        ]);

        $vatRate = FinanceTaxRate::query()->where('is_default', true)->firstOrFail();
        $bankAccount = FinanceAccount::query()->where('code', '1000')->firstOrFail();
        $revenueAccount = FinanceAccount::query()->where('code', '4000')->firstOrFail();
        $expenseAccount = FinanceAccount::query()->where('code', '5000')->firstOrFail();

        /** @var FinanceInvoiceService $invoiceService */
        $invoiceService = app(FinanceInvoiceService::class);
        /** @var FinanceBillService $billService */
        $billService = app(FinanceBillService::class);

        // 1. Post Customer Invoice: Subtotal 10,000 + 15% VAT (1,500) = 11,500
        $invoice = $invoiceService->createDraft([
            'customer_id' => $customer->id,
            'issue_date' => '2025-03-05',
            'due_date' => '2025-03-20',
            'currency' => 'ETB',
            'items' => [
                [
                    'description' => 'ERP Consulting',
                    'quantity' => 1,
                    'unit_price' => 10000.00,
                    'revenue_account_id' => $revenueAccount->id,
                    'tax_rate_id' => $vatRate->id,
                ],
            ],
        ], $user);
        $invoice = $invoiceService->send($invoice, $user);

        // 2. Issue Credit Note against the invoice: Subtotal 2,000 + 15% VAT (300) = 2,300
        $invoiceService->issueCreditNote($invoice, [
            'issue_date' => '2025-03-10',
            'subtotal' => 2000.00,
            'tax_total' => 300.00,
            'reason' => 'Scope reduction',
            'revenue_account_id' => $revenueAccount->id,
        ], $user);

        // 3. Record Customer Payment with 2% WHT Receivable (200 ETB withheld by customer)
        $invoiceService->recordPayment($invoice->fresh(), [
            'payment_date' => '2025-03-15',
            'amount' => 5000.00,
            'withholding_amount' => 200.00,
            'payment_method' => 'bank_transfer',
            'deposit_account_id' => $bankAccount->id,
            'withholding_reference' => 'WHT-CUST-99',
        ], $user);

        // 4. Post Vendor Bill: Subtotal 4,000 + 15% Input VAT (600) = 4,600
        $bill = $billService->createDraft([
            'vendor_id' => $vendor->id,
            'bill_date' => '2025-03-12',
            'due_date' => '2025-03-27',
            'currency' => 'ETB',
            'items' => [
                [
                    'description' => 'Server Hosting',
                    'quantity' => 1,
                    'unit_price' => 4000.00,
                    'expense_account_id' => $expenseAccount->id,
                    'tax_rate_id' => $vatRate->id,
                ],
            ],
        ], $user);
        $bill = $billService->post($bill, $user);

        // 5. Pay Vendor Bill with 2% WHT Payable (80 ETB withheld from vendor)
        $billService->recordPayment($bill->fresh(), [
            'payment_date' => '2025-03-20',
            'amount' => 4520.00,
            'withholding_amount' => 80.00,
            'payment_method' => 'bank_transfer',
            'payment_account_id' => $bankAccount->id,
            'reference' => 'BPAY-001',
            'withholding_reference' => 'WHT-VND-42',
        ], $user);

        $response = $this->actingAs($user)
            ->getJson(route('finance.fiscal-periods.tax-summary', $period))
            ->assertOk();

        // Output VAT: 1,500 - 300 (CN) = 1,200; Input VAT: 600; Net VAT Payable: 600
        // Taxable Sales Base: 10,000 - 2,000 = 8,000; Taxable Purchases Base: 4,000
        // WHT Payable: 80; WHT Receivable: 200
        $response
            ->assertJsonPath('vat.taxable_sales_subtotal', 8000)
            ->assertJsonPath('vat.gross_output_vat', 1500)
            ->assertJsonPath('vat.credit_note_vat_adjustments', 300)
            ->assertJsonPath('vat.net_output_vat', 1200)
            ->assertJsonPath('vat.taxable_purchases_subtotal', 4000)
            ->assertJsonPath('vat.net_input_vat', 600)
            ->assertJsonPath('vat.net_vat_payable', 600)
            ->assertJsonPath('wht.wht_payable', 80)
            ->assertJsonPath('wht.wht_receivable', 200)
            ->assertJsonCount(1, 'wht.vendor_payments')
            ->assertJsonPath('wht.vendor_payments.0.vendor_name', 'Ethio Cloud Services')
            ->assertJsonPath('wht.vendor_payments.0.wht_amount', 80)
            ->assertJsonPath('wht.vendor_payments.0.withholding_reference', 'WHT-VND-42')
            ->assertJsonCount(1, 'wht.customer_payments')
            ->assertJsonPath('wht.customer_payments.0.wht_amount', 200)
            ->assertJsonPath('wht.customer_payments.0.withholding_reference', 'WHT-CUST-99');

        $this->assertNotEmpty($response->json('period.starts_on_ec'));
        $this->assertNotEmpty($response->json('period.ends_on_ec'));
    }

    public function test_closed_period_blocks_creating_and_editing_invoices_and_bills_on_closed_dates(): void
    {
        $user = $this->userWithPermissions([
            'finance_invoices.view',
            'finance_invoices.create',
            'finance_invoices.update',
            'finance_payables.view',
            'finance_payables.create',
            'finance_payables.update',
        ]);

        $this->createPeriod('Closed Jan 2025', '2025-01-01', '2025-01-31', FiscalPeriodStatus::Closed);
        $this->createPeriod('Open Feb 2025', '2025-02-01', '2025-02-28', FiscalPeriodStatus::Open);

        $customer = Customer::factory()->create(['owner_id' => $user->id]);
        $vendor = FinanceVendor::query()->create([
            'vendor_number' => 'VND-LOCK-01',
            'name' => 'Locked Period Vendor',
            'currency' => 'ETB',
            'is_active' => true,
        ]);

        // Creating an invoice dated inside the closed period fails validation on issue_date
        $this->actingAs($user)
            ->post(route('finance.invoices.store'), [
                'customer_id' => $customer->id,
                'issue_date' => '2025-01-15',
                'due_date' => '2025-01-30',
                'currency' => 'ETB',
                'items' => [
                    ['description' => 'Service', 'quantity' => 1, 'unit_price' => 1000],
                ],
            ])
            ->assertSessionHasErrors('issue_date');

        // Creating an invoice dated in an open period succeeds, then editing it into the closed period fails
        $this->actingAs($user)
            ->post(route('finance.invoices.store'), [
                'customer_id' => $customer->id,
                'issue_date' => '2025-02-10',
                'due_date' => '2025-02-25',
                'currency' => 'ETB',
                'items' => [
                    ['description' => 'Service', 'quantity' => 1, 'unit_price' => 1000],
                ],
            ])
            ->assertSessionHasNoErrors();

        $invoice = FinanceInvoice::query()->latest('id')->firstOrFail();

        $this->actingAs($user)
            ->put(route('finance.invoices.update', $invoice), [
                'customer_id' => $customer->id,
                'issue_date' => '2025-01-20',
                'due_date' => '2025-02-25',
                'currency' => 'ETB',
                'items' => [
                    ['description' => 'Service', 'quantity' => 1, 'unit_price' => 1000],
                ],
            ])
            ->assertSessionHasErrors('issue_date');

        // Creating a vendor bill dated inside the closed period fails validation on bill_date
        $this->actingAs($user)
            ->post(route('finance.bills.store'), [
                'vendor_id' => $vendor->id,
                'bill_date' => '2025-01-12',
                'due_date' => '2025-01-27',
                'currency' => 'ETB',
                'items' => [
                    ['description' => 'Hosting', 'quantity' => 1, 'unit_price' => 500],
                ],
            ])
            ->assertSessionHasErrors('bill_date');
    }
}
