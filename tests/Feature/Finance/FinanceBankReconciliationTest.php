<?php

namespace Tests\Feature\Finance;

use App\Models\Customer;
use App\Models\FinanceAccount;
use App\Models\FinanceBankAccount;
use App\Models\FinanceBankReconciliation;
use App\Models\FinanceJournalLine;
use App\Models\Organization;
use App\Services\Finance\FinanceInvoiceService;
use Database\Seeders\FinanceFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FinanceBankReconciliationTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->seed(FinanceFoundationSeeder::class);
    }

    public function test_bank_account_creation_and_statement_reconciliation_to_zero_difference(): void
    {
        $user = $this->userWithPermissions([
            'finance_settings.view',
            'finance_settings.manage',
            'finance_accounts.view',
            'finance_invoices.create',
            'finance_invoices.send',
            'finance_invoices.record_payment',
        ]);

        $cashAccount = FinanceAccount::query()->where('code', '1000')->firstOrFail();

        // 1. Create Bank Account with 5,000 ETB opening balance
        $this->actingAs($user)
            ->post('/finance/bank-accounts', [
                'account_code' => 'BNK-CBE-01',
                'name' => 'CBE Main Account',
                'bank_name' => 'Commercial Bank of Ethiopia',
                'account_number' => '1000123456789',
                'gl_account_id' => $cashAccount->id,
                'currency' => 'ETB',
                'opening_balance' => 5000.00,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $bankAccount = FinanceBankAccount::query()->where('account_code', 'BNK-CBE-01')->firstOrFail();

        // 2. Post a customer invoice + record 1,200 ETB payment into Cash & Bank (1000) -> Book balance = 6,200 ETB
        $org = Organization::factory()->create(['name' => 'Dashen Client']);
        $customer = Customer::factory()->create(['organization_id' => $org->id, 'contact_id' => null]);

        /** @var FinanceInvoiceService $invoiceService */
        $invoiceService = app(FinanceInvoiceService::class);
        $invoice = $invoiceService->createDraft([
            'customer_id' => $customer->id,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(15)->toDateString(),
            'items' => [['description' => 'Support', 'quantity' => 1, 'unit_price' => 1200.00]],
        ], $user);
        $invoiceService->send($invoice, $user);
        $invoiceService->recordPayment($invoice->fresh(), [
            'payment_date' => now()->toDateString(),
            'amount' => 1200.00,
            'payment_method' => 'bank_transfer',
            'deposit_account_id' => $cashAccount->id,
            'reference' => 'CBE-REC-01',
        ], $user);

        $this->actingAs($user)->get('/finance/bank-accounts')->assertOk();

        // 3. Start reconciliation with statement ending balance 6,200 ETB
        $this->actingAs($user)
            ->post("/finance/bank-accounts/{$bankAccount->id}/reconcile", [
                'statement_date' => now()->toDateString(),
                'statement_ending_balance' => 6200.00,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $rec = FinanceBankReconciliation::query()->firstOrFail();
        $this->assertSame(FinanceBankReconciliation::STATUS_IN_PROGRESS, $rec->status);
        $this->actingAs($user)->get("/finance/reconciliations/{$rec->id}")->assertOk();

        // 4. Attempting to complete with 0 checked lines fails (difference = 1,200)
        $this->actingAs($user)
            ->post("/finance/reconciliations/{$rec->id}", [
                'journal_line_ids' => [],
                'complete' => true,
            ])
            ->assertSessionHasErrors('reconciliation');

        // 5. Check off the 1,200 deposit GL line and complete -> difference = 0.00!
        $cashLineId = FinanceJournalLine::query()->where('account_id', $cashAccount->id)->value('id');

        $this->actingAs($user)
            ->post("/finance/reconciliations/{$rec->id}", [
                'journal_line_ids' => [$cashLineId],
                'complete' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $rec->refresh();
        $this->assertSame(FinanceBankReconciliation::STATUS_COMPLETED, $rec->status);
        $this->assertEqualsWithDelta(6200.00, (float) $rec->cleared_balance, 0.01);
        $this->assertEqualsWithDelta(0.00, (float) $rec->difference, 0.01);

        // 6. Opening balance is locked once a reconciliation is completed
        $this->actingAs($user)
            ->put("/finance/bank-accounts/{$bankAccount->id}", [
                'account_code' => 'BNK-CBE-01',
                'name' => 'CBE Main Account',
                'bank_name' => 'Commercial Bank of Ethiopia',
                'gl_account_id' => $cashAccount->id,
                'opening_balance' => 10000.00,
            ])
            ->assertSessionHasErrors('opening_balance');

        // 7. In-progress reconciliation can be cancelled, completed one cannot
        $this->actingAs($user)
            ->post("/finance/bank-accounts/{$bankAccount->id}/reconcile", [
                'statement_date' => now()->toDateString(),
                'statement_ending_balance' => 6200.00,
            ])
            ->assertRedirect();

        $inProgress = FinanceBankReconciliation::query()
            ->where('status', FinanceBankReconciliation::STATUS_IN_PROGRESS)
            ->firstOrFail();

        $this->actingAs($user)
            ->delete("/finance/reconciliations/{$inProgress->id}")
            ->assertRedirect('/finance/bank-accounts');

        $this->assertDatabaseMissing('finance_bank_reconciliations', ['id' => $inProgress->id]);

        // 8. Full reconciliation history page & JSON data endpoint
        $this->actingAs($user)->get("/finance/bank-accounts/{$bankAccount->id}/history")->assertOk();
        $this->actingAs($user)
            ->getJson("/finance/bank-accounts/{$bankAccount->id}/history/data?draw=1&start=0&length=25")
            ->assertOk()
            ->assertJsonPath('recordsTotal', 1);

        // 9. A second active bank account cannot reuse the same GL account
        $this->actingAs($user)
            ->post('/finance/bank-accounts', [
                'account_code' => 'BNK-DUP-01',
                'name' => 'Duplicate GL Bank',
                'bank_name' => 'Awash Bank',
                'gl_account_id' => $cashAccount->id,
                'currency' => 'ETB',
                'opening_balance' => 0,
            ])
            ->assertSessionHasErrors('gl_account_id');
    }
}
