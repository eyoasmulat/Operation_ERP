<?php

namespace Tests\Feature\Crm;

use App\Models\ContractedService;
use App\Models\Customer;
use App\Models\Opportunity;
use App\Models\OpportunityLineItem;
use App\Models\PipelineStage;
use App\Models\Product;
use App\Models\ProductPlan;
use App\Models\User;
use App\Services\Crm\OpportunityQuotingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ProductPlanTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
    }

    private function crmManager(): User
    {
        return $this->userWithPermissions([
            'crm_settings.view',
            'crm_settings.manage',
            'crm_customers.view',
            'crm_customers.update',
        ]);
    }

    public function test_dynamic_product_tiers_can_be_managed_and_snapshotted_on_contracted_services(): void
    {
        $user = $this->crmManager();
        $product = Product::factory()->create([
            'name' => 'Operation ERP',
            'unit_price' => 5000.00,
            'currency' => 'ETB',
            'is_active' => true,
        ]);

        // Create two dynamic tiers with arbitrary names
        $this->actingAs($user)
            ->post(route('crm.products.plans.store', $product), [
                'name' => 'Pro Edition',
                'code' => 'pro',
                'billing_cycle' => 'monthly',
                'unit_price' => 12000.00,
                'currency' => 'ETB',
                'description' => 'Up to 25 users',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->post(route('crm.products.plans.store', $product), [
                'name' => 'Enterprise v2',
                'billing_cycle' => 'yearly',
                'unit_price' => 250000.00,
                'currency' => 'ETB',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->getJson(route('crm.products.plans.index', $product))
            ->assertOk()
            ->assertJsonCount(2, 'plans');

        $proPlan = ProductPlan::query()->where('product_id', $product->id)->where('name', 'Pro Edition')->firstOrFail();
        $this->assertSame('PRO', $proPlan->code);

        // Attach Pro Edition to a customer — snapshots plan_name, unit_price, currency_code, billing_cycle
        $customer = Customer::factory()->create(['owner_id' => $user->id]);

        $this->actingAs($user)
            ->post(route('crm.customers.services.store', $customer), [
                'product_id' => $product->id,
                'product_plan_id' => $proPlan->id,
                'status' => 'active',
                'starts_on' => '2026-04-01',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $service = ContractedService::query()->where('customer_id', $customer->id)->firstOrFail();
        $this->assertSame($proPlan->id, $service->product_plan_id);
        $this->assertSame('Pro Edition', $service->plan_name);
        $this->assertSame('12000.0000', (string) $service->unit_price);
        $this->assertSame('monthly', $service->billing_cycle);
        $this->assertSame('2026-04-01', $service->next_billing_date?->toDateString());

        // Cannot delete a tier that is referenced by a contracted service
        $this->actingAs($user)
            ->delete(route('crm.products.plans.destroy', [$product, $proPlan]))
            ->assertSessionHasErrors('plan');

        // Updating tier price does not rewrite historical contracted service price
        $this->actingAs($user)
            ->put(route('crm.products.plans.update', [$product, $proPlan]), [
                'name' => 'Pro Edition',
                'billing_cycle' => 'monthly',
                'unit_price' => 15000.00,
                'currency' => 'ETB',
                'is_active' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('12000.0000', (string) $service->fresh()->unit_price);

        // Deleting an unused tier succeeds
        $enterprisePlan = ProductPlan::query()->where('name', 'Enterprise v2')->firstOrFail();
        $this->actingAs($user)
            ->delete(route('crm.products.plans.destroy', [$product, $enterprisePlan]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('product_plans', ['id' => $enterprisePlan->id]);
    }

    public function test_rejects_plan_belonging_to_a_different_product(): void
    {
        $user = $this->crmManager();
        $productA = Product::factory()->create(['is_active' => true]);
        $productB = Product::factory()->create(['is_active' => true]);

        $planB = $productB->plans()->create([
            'name' => 'Premium',
            'billing_cycle' => 'monthly',
            'unit_price' => 9000.00,
            'currency' => 'ETB',
        ]);

        $customer = Customer::factory()->create(['owner_id' => $user->id]);

        $this->actingAs($user)
            ->post(route('crm.customers.services.store', $customer), [
                'product_id' => $productA->id,
                'product_plan_id' => $planB->id,
                'status' => 'active',
                'starts_on' => '2026-04-01',
            ])
            ->assertSessionHasErrors('product_plan_id');
    }

    public function test_product_tiers_lookup_page_and_inline_creation_and_opportunity_line_snapshot(): void
    {
        $user = $this->userWithPermissions([
            'crm_settings.view',
            'crm_settings.manage',
            'crm_opportunities.view',
            'crm_opportunities.manage_settings',
        ]);

        // Dynamic Product Tiers page works with active/inactive lookup support
        $this->actingAs($user)
            ->get(route('crm.products.tiers'))
            ->assertOk();

        // Creating a product with inline tiers saves both product and plans atomically
        $this->actingAs($user)
            ->post(route('crm.products.store'), [
                'name' => 'Cloud POS',
                'sku' => 'POS-001',
                'type' => 'subscription',
                'unit_price' => 3000,
                'currency' => 'ETB',
                'is_active' => true,
                'plans' => [
                    ['name' => 'Normal', 'billing_cycle' => 'monthly', 'unit_price' => 3000, 'currency' => 'ETB'],
                    ['name' => 'Pro', 'billing_cycle' => 'monthly', 'unit_price' => 7500, 'currency' => 'ETB'],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $product = Product::query()->where('sku', 'POS-001')->with('plans')->firstOrFail();
        $this->assertCount(2, $product->plans);

        $proPlan = $product->plans->firstWhere('name', 'Pro');
        $this->assertNotNull($proPlan);

        // Opportunity line item with product_plan_id snapshots plan_name and plan price
        $stage = PipelineStage::query()->create([
            'name' => 'Qualification',
            'slug' => 'qualification',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $opportunity = Opportunity::factory()->create([
            'owner_id' => $user->id,
            'pipeline_stage_id' => $stage->id,
        ]);
        app(OpportunityQuotingService::class)->syncLineItems($opportunity, [
            [
                'product_id' => $product->id,
                'product_plan_id' => $proPlan->id,
                'quantity' => 2,
            ],
        ]);

        $line = OpportunityLineItem::query()->where('opportunity_id', $opportunity->id)->firstOrFail();
        $this->assertSame($proPlan->id, $line->product_plan_id);
        $this->assertSame('Pro', $line->plan_name);
        $this->assertEqualsWithDelta(7500.0, (float) $line->unit_price, 0.01);
        $this->assertEqualsWithDelta(15000.0, (float) $line->line_total, 0.01);
    }
}
