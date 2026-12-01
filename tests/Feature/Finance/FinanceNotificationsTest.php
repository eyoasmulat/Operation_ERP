<?php

namespace Tests\Feature\Finance;

use App\Enums\Finance\BillStatus;
use App\Enums\Finance\InvoiceStatus;
use App\Models\Customer;
use App\Models\FinanceBill;
use App\Models\FinanceCostCenter;
use App\Models\FinanceCostCenterBudget;
use App\Models\FinanceExpenseCategory;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceInvoice;
use App\Models\FinanceVendor;
use App\Models\Organization;
use App\Notifications\OperationalAlert;
use App\Services\Finance\FinanceBillService;
use App\Services\Finance\FinanceExpenseService;
use Database\Seeders\FinanceFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FinanceNotificationsTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->seed(FinanceFoundationSeeder::class);
    }

    public function test_expense_workflow_sends_notifications_to_approvers_and_submitter(): void
    {
        Notification::fake();

        $employee = $this->userWithPermissions(['finance_expenses.view', 'finance_expenses.create']);
        $approver = $this->userWithPermissions(['finance_expenses.view', 'finance_expenses.approve', 'finance_expenses.reject', 'finance_expenses.pay']);
        $category = FinanceExpenseCategory::query()->firstOrFail();

        /** @var FinanceExpenseService $service */
        $service = app(FinanceExpenseService::class);

        $expense = $service->submit([
            'title' => 'Client Travel',
            'expense_category_id' => $category->id,
            'expense_date' => now()->toDateString(),
            'amount' => 1500.00,
            'currency' => 'ETB',
        ], null, $employee);

        Notification::assertSentTo($approver, OperationalAlert::class, fn (OperationalAlert $n) => $n->eventKey === 'finance.expense_submitted');
        Notification::assertNotSentTo($employee, OperationalAlert::class, fn (OperationalAlert $n) => $n->eventKey === 'finance.expense_submitted');

        $service->approve($expense, $approver);
        Notification::assertSentTo($employee, OperationalAlert::class, fn (OperationalAlert $n) => $n->eventKey === 'finance.expense_approved');

        $service->markPaid($expense->fresh(), ['payment_reference' => 'CBE-REIMB-99'], $approver);
        Notification::assertSentTo($employee, OperationalAlert::class, fn (OperationalAlert $n) => $n->eventKey === 'finance.expense_paid');

        // Also test rejection notification
        $expense2 = $service->submit([
            'title' => 'Duplicate Receipt',
            'expense_category_id' => $category->id,
            'expense_date' => now()->toDateString(),
            'amount' => 200.00,
        ], null, $employee);

        $service->reject($expense2, 'Missing original receipt', $approver);
        Notification::assertSentTo($employee, OperationalAlert::class, fn (OperationalAlert $n) => $n->eventKey === 'finance.expense_rejected');
    }

    public function test_cost_center_budget_threshold_alert_fires_and_deduplicates(): void
    {
        Notification::fake();

        $manager = $this->userWithPermissions(['finance_settings.view']);
        $apUser = $this->userWithPermissions(['finance_payables.create', 'finance_payables.post']);

        $cc = FinanceCostCenter::factory()->create([
            'code' => 'CC-OPS',
            'name' => 'Operations',
            'manager_user_id' => $manager->id,
            'annual_budget' => 10000.00,
            'currency' => 'ETB',
            'is_active' => true,
        ]);

        $period = FinanceFiscalPeriod::query()
            ->where('status', 'open')
            ->whereDate('starts_on', '<=', now()->toDateString())
            ->whereDate('ends_on', '>=', now()->toDateString())
            ->firstOrFail();
        FinanceCostCenterBudget::query()->create([
            'cost_center_id' => $cc->id,
            'fiscal_year_id' => $period->fiscal_year_id,
            'fiscal_period_id' => $period->id,
            'budget_amount' => 10000.00,
            'currency' => 'ETB',
            'created_by' => $apUser->id,
        ]);

        $vendor = FinanceVendor::query()->create([
            'vendor_number' => 'VND-ALERT-1',
            'name' => 'Hosting Co',
            'currency' => 'ETB',
            'is_active' => true,
        ]);

        /** @var FinanceBillService $billService */
        $billService = app(FinanceBillService::class);
        $bill = $billService->createDraft([
            'vendor_id' => $vendor->id,
            'cost_center_id' => $cc->id,
            'bill_date' => now()->toDateString(),
            'due_date' => now()->addDays(15)->toDateString(),
            'items' => [['description' => 'Servers', 'quantity' => 1, 'unit_price' => 10500.00]],
        ], $apUser);

        $billService->post($bill, $apUser);

        Notification::assertSentTo($manager, OperationalAlert::class, fn (OperationalAlert $n) => $n->eventKey === 'finance.cost_center_budget_alert'
            && ($n->meta['tier'] ?? null) === 'over_budget');

        // Posting a second bill in the same year does not duplicate the over_budget alert
        $bill2 = $billService->createDraft([
            'vendor_id' => $vendor->id,
            'cost_center_id' => $cc->id,
            'bill_date' => now()->toDateString(),
            'due_date' => now()->addDays(15)->toDateString(),
            'items' => [['description' => 'Extra storage', 'quantity' => 1, 'unit_price' => 500.00]],
        ], $apUser);

        $billService->post($bill2, $apUser);

        Notification::assertSentToTimes($manager, OperationalAlert::class, 1);
    }

    public function test_due_reminders_command_notifies_overdue_invoices_and_due_bills_once_per_milestone(): void
    {
        Notification::fake();

        $financeUser = $this->userWithPermissions(['finance_invoices.view', 'finance_payables.view']);
        $org = Organization::factory()->create(['name' => 'Late Client PLC']);
        $customer = Customer::factory()->create(['organization_id' => $org->id, 'contact_id' => null]);

        FinanceInvoice::query()->create([
            'invoice_number' => 'INV-LATE-001',
            'customer_id' => $customer->id,
            'status' => InvoiceStatus::Sent,
            'issue_date' => now()->subDays(20)->toDateString(),
            'due_date' => now()->subDays(5)->toDateString(),
            'currency' => 'ETB',
            'subtotal' => 5000,
            'tax_total' => 0,
            'total' => 5000,
            'amount_paid' => 0,
            'balance_due' => 5000,
            'created_by' => $financeUser->id,
        ]);

        $vendor = FinanceVendor::query()->create([
            'vendor_number' => 'VND-DUE-1',
            'name' => 'Landlord',
            'currency' => 'ETB',
            'is_active' => true,
        ]);

        FinanceBill::query()->create([
            'bill_number' => 'BILL-SOON-001',
            'vendor_id' => $vendor->id,
            'status' => BillStatus::Posted,
            'bill_date' => now()->subDays(10)->toDateString(),
            'due_date' => now()->addDays(2)->toDateString(),
            'currency' => 'ETB',
            'subtotal' => 3000,
            'tax_total' => 0,
            'total' => 3000,
            'amount_paid' => 0,
            'balance_due' => 3000,
            'created_by' => $financeUser->id,
        ]);

        $this->artisan('finance:dispatch-due-reminders')->assertSuccessful();

        Notification::assertSentTo($financeUser, OperationalAlert::class, fn (OperationalAlert $n) => $n->eventKey === 'finance.invoice_overdue');
        Notification::assertSentTo($financeUser, OperationalAlert::class, fn (OperationalAlert $n) => $n->eventKey === 'finance.bill_due_soon');

        // Running the command a second time on the same day is deduped (still 2 total alerts)
        $this->artisan('finance:dispatch-due-reminders')->assertSuccessful();
        Notification::assertSentToTimes($financeUser, OperationalAlert::class, 2);
    }
}
