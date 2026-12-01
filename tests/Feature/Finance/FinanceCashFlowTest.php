<?php

namespace Tests\Feature\Finance;

use App\Enums\Finance\ExpenseStatus;
use App\Enums\Finance\PaymentMethod;
use App\Models\Customer;
use App\Models\FinanceAccount;
use App\Models\FinanceBill;
use App\Models\FinanceBillPayment;
use App\Models\FinanceExpense;
use App\Models\FinanceInvoice;
use App\Models\FinancePayment;
use App\Models\FinanceVendor;
use App\Models\Organization;
use Database\Seeders\FinanceFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FinanceCashFlowTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->seed(FinanceFoundationSeeder::class);
    }

    public function test_cash_flow_aggregates_money_in_money_out_and_exports(): void
    {
        $user = $this->userWithPermissions(['finance_accounts.view']);
        $cashAccount = FinanceAccount::query()->where('code', '1000')->firstOrFail();
        $expenseAccount = FinanceAccount::query()->where('code', '5000')->firstOrFail();

        $org = Organization::query()->create([
            'number' => 'ORG-CF-001',
            'name' => 'Acme Customer Ltd',
            'owner_id' => $user->id,
        ]);
        $customer = Customer::query()->create([
            'number' => 'CUST-CF-001',
            'party_type' => 'organization',
            'organization_id' => $org->id,
            'owner_id' => $user->id,
        ]);

        $invoice = FinanceInvoice::query()->create([
            'invoice_number' => 'INV-CF-001',
            'customer_id' => $customer->id,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(15)->toDateString(),
            'currency' => 'ETB',
            'subtotal' => 10000,
            'tax_total' => 0,
            'total' => 10000,
            'amount_paid' => 10000,
            'balance_due' => 0,
            'status' => 'paid',
        ]);

        // Money In: 10,000 ETB
        FinancePayment::query()->create([
            'payment_number' => 'PAY-IN-001',
            'invoice_id' => $invoice->id,
            'customer_id' => $customer->id,
            'payment_date' => now()->toDateString(),
            'amount' => 10000,
            'currency' => 'ETB',
            'payment_method' => PaymentMethod::BankTransfer->value,
            'reference' => 'FT-IN-100',
            'deposit_account_id' => $cashAccount->id,
            'recorded_by' => $user->id,
        ]);

        // Money Out 1: Vendor Bill Payment 3,500 ETB
        $vendor = FinanceVendor::query()->create([
            'vendor_number' => 'VND-CF-001',
            'name' => 'Vendor Co',
            'currency' => 'ETB',
            'payment_terms_days' => 30,
            'is_active' => true,
        ]);

        $bill = FinanceBill::query()->create([
            'bill_number' => 'BILL-CF-001',
            'vendor_id' => $vendor->id,
            'bill_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'currency' => 'ETB',
            'subtotal' => 3500,
            'tax_total' => 0,
            'total' => 3500,
            'amount_paid' => 3500,
            'balance_due' => 0,
            'status' => 'paid',
        ]);

        FinanceBillPayment::query()->create([
            'payment_number' => 'BPAY-OUT-001',
            'bill_id' => $bill->id,
            'vendor_id' => $vendor->id,
            'payment_date' => now()->toDateString(),
            'amount' => 3500,
            'currency' => 'ETB',
            'payment_method' => PaymentMethod::BankTransfer->value,
            'reference' => 'FT-OUT-200',
            'payment_account_id' => $cashAccount->id,
            'recorded_by' => $user->id,
        ]);

        // Money Out 2: Paid Employee Expense 1,500 ETB
        FinanceExpense::query()->create([
            'expense_number' => 'EXP-CF-001',
            'submitted_by_user_id' => $user->id,
            'expense_account_id' => $expenseAccount->id,
            'payment_account_id' => $cashAccount->id,
            'title' => 'Fuel & Transport',
            'expense_date' => now()->toDateString(),
            'amount' => 1500,
            'currency' => 'ETB',
            'status' => ExpenseStatus::Paid->value,
            'paid_at' => now(),
            'payment_reference' => 'CASH-300',
        ]);

        $this->actingAs($user)->get('/finance/cash-flow')->assertOk();

        // Summary: In = 10,000, Out = 5,000, Net = +5,000
        $this->actingAs($user)
            ->getJson('/finance/cash-flow/summary')
            ->assertOk()
            ->assertJson([
                'total_in' => 10000,
                'total_out' => 5000,
                'net_cash_flow' => 5000,
                'in_count' => 1,
                'out_count' => 2,
                'total_count' => 3,
            ]);

        // Direction filter: in only
        $this->actingAs($user)
            ->getJson('/finance/cash-flow/summary?direction=in')
            ->assertOk()
            ->assertJson([
                'total_in' => 10000,
                'total_out' => 0,
                'net_cash_flow' => 10000,
                'total_count' => 1,
            ]);

        // DataTable & Exports
        $this->actingAs($user)->get('/finance/cash-flow/data')->assertOk();
        $this->actingAs($user)->get('/finance/cash-flow/export?format=csv')->assertOk();
        $this->actingAs($user)->get('/finance/cash-flow/export?format=xlsx')->assertOk();
    }
}
