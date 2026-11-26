<?php

namespace Tests\Feature\Finance;

use App\Enums\Finance\BillStatus;
use App\Enums\Finance\InvoiceStatus;
use App\Models\ContractedService;
use App\Models\Customer;
use App\Models\FinanceAccount;
use App\Models\FinanceBill;
use App\Models\FinanceInvoice;
use App\Models\FinanceVendor;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\FinanceFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FinanceRecurringBillingTest extends TestCase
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
            'finance_invoices.view',
            'finance_invoices.create',
            'finance_invoices.update',
        ]);
    }

    public function test_generates_due_recurring_invoices_from_crm_contracted_services_without_double_billing(): void
    {
        $user = $this->financeUser();
        $customer = Customer::factory()->create(['owner_id' => $user->id]);
        $product = Product::factory()->create([
            'name' => 'ERP Monthly Rental',
            'unit_price' => 2000.00,
            'currency' => 'ETB',
            'is_active' => true,
        ]);

        // Due monthly rental (quantity 3 × 2,000 = 6,000 subtotal) with Pro tier snapshot
        $proPlan = $product->plans()->create([
            'name' => 'Pro',
            'billing_cycle' => 'monthly',
            'unit_price' => 2000.00,
            'currency' => 'ETB',
            'is_active' => true,
        ]);

        $dueService = ContractedService::query()->create([
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'product_plan_id' => $proPlan->id,
            'plan_name' => 'Pro',
            'status' => 'active',
            'billing_cycle' => 'monthly',
            'contract_reference' => 'RENT-001',
            'unit_price' => 2000.00,
            'quantity' => 3,
            'currency_code' => 'ETB',
            'starts_on' => now()->subDays(5)->toDateString(),
            'ends_on' => now()->addMonths(6)->toDateString(),
            'next_billing_date' => now()->subDays(2)->toDateString(),
        ]);

        // One-time software sale (should NOT be picked up by recurring generator)
        ContractedService::query()->create([
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'status' => 'active',
            'billing_cycle' => 'one_time',
            'unit_price' => 50000.00,
            'quantity' => 1,
            'currency_code' => 'ETB',
            'starts_on' => now()->subDays(5)->toDateString(),
            'next_billing_date' => now()->subDays(2)->toDateString(),
        ]);

        // Future monthly rental (not due yet)
        ContractedService::query()->create([
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'status' => 'active',
            'billing_cycle' => 'monthly',
            'unit_price' => 1000.00,
            'quantity' => 1,
            'currency_code' => 'ETB',
            'starts_on' => now()->addDays(10)->toDateString(),
            'next_billing_date' => now()->addDays(10)->toDateString(),
        ]);

        // First run generates exactly 1 draft invoice
        $this->actingAs($user)
            ->post(route('finance.invoices.generate-recurring'))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $invoices = FinanceInvoice::query()->where('contracted_service_id', $dueService->id)->get();
        $this->assertCount(1, $invoices);

        $invoice = $invoices->first()->load('items');
        $this->assertSame(InvoiceStatus::Draft, $invoice->status);
        $this->assertEqualsWithDelta(6000.00, (float) $invoice->subtotal, 0.01);
        $this->assertSame(now()->subDays(2)->toDateString(), $invoice->billing_period_key);
        $this->assertStringContainsString('ERP Monthly Rental — Pro', (string) $invoice->items->first()->description);

        // Next billing date advanced by 1 month
        $dueService->refresh();
        $this->assertSame(
            now()->subDays(2)->addMonthNoOverflow()->toDateString(),
            $dueService->next_billing_date?->toDateString(),
        );
        $this->assertNotNull($dueService->last_billed_at);

        // Second run right away creates 0 duplicates
        $this->actingAs($user)
            ->post(route('finance.invoices.generate-recurring'))
            ->assertRedirect();

        $this->assertSame(1, FinanceInvoice::query()->count());
    }

    public function test_recurring_billing_subpage_lists_subscriptions_supports_pause_resume_and_single_billing(): void
    {
        $user = $this->financeUser();
        $customer = Customer::factory()->create(['owner_id' => $user->id]);
        $product = Product::factory()->create([
            'name' => 'School ERP Cloud',
            'unit_price' => 3000.00,
            'currency' => 'ETB',
            'is_active' => true,
        ]);

        $monthly = ContractedService::query()->create([
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'plan_name' => 'Standard',
            'status' => 'active',
            'billing_cycle' => 'monthly',
            'unit_price' => 3000.00,
            'quantity' => 2,
            'currency_code' => 'ETB',
            'starts_on' => now()->subMonth()->toDateString(),
            'ends_on' => now()->addDays(15)->toDateString(),
            'next_billing_date' => now()->subDay()->toDateString(),
        ]);

        // Index renders Inertia page with recurring summary, and Yajra /data returns the subscription row
        $this->actingAs($user)
            ->get(route('finance.recurring-billing.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('finance/recurring-billing/index')
                ->where('summary.active_count', 1)
                ->where('summary.due_now_count', 1)
                ->where('summary.expiring_soon_count', 1)
                ->where('summary.estimated_mrr', 6000)
            );

        $this->actingAs($user)
            ->getJson(route('finance.recurring-billing.data'))
            ->assertOk()
            ->assertJsonPath('recordsTotal', 1);

        // Pause subscription -> status becomes suspended
        $this->actingAs($user)
            ->post(route('finance.recurring-billing.status', $monthly), ['status' => 'suspended'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('suspended', $monthly->fresh()->status);

        // Resume subscription -> status becomes active
        $this->actingAs($user)
            ->post(route('finance.recurring-billing.status', $monthly), ['status' => 'active'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('active', $monthly->fresh()->status);

        // Single-row Bill Now generates 1 draft invoice and redirects to invoice detail page
        $response = $this->actingAs($user)
            ->post(route('finance.recurring-billing.generate-single', $monthly));

        $invoice = FinanceInvoice::query()->where('contracted_service_id', $monthly->id)->firstOrFail();
        $response->assertRedirect(route('finance.invoices.show', $invoice));
        $this->assertEqualsWithDelta(6000.00, (float) $invoice->subtotal, 0.01);
    }

    public function test_generates_due_recurring_vendor_bills_without_duplicates_and_supports_pause_resume(): void
    {
        $user = $this->userWithPermissions([
            'finance_payables.view',
            'finance_payables.create',
            'finance_payables.update',
        ]);

        $vendor = FinanceVendor::query()->create([
            'vendor_number' => 'VND-REC-01',
            'name' => 'Addis Office Landlord',
            'currency' => 'ETB',
            'is_active' => true,
        ]);

        $expenseAccount = FinanceAccount::query()->where('code', '5000')->firstOrFail();

        // 1. Create a monthly recurring vendor bill that is already due
        $billDate = now()->subMonthNoOverflow()->toDateString();
        $dueBillDate = now()->subDay()->toDateString();

        $this->actingAs($user)
            ->post(route('finance.bills.store'), [
                'vendor_id' => $vendor->id,
                'vendor_reference' => 'RENT',
                'bill_date' => $billDate,
                'due_date' => now()->subDays(15)->toDateString(),
                'billing_cycle' => 'monthly',
                'next_bill_date' => $dueBillDate,
                'currency' => 'ETB',
                'items' => [
                    [
                        'description' => 'Monthly Office Rent',
                        'quantity' => 1,
                        'unit_price' => 45000,
                        'account_id' => $expenseAccount->id,
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $recurringBill = FinanceBill::query()->latest('id')->firstOrFail();
        $this->assertSame('monthly', $recurringBill->billing_cycle);
        $this->assertTrue($recurringBill->recurring_active);
        $this->assertSame($dueBillDate, $recurringBill->next_bill_date?->toDateString());

        // 2. Create a one-time vendor bill (must NOT be duplicated by recurring generator)
        $this->actingAs($user)
            ->post(route('finance.bills.store'), [
                'vendor_id' => $vendor->id,
                'bill_date' => now()->toDateString(),
                'due_date' => now()->addDays(15)->toDateString(),
                'billing_cycle' => 'one_time',
                'currency' => 'ETB',
                'items' => [
                    [
                        'description' => 'One-time office chair purchase',
                        'quantity' => 2,
                        'unit_price' => 5000,
                        'account_id' => $expenseAccount->id,
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // 3. Generate due recurring bills -> creates exactly 1 draft child bill
        $this->actingAs($user)
            ->post(route('finance.bills.generate-recurring'))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $children = FinanceBill::query()->where('parent_bill_id', $recurringBill->id)->with('items')->get();
        $this->assertCount(1, $children);

        $child = $children->first();
        $this->assertSame(BillStatus::Draft, $child->status);
        $this->assertSame('one_time', $child->billing_cycle);
        $this->assertFalse($child->recurring_active);
        $this->assertSame($dueBillDate, $child->billing_period_key);
        $this->assertEqualsWithDelta(45000.00, (float) $child->subtotal, 0.01);

        // Parent's next_bill_date advanced by 1 month
        $recurringBill->refresh();
        $this->assertSame(
            now()->subDay()->addMonthNoOverflow()->toDateString(),
            $recurringBill->next_bill_date?->toDateString(),
        );

        // Second run creates 0 duplicates
        $this->actingAs($user)
            ->post(route('finance.bills.generate-recurring'))
            ->assertRedirect();

        $this->assertSame(1, FinanceBill::query()->where('parent_bill_id', $recurringBill->id)->count());

        // 4. Pause & resume recurring schedule
        $this->actingAs($user)
            ->post(route('finance.bills.toggle-recurring', $recurringBill))
            ->assertRedirect();
        $this->assertFalse($recurringBill->fresh()->recurring_active);

        $this->actingAs($user)
            ->post(route('finance.bills.toggle-recurring', $recurringBill))
            ->assertRedirect();
        $this->assertTrue($recurringBill->fresh()->recurring_active);

        // 5. Export endpoints stream CSV and XLSX cleanly
        $this->actingAs($user)
            ->get(route('finance.bills.export', ['format' => 'csv']))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->actingAs($user)
            ->get(route('finance.bills.export', ['format' => 'xlsx']))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('finance.vendors.export', ['format' => 'csv']))
            ->assertOk();
    }
}
