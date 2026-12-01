<?php

namespace Tests\Feature\Finance;

use App\Enums\Finance\ExpenseStatus;
use App\Models\FinanceAccount;
use App\Models\FinanceExpense;
use App\Models\FinanceExpenseCategory;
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

        $travelCategory = FinanceExpenseCategory::query()->where('code', 'TRAVEL')->firstOrFail();

        // Submit claim with receipt.
        $this->actingAs($employee)
            ->post('/finance/expenses', [
                'title' => 'Client Site Transport',
                'expense_category_id' => $travelCategory->id,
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

        // Even if the submitter ALSO holds approve/pay permissions, self-approval is forbidden (segregation of duties).
        $selfApprover = $this->userWithPermissions([
            'finance_expenses.view',
            'finance_expenses.create',
            'finance_expenses.approve',
            'finance_expenses.pay',
        ]);
        $selfExpense = FinanceExpense::query()->create([
            'expense_number' => 'EXP-SELF-001',
            'submitted_by_user_id' => $selfApprover->id,
            'expense_account_id' => $expense->expense_account_id,
            'title' => 'Self Submitted Claim',
            'expense_date' => now()->toDateString(),
            'amount' => 300.00,
            'currency' => 'ETB',
            'status' => ExpenseStatus::Submitted->value,
        ]);
        $this->actingAs($selfApprover)->post("/finance/expenses/{$selfExpense->id}/approve")->assertForbidden();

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

        $mealsCategory = FinanceExpenseCategory::query()->where('code', 'MEALS')->firstOrFail();

        $this->actingAs($employee)
            ->post('/finance/expenses', [
                'title' => 'Unapproved Meal',
                'expense_category_id' => $mealsCategory->id,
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

    public function test_dynamic_expense_categories_can_be_managed_and_used_on_claims(): void
    {
        $admin = $this->userWithPermissions(['finance_settings.view', 'finance_settings.manage', 'finance_expenses.view', 'finance_expenses.create']);
        $expenseAccount = FinanceAccount::query()->where('code', '5000')->firstOrFail();

        $this->actingAs($admin)->get('/finance/expense-categories')->assertOk();

        // Create a custom dynamic category
        $this->actingAs($admin)
            ->post('/finance/expense-categories', [
                'code' => 'FUEL',
                'name' => 'Fleet Fuel & Maintenance',
                'default_account_id' => $expenseAccount->id,
                'description' => 'Company vehicle fuel and service.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $category = FinanceExpenseCategory::query()->where('code', 'FUEL')->firstOrFail();
        $this->assertSame('Fleet Fuel & Maintenance', $category->name);
        $this->assertSame($expenseAccount->id, $category->default_account_id);

        // Submit expense using the custom category without specifying expense_account_id -> inherits default_account_id
        $this->actingAs($admin)
            ->post('/finance/expenses', [
                'title' => 'Diesel Refill',
                'expense_category_id' => $category->id,
                'expense_date' => now()->toDateString(),
                'amount' => 3200,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $expense = FinanceExpense::query()->where('title', 'Diesel Refill')->firstOrFail();
        $this->assertSame($category->id, $expense->expense_category_id);
        $this->assertSame('Fleet Fuel & Maintenance', $expense->category);
        $this->assertSame($expenseAccount->id, $expense->expense_account_id);

        // Deactivate category -> cannot be selected for new claims
        $this->actingAs($admin)
            ->post("/finance/expense-categories/{$category->id}/deactivate")
            ->assertRedirect();

        $this->assertFalse($category->fresh()->is_active);

        $this->actingAs($admin)
            ->post('/finance/expenses', [
                'title' => 'Blocked Claim',
                'expense_category_id' => $category->id,
                'expense_date' => now()->toDateString(),
                'amount' => 100,
            ])
            ->assertSessionHasErrors('expense_category_id');
    }
}
