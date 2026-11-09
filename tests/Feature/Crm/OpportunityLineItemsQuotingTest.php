<?php

namespace Tests\Feature\Crm;

use App\Authorization\DataScope;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use App\Models\Product;
use App\Models\User;
use App\Services\Crm\OpportunityQuotingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class OpportunityLineItemsQuotingTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const PERMS = [
        'crm_opportunities.view',
        'crm_opportunities.create',
        'crm_opportunities.update',
        'crm_opportunities.delete',
        'crm_opportunities.change_stage',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->syncPermissions();

        PipelineStage::query()->create([
            'name' => 'Proposal',
            'slug' => 'proposal',
            'is_won' => false,
            'is_lost' => false,
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    private function crmUser(): User
    {
        return $this->userWithPermissions(self::PERMS, DataScope::All);
    }

    public function test_line_items_freeze_product_snapshots_at_quote_time(): void
    {
        $actor = $this->crmUser();

        $product = Product::query()->create([
            'sku' => 'PROD-ERP-CORE',
            'name' => 'Original ERP Core License',
            'unit_price' => 5000.00,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $opportunity = Opportunity::factory()->create([
            'currency' => 'USD',
            'estimated_amount' => 25000.00,
        ]);

        $quoting = app(OpportunityQuotingService::class);
        $quoting->syncLineItems($opportunity, [
            [
                'product_id' => $product->id,
                'quantity' => 2,
                'unit_price' => 5000.00,
                'discount_amount' => 500.00,
            ],
        ]);

        $lineItem = $opportunity->lineItems()->first();
        $this->assertNotNull($lineItem);
        $this->assertSame('Original ERP Core License', $lineItem->product_name);
        $this->assertSame('PROD-ERP-CORE', $lineItem->product_sku);
        $this->assertEquals(5000.00, (float) $lineItem->unit_price);
        $this->assertEquals(9500.00, (float) $lineItem->line_total);

        // Later catalog change must NOT alter historical quoted line item snapshot
        $product->update([
            'name' => 'Renamed ERP v2 Suite',
            'sku' => 'PROD-V2-RENAMED',
            'unit_price' => 9999.00,
        ]);

        $lineItem->refresh();
        $this->assertSame('Original ERP Core License', $lineItem->product_name);
        $this->assertSame('PROD-ERP-CORE', $lineItem->product_sku);
        $this->assertEquals(5000.00, (float) $lineItem->unit_price);
        $this->assertEquals(9500.00, (float) $lineItem->line_total);
    }

    public function test_opportunity_amount_is_never_overwritten_by_line_items_total(): void
    {
        $actor = $this->crmUser();

        $opportunity = Opportunity::factory()->create([
            'currency' => 'USD',
            'estimated_amount' => 45000.00,
        ]);

        $product = Product::query()->create([
            'sku' => 'PROD-SUPPORT',
            'name' => 'Annual Support SLA',
            'unit_price' => 1200.00,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        // Sync quote line items totaling 12 * 1200 = 14400
        $quoting = app(OpportunityQuotingService::class);
        $quoting->syncLineItems($opportunity, [
            [
                'product_id' => $product->id,
                'quantity' => 12,
                'unit_price' => 1200.00,
                'discount_amount' => 0,
            ],
        ]);

        $opportunity->refresh();
        // Crucial invariant: opportunities.estimated_amount remains 45,000 and is NOT overwritten to 14,400
        $this->assertEquals(45000.00, (float) $opportunity->estimated_amount);

        // Totals service returns calculated quote total without touching the model
        $totals = $quoting->calculateQuoteTotals($opportunity);
        $this->assertEquals(14400.00, $totals['grand_total']);
    }

    public function test_sync_quotes_endpoint_persists_quoted_items_and_preserves_amount(): void
    {
        $actor = $this->crmUser();

        $opportunity = Opportunity::factory()->create([
            'currency' => 'USD',
            'estimated_amount' => 75000.00,
        ]);

        $product = Product::query()->create([
            'sku' => 'PROD-ADDON',
            'name' => 'Custom Integration Pack',
            'unit_price' => 3500.00,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $response = $this->actingAs($actor)->post(route('crm.opportunities.quotes.sync', $opportunity), [
            'line_items' => [
                [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'product_sku' => $product->sku,
                    'description' => 'Integration with custom third-party system',
                    'quantity' => 2,
                    'unit_price' => 3500.00,
                    'discount_amount' => 1000.00,
                ],
            ],
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $opportunity->refresh();
        $this->assertEquals(75000.00, (float) $opportunity->estimated_amount);
        $this->assertCount(1, $opportunity->lineItems);

        $item = $opportunity->lineItems->first();
        $this->assertSame('Integration with custom third-party system', $item->description);
        $this->assertSame('Custom Integration Pack', $item->product_name);
        $this->assertSame('PROD-ADDON', $item->product_sku);
        $this->assertEquals(6000.00, (float) $item->line_total);
    }
}

