<?php

namespace Tests\Feature\Crm;

use App\Models\ContractedService;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class CustomerContractedServiceTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
    }

    private function crmUser(): User
    {
        return $this->userWithPermissions([
            'crm_customers.view',
            'crm_customers.update',
        ]);
    }

    public function test_it_stores_negotiated_value_currency_reference_and_aligned_statuses(): void
    {
        $user = $this->crmUser();
        $customer = Customer::factory()->create(['owner_id' => $user->id]);
        $product = Product::factory()->create([
            'name' => 'ERP Support Plan',
            'unit_price' => 15000.00,
            'currency' => 'ETB',
            'is_active' => true,
        ]);

        foreach (['pending', 'suspended'] as $status) {
            $response = $this->actingAs($user)->post(route('crm.customers.services.store', $customer), [
                'product_id' => $product->id,
                'status' => $status,
                'starts_on' => '2026-01-01',
                'ends_on' => '2026-12-31',
                'unit_price' => 12500.50,
                'currency_code' => 'usd',
                'contract_reference' => '  CTR-2026-001  ',
                'notes' => 'Negotiated annual retainer',
            ]);

            $response->assertRedirect();
            $response->assertSessionHasNoErrors();
        }

        $services = ContractedService::query()
            ->where('customer_id', $customer->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $services);
        $this->assertSame('pending', $services[0]->status);
        $this->assertSame('suspended', $services[1]->status);
        $this->assertSame('12500.5000', (string) $services[0]->unit_price);
        $this->assertSame('USD', $services[0]->currency_code);
        $this->assertSame('CTR-2026-001', $services[0]->contract_reference);
    }

    public function test_it_snapshots_product_catalog_price_when_unit_price_is_omitted(): void
    {
        $user = $this->crmUser();
        $customer = Customer::factory()->create(['owner_id' => $user->id]);
        $product = Product::factory()->create([
            'name' => 'Cloud Hosting',
            'unit_price' => 8400.00,
            'currency' => 'ETB',
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)->post(route('crm.customers.services.store', $customer), [
            'product_id' => $product->id,
            'status' => 'active',
            'starts_on' => '2026-02-01',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $product->update(['unit_price' => 19999.00, 'currency' => 'USD']);

        $service = ContractedService::query()->where('customer_id', $customer->id)->firstOrFail();

        $this->assertSame('8400.0000', (string) $service->unit_price);
        $this->assertSame('ETB', $service->currency_code);
        $this->assertNull($service->contract_reference);
    }

    public function test_it_rejects_invalid_status_and_negative_unit_price(): void
    {
        $user = $this->crmUser();
        $customer = Customer::factory()->create(['owner_id' => $user->id]);
        $product = Product::factory()->create(['is_active' => true]);

        $response = $this->actingAs($user)->post(route('crm.customers.services.store', $customer), [
            'product_id' => $product->id,
            'status' => 'terminated',
            'starts_on' => '2026-02-01',
            'unit_price' => -10,
            'currency_code' => 'EURO',
        ]);

        $response->assertSessionHasErrors(['status', 'unit_price', 'currency_code']);
        $this->assertDatabaseCount('contracted_services', 0);
    }

    public function test_it_stores_recurring_billing_cycle_quantity_and_defaults_next_billing_date(): void
    {
        $user = $this->crmUser();
        $customer = Customer::factory()->create(['owner_id' => $user->id]);
        $product = Product::factory()->create([
            'name' => 'Monthly Software Rental',
            'unit_price' => 2500.00,
            'currency' => 'ETB',
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)->post(route('crm.customers.services.store', $customer), [
            'product_id' => $product->id,
            'status' => 'active',
            'billing_cycle' => 'monthly',
            'quantity' => 5,
            'starts_on' => '2026-03-01',
            'ends_on' => '2027-02-28',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $service = ContractedService::query()->where('customer_id', $customer->id)->firstOrFail();

        $this->assertSame('monthly', $service->billing_cycle);
        $this->assertSame('5.00', (string) $service->quantity);
        $this->assertSame('2026-03-01', $service->next_billing_date?->toDateString());
        $this->assertTrue($service->isRecurring());
    }
}
