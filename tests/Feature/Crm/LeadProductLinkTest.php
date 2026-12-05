<?php

namespace Tests\Feature\Crm;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\LeadProduct;
use App\Models\LeadSource;
use App\Models\Opportunity;
use App\Models\OpportunityLineItem;
use App\Models\Product;
use App\Models\ProductPlan;
use App\Services\Crm\DuplicateMergeService;
use Database\Seeders\CrmReferenceSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class LeadProductLinkTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    private LeadSource $source;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(LookupSeeder::class);
        $this->seed(CrmReferenceSeeder::class);

        $this->source = LeadSource::query()->firstOrCreate(['name' => 'Website'], ['is_active' => true]);
    }

    /** @return list<int> */
    private function productIds(int $count = 2): array
    {
        return Product::factory()
            ->count($count)
            ->create()
            ->pluck('id')
            ->all();
    }

    public function test_creating_a_lead_persists_line_items(): void
    {
        $user = $this->crmUser();
        [$a, $b] = $this->productIds();

        $this->actingAs($user)->post('/crm/leads', [
            'entry_mode' => 'new_person',
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john.products@test.local',
            'phone' => '+15550001111',
            'line_items' => [
                ['product_id' => $a, 'quantity' => 2, 'unit_price' => 100, 'discount_amount' => 10, 'description' => 'First'],
                ['product_id' => $b, 'quantity' => 1, 'unit_price' => 50],
            ],
        ])->assertRedirect();

        $lead = Lead::query()->where('email', 'john.products@test.local')->firstOrFail();

        $this->assertEqualsCanonicalizing([$a, $b], $lead->products()->pluck('products.id')->all());

        $first = LeadProduct::query()->where('lead_id', $lead->id)->where('product_id', $a)->firstOrFail();
        $this->assertSame(2, (int) $first->quantity);
        $this->assertSame('100.00', (string) $first->unit_price);
        $this->assertSame('10.00', (string) $first->discount_amount);
        $this->assertSame('First', $first->description);
        $this->assertSame(0, $first->sort_order);

        $second = LeadProduct::query()->where('lead_id', $lead->id)->where('product_id', $b)->firstOrFail();
        $this->assertSame(1, $second->sort_order);
    }

    public function test_unknown_product_id_is_rejected(): void
    {
        $user = $this->crmUser();

        $this->actingAs($user)->post('/crm/leads', [
            'entry_mode' => 'new_person',
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => 'jane.unknown@test.local',
            'line_items' => [
                ['product_id' => 999999],
            ],
        ])->assertSessionHasErrors('line_items.0.product_id');
    }

    public function test_duplicate_product_lines_are_allowed(): void
    {
        $user = $this->crmUser();
        [$id] = $this->productIds(1);

        $this->actingAs($user)->post('/crm/leads', [
            'entry_mode' => 'new_person',
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => 'jane.dup@test.local',
            'line_items' => [
                ['product_id' => $id, 'quantity' => 1],
                ['product_id' => $id, 'quantity' => 5],
            ],
        ])->assertSessionHasErrors('line_items.1.product_id');
    }

    public function test_updating_a_lead_replaces_line_items(): void
    {
        $user = $this->crmUser();
        [$keep, $add, $remove] = $this->productIds(3);

        $lead = Lead::factory()->create(['owner_id' => $user->id, 'assigned_to_id' => $user->id]);
        $lead->products()->attach($keep, ['quantity' => 1, 'unit_price' => 10]);
        $lead->products()->attach($remove, ['quantity' => 1, 'unit_price' => 20]);

        $this->actingAs($user)->put("/crm/leads/{$lead->id}", [
            'status' => $lead->status instanceof LeadStatus ? $lead->status->value : (string) $lead->status,
            'owner_id' => $user->id,
            'first_name' => $lead->first_name,
            'last_name' => $lead->last_name,
            'line_items' => [
                ['product_id' => $keep, 'quantity' => 3, 'unit_price' => 99],
                ['product_id' => $add, 'quantity' => 1],
            ],
        ])->assertRedirect();

        $fresh = $lead->fresh();
        $this->assertEqualsCanonicalizing([$keep, $add], $fresh->products()->pluck('products.id')->all());
        $this->assertSame(3, (int) LeadProduct::query()->where('lead_id', $lead->id)->where('product_id', $keep)->value('quantity'));
        $this->assertSame('99.00', (string) LeadProduct::query()->where('lead_id', $lead->id)->where('product_id', $keep)->value('unit_price'));
    }

    public function test_omitting_line_items_on_update_leaves_links_untouched(): void
    {
        $user = $this->crmUser();
        $ids = $this->productIds();

        $lead = Lead::factory()->create(['owner_id' => $user->id, 'assigned_to_id' => $user->id]);
        $lead->products()->sync($ids);

        $this->actingAs($user)->put("/crm/leads/{$lead->id}", [
            'status' => $lead->status instanceof LeadStatus ? $lead->status->value : (string) $lead->status,
            'owner_id' => $user->id,
            'first_name' => $lead->first_name,
            'last_name' => $lead->last_name,
        ])->assertRedirect();

        $this->assertEqualsCanonicalizing($ids, $lead->fresh()->products()->pluck('products.id')->all());
    }

    public function test_conversion_seeds_line_items_from_lead_lines(): void
    {
        $user = $this->crmUser();
        $product = Product::factory()->create(['name' => 'ERP Suite', 'sku' => 'ERP-1', 'unit_price' => 1200]);
        $plan = ProductPlan::query()->create([
            'product_id' => $product->id,
            'name' => 'Pro Tier',
            'unit_price' => 1500,
        ]);

        $lead = Lead::factory()->create([
            'status' => LeadStatus::Qualified,
            'owner_id' => $user->id,
            'assigned_to_id' => $user->id,
        ]);
        $lead->products()->attach($product->id, [
            'product_plan_id' => $plan->id,
            'plan_name' => 'Pro Tier',
            'description' => 'Custom spec',
            'quantity' => 3,
            'unit_price' => 1500,
            'discount_amount' => 100,
            'sort_order' => 0,
        ]);

        $this->actingAs($user)->post("/crm/leads/{$lead->id}/convert", [
            'party_type' => 'individual',
            'create_customer' => true,
            'create_opportunity' => true,
            'opportunity_name' => 'Seeded Deal',
            'estimated_amount' => 50000,
        ])->assertRedirect();

        $opportunity = Opportunity::query()->findOrFail($lead->fresh()->converted_opportunity_id);

        $this->assertDatabaseHas('opportunity_line_items', [
            'opportunity_id' => $opportunity->id,
            'product_id' => $product->id,
            'product_plan_id' => $plan->id,
            'plan_name' => 'Pro Tier',
            'product_name' => 'ERP Suite',
            'product_sku' => 'ERP-1',
            'description' => 'Custom spec',
            'quantity' => 3,
            'unit_price' => 1500,
            'discount_amount' => 100,
            'line_total' => 4400,
        ]);

        $this->assertSame(1, OpportunityLineItem::query()->where('opportunity_id', $opportunity->id)->count());

        // Amount independence: estimated_amount is the payload value, not the line-item sum
        $this->assertSame('50000.00', (string) $opportunity->estimated_amount);
    }

    public function test_conversion_without_an_opportunity_creates_no_line_items(): void
    {
        $user = $this->crmUser();
        $product = Product::factory()->create();

        $lead = Lead::factory()->create([
            'status' => LeadStatus::Qualified,
            'owner_id' => $user->id,
            'assigned_to_id' => $user->id,
        ]);
        $lead->products()->attach($product->id, ['quantity' => 1, 'unit_price' => 100]);

        $this->actingAs($user)->post("/crm/leads/{$lead->id}/convert", [
            'party_type' => 'individual',
            'create_customer' => true,
            'create_opportunity' => false,
        ])->assertRedirect();

        $this->assertNotNull($lead->fresh()->converted_at);
        $this->assertNull($lead->fresh()->converted_opportunity_id);
        $this->assertSame(0, OpportunityLineItem::query()->count());
    }

    public function test_conversion_with_no_linked_products_seeds_no_line_items(): void
    {
        $user = $this->crmUser();

        $lead = Lead::factory()->create([
            'status' => LeadStatus::Qualified,
            'owner_id' => $user->id,
            'assigned_to_id' => $user->id,
        ]);

        $this->actingAs($user)->post("/crm/leads/{$lead->id}/convert", [
            'party_type' => 'individual',
            'create_customer' => true,
            'create_opportunity' => true,
            'opportunity_name' => 'No Products Deal',
        ])->assertRedirect();

        $opportunity = Opportunity::query()->findOrFail($lead->fresh()->converted_opportunity_id);
        $this->assertSame(0, OpportunityLineItem::query()->where('opportunity_id', $opportunity->id)->count());
        $this->assertSame('0.00', (string) $opportunity->estimated_amount);
    }

    public function test_double_conversion_does_not_duplicate_line_items(): void
    {
        $user = $this->crmUser();
        $product = Product::factory()->create();

        $lead = Lead::factory()->create([
            'status' => LeadStatus::Qualified,
            'owner_id' => $user->id,
            'assigned_to_id' => $user->id,
        ]);
        $lead->products()->attach($product->id, ['quantity' => 1, 'unit_price' => 100]);

        $payload = [
            'party_type' => 'individual',
            'create_customer' => true,
            'create_opportunity' => true,
            'opportunity_name' => 'Twice Deal',
        ];

        $this->actingAs($user)->post("/crm/leads/{$lead->id}/convert", $payload)->assertRedirect();

        $this->actingAs($user)->post("/crm/leads/{$lead->id}/convert", $payload)->assertSessionHasErrors('lead');

        $this->assertSame(1, OpportunityLineItem::query()->count());
    }

    public function test_merging_leads_reassigns_products_and_dedupes(): void
    {
        $user = $this->crmUser();
        [$shared, $masterOnly, $losingOnly] = $this->productIds(3);

        $master = Lead::factory()->create(['owner_id' => $user->id]);
        $master->products()->attach($shared, ['quantity' => 1, 'unit_price' => 10]);
        $master->products()->attach($masterOnly, ['quantity' => 1, 'unit_price' => 20]);

        $losing = Lead::factory()->create(['owner_id' => $user->id]);
        $losing->products()->attach($shared, ['quantity' => 4, 'unit_price' => 99]);
        $losing->products()->attach($losingOnly, ['quantity' => 2, 'unit_price' => 30]);

        app(DuplicateMergeService::class)->mergeLeads($master, $losing, $user, 'Consolidating duplicates');

        $this->assertSoftDeleted('leads', ['id' => $losing->id]);
        $this->assertEqualsCanonicalizing(
            [$shared, $masterOnly, $losingOnly],
            $master->fresh()->products()->pluck('products.id')->all(),
        );
        $this->assertSame(0, LeadProduct::query()->where('lead_id', $losing->id)->count());
        $this->assertSame(3, LeadProduct::query()->where('lead_id', $master->id)->count());
    }

    public function test_deleting_a_linked_product_is_blocked_by_foreign_key(): void
    {
        $user = $this->crmUser();
        $ids = $this->productIds(1);

        $lead = Lead::factory()->create(['owner_id' => $user->id]);
        $lead->products()->sync($ids);

        $this->expectException(\Throwable::class);

        Product::query()->findOrFail($ids[0])->delete();
    }
}
