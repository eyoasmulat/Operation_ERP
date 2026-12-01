<?php

namespace Tests\Feature\Finance;

use App\Enums\Finance\InvoiceStatus;
use App\Models\Customer;
use App\Models\FinanceAccount;
use App\Models\FinanceExpenseCategory;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceInvoice;
use App\Models\FinanceJournalEntry;
use App\Models\FinanceTaxRate;
use App\Models\Organization;
use App\Services\Finance\FinanceExpenseService;
use App\Services\Finance\FinanceInvoiceService;
use App\Services\Finance\FinanceReportService;
use Database\Seeders\FinanceFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FinanceGeneralLedgerAndReportsTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->seed(FinanceFoundationSeeder::class);
    }

    public function test_trial_balance_and_general_ledger_reflect_invoices_payments_and_expenses(): void
    {
        $user = $this->userWithPermissions([
            'finance_accounts.view',
            'finance_invoices.view',
            'finance_invoices.create',
            'finance_invoices.send',
            'finance_invoices.record_payment',
            'finance_expenses.view',
            'finance_expenses.create',
            'finance_expenses.approve',
            'finance_expenses.pay',
        ]);

        $org = Organization::factory()->create(['name' => 'Abyssinia Trading PLC']);
        $customer = Customer::factory()->create([
            'organization_id' => $org->id,
            'contact_id' => null,
        ]);

        $vat = FinanceTaxRate::query()->where('code', 'VAT15')->firstOrFail();
        $cashAccount = FinanceAccount::query()->where('code', '1000')->firstOrFail();

        /** @var FinanceInvoiceService $invoiceService */
        $invoiceService = app(FinanceInvoiceService::class);
        $invoice = $invoiceService->createDraft([
            'customer_id' => $customer->id,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(15)->toDateString(),
            'currency' => 'ETB',
            'items' => [
                [
                    'description' => 'ERP Consulting',
                    'quantity' => 1,
                    'unit_price' => 1000.00,
                    'tax_rate_id' => $vat->id,
                ],
            ],
        ], $user);

        // Issue invoice: DR 1100 AR 1150, CR 4000 Revenue 1000, CR 2100 VAT 150
        $invoiceService->send($invoice, $user);

        // Record partial payment of 400: DR 1000 Cash 400, CR 1100 AR 400
        $invoiceService->recordPayment($invoice->fresh(), [
            'payment_date' => now()->toDateString(),
            'amount' => 400.00,
            'payment_method' => 'bank_transfer',
            'reference' => 'FT-2026-001',
            'deposit_account_id' => $cashAccount->id,
        ], $user);

        // Submit, approve, and reimburse an expense of 200
        $travelCategory = FinanceExpenseCategory::query()->where('code', 'TRAVEL')->firstOrFail();
        /** @var FinanceExpenseService $expenseService */
        $expenseService = app(FinanceExpenseService::class);
        $expense = $expenseService->submit([
            'title' => 'Office Supplies',
            'expense_category_id' => $travelCategory->id,
            'expense_date' => now()->toDateString(),
            'amount' => 200.00,
            'currency' => 'ETB',
        ], null, $user);

        $expenseService->approve($expense, $user);
        $expenseService->markPaid($expense->fresh(), [
            'payment_account_id' => $cashAccount->id,
            'payment_reference' => 'EXP-PAY-001',
        ], $user);

        // Verify Trial Balance via service
        /** @var FinanceReportService $reports */
        $reports = app(FinanceReportService::class);
        $tb = $reports->trialBalance();

        $this->assertTrue($tb['is_balanced']);
        $this->assertEqualsWithDelta($tb['total_debit'], $tb['total_credit'], 0.01);
        $this->assertEqualsWithDelta($tb['total_debit_balance'], $tb['total_credit_balance'], 0.01);

        $byCode = collect($tb['rows'])->keyBy('code');
        // Cash: +400 debit, -200 credit -> 200 debit balance
        $this->assertEqualsWithDelta(200.00, $byCode['1000']['debit_balance'], 0.01);
        // AR: +1150 debit, -400 credit -> 750 debit balance
        $this->assertEqualsWithDelta(750.00, $byCode['1100']['debit_balance'], 0.01);
        // Revenue: 1000 credit balance
        $this->assertEqualsWithDelta(1000.00, $byCode['4000']['credit_balance'], 0.01);
        // VAT Payable: 150 credit balance
        $this->assertEqualsWithDelta(150.00, $byCode['2100']['credit_balance'], 0.01);
        // Expense: 200 debit balance
        $this->assertEqualsWithDelta(200.00, $byCode['5000']['debit_balance'], 0.01);

        // Inertia index page loads with balanced summary, trial balance, and AR aging
        $this->actingAs($user)
            ->get('/finance/journals')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('finance/journals/index')
                ->where('summary.posted_entries_count', 4)
                ->where('summary.is_balanced', true)
                ->where('trial_balance.is_balanced', true)
                ->where('ar_aging.totals.open_invoice_count', 1)
                ->where('ar_aging.totals.current', 750)
            );

        // DataTables JSON endpoint supports filtering by account & source
        $period = FinanceFiscalPeriod::query()
            ->whereDate('starts_on', '<=', now()->toDateString())
            ->whereDate('ends_on', '>=', now()->toDateString())
            ->firstOrFail();
        $dataResponse = $this->actingAs($user)
            ->getJson("/finance/journals/data?draw=1&start=0&length=25&fiscal_period_id={$period->id}&account_id={$cashAccount->id}")
            ->assertOk();

        // Cash account appears on payment entry + expense reimbursement entry = 2 entries
        $this->assertSame(2, $dataResponse->json('recordsFiltered'));

        $expenseOnlyResponse = $this->actingAs($user)
            ->getJson('/finance/journals/data?draw=1&start=0&length=25&source=expense')
            ->assertOk();
        $this->assertSame(2, $expenseOnlyResponse->json('recordsFiltered'));

        // Show page loads lines and source link
        $entry = FinanceJournalEntry::query()
            ->where('reference_type', 'expense_approval')
            ->firstOrFail();

        $this->actingAs($user)
            ->get("/finance/journals/{$entry->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('finance/journals/show')
                ->where('entry.entry_number', $entry->entry_number)
                ->where('entry.source_label', $expense->expense_number)
                ->has('entry.lines', 2)
            );
    }

    public function test_ar_aging_buckets_overdue_invoices_accurately(): void
    {
        $org = Organization::factory()->create(['name' => 'Blue Nile Logistics']);
        $customer = Customer::factory()->create([
            'organization_id' => $org->id,
            'contact_id' => null,
        ]);

        $creator = $this->userWithPermissions(['finance_accounts.view']);
        $asOf = now()->startOfDay();

        $buckets = [
            ['offset' => 10, 'amount' => 100.00],  // current
            ['offset' => -15, 'amount' => 200.00], // 1-30
            ['offset' => -45, 'amount' => 300.00], // 31-60
            ['offset' => -75, 'amount' => 400.00], // 61-90
            ['offset' => -120, 'amount' => 500.00], // 90+
        ];

        foreach ($buckets as $i => $spec) {
            FinanceInvoice::query()->create([
                'invoice_number' => 'INV-AGING-00'.($i + 1),
                'customer_id' => $customer->id,
                'status' => InvoiceStatus::Sent,
                'issue_date' => $asOf->copy()->subDays(150)->toDateString(),
                'due_date' => $asOf->copy()->addDays($spec['offset'])->toDateString(),
                'currency' => 'ETB',
                'subtotal' => $spec['amount'],
                'tax_total' => 0,
                'total' => $spec['amount'],
                'amount_paid' => 0,
                'balance_due' => $spec['amount'],
                'created_by' => $creator->id,
            ]);
        }

        /** @var FinanceReportService $reports */
        $reports = app(FinanceReportService::class);
        $aging = $reports->arAging($asOf);

        $this->assertSame(5, $aging['totals']['open_invoice_count']);
        $this->assertEqualsWithDelta(100.00, $aging['totals']['current'], 0.01);
        $this->assertEqualsWithDelta(200.00, $aging['totals']['days_1_30'], 0.01);
        $this->assertEqualsWithDelta(300.00, $aging['totals']['days_31_60'], 0.01);
        $this->assertEqualsWithDelta(400.00, $aging['totals']['days_61_90'], 0.01);
        $this->assertEqualsWithDelta(500.00, $aging['totals']['days_90_plus'], 0.01);
        $this->assertEqualsWithDelta(1500.00, $aging['totals']['total_outstanding'], 0.01);
        $this->assertCount(1, $aging['customers']);
        $this->assertSame('Blue Nile Logistics', $aging['customers'][0]['customer_name']);
    }

    public function test_unauthorized_user_cannot_access_general_ledger(): void
    {
        $unauthorized = $this->userWithPermissions([]);

        $this->actingAs($unauthorized)->get('/finance/journals')->assertForbidden();
        $this->actingAs($unauthorized)->get('/finance/journals/data')->assertForbidden();
    }
}
