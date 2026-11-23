<?php

namespace Tests\Feature\Finance;

use App\Enums\Finance\ExpenseStatus;
use App\Models\FinanceExpense;
use App\Models\FinanceJournalEntry;
use Database\Seeders\FinanceFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FinanceExpenseClaimsTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->seed(FinanceFoundationSeeder::class);
        Storage::fake('local');
    }

    public function test_expense_submission_approval_and_reimbursement_posts_balanced_ledger_entries(): void
    {
        $employee = $this->userWithPermissions(['finance_expenses.view', 'finance_expenses.create']);
        $approver = $this->userWithPermissions(['finance_expenses.view', 'finance_expenses.approve', 'finance_expenses.reject', 'finance_expenses.pay']);

        $this->actingAs($employee)->get('/finance/expenses')->assertOk();
        $this->actingAs($employee)->get('/finance/expenses/create')->assertOk();

        // Submit claim with receipt.
        $this->actingAs($employee)
            ->post('/finance/expenses', [
                'title' => 'Client Site Transport',
                'category' => 'travel',
                'expense_date' => now()->toDateString(),
                'amount' => 1250.50,
                'currency' => 'ETB',
                'merchant' => 'Ride Taxi',
                'receipt' => UploadedFile::fake()->create('receipt.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $expense = FinanceExpense::query()->firstOrFail();
        $this->assertSame(ExpenseStatus::Submitted, $expense->status);
        $this->assertNotNull($expense->receipt_path);
        Storage::disk('local')->assertExists($expense->receipt_path);

        $this->actingAs($employee)->get("/finance/expenses/{$expense->id}")->assertOk();
        $this->actingAs($employee)->get("/finance/expenses/{$expense->id}/receipt")->assertOk();

        // Submitter without approve permission is forbidden.
        $this->actingAs($employee)->post("/finance/expenses/{$expense->id}/approve")->assertForbidden();

        // Approver approves -> posts DR 5000 Expense / CR 2200 Employee Expenses Payable.
        $this->actingAs($approver)
            ->post("/finance/expenses/{$expense->id}/approve")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $expense->refresh();
        $this->assertSame(ExpenseStatus::Approved, $expense->status);
        $this->assertNotNull($expense->approval_journal_entry_id);

        $approvalJournal = FinanceJournalEntry::query()->findOrFail($expense->approval_journal_entry_id);
        $this->assertEquals(1250.50, (float) $approvalJournal->total_debit);
        $this->assertEquals(1250.50, (float) $approvalJournal->total_credit);

        // Payment reference is required.
        $this->actingAs($approver)
            ->post("/finance/expenses/{$expense->id}/pay", [
                'payment_date' => now()->toDateString(),
            ])
            ->assertSessionHasErrors('payment_reference');

        // Mark reimbursed -> posts DR 2200 Payable / CR 1000 Cash & Bank.
        $this->actingAs($approver)
            ->post("/finance/expenses/{$expense->id}/pay", [
                'payment_date' => now()->toDateString(),
                'payment_reference' => 'CBE-REIMB-01',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $expense->refresh();
        $this->assertSame(ExpenseStatus::Paid, $expense->status);
        $this->assertSame('CBE-REIMB-01', $expense->payment_reference);
        $this->assertSame(2, FinanceJournalEntry::query()->count());
    }

    public function test_expense_claim_can_be_rejected_with_required_reason(): void
    {
        $employee = $this->userWithPermissions(['finance_expenses.view', 'finance_expenses.create']);
        $approver = $this->userWithPermissions(['finance_expenses.view', 'finance_expenses.reject']);

        $this->actingAs($employee)
            ->post('/finance/expenses', [
                'title' => 'Unapproved Meal',
                'category' => 'meals',
                'expense_date' => now()->toDateString(),
                'amount' => 500,
            ])
            ->assertRedirect();

        $expense = FinanceExpense::query()->firstOrFail();

        $this->actingAs($approver)
            ->post("/finance/expenses/{$expense->id}/reject", ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->actingAs($approver)
            ->post("/finance/expenses/{$expense->id}/reject", ['reason' => 'Missing itemized receipt'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $expense->refresh();
        $this->assertSame(ExpenseStatus::Rejected, $expense->status);
        $this->assertSame('Missing itemized receipt', $expense->rejection_reason);
        $this->assertSame(0, FinanceJournalEntry::query()->count());
    }
}
