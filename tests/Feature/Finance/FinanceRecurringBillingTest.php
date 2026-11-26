<?php

namespace Tests\Feature\Finance;

use App\Enums\Finance\InvoiceStatus;
use App\Models\ContractedService;
use App\Models\Customer;
use App\Models\FinanceInvoice;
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

        // Index renders Inertia page with recurring summary and excludes one_time services
        $this->actingAs($user)
            ->get(route('finance.recurring-billing.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('finance/recurring-billing/index')
                ->where('summary.active_count', 1)
                ->where('summary.due_now_count', 1)
                ->where('summary.expiring_soon_count', 1)
                ->where('summary.estimated_mrr', 6000)
                ->has('subscriptions', 1)
            );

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
}
