<?php

namespace Tests\Feature\Finance;

use App\Enums\Finance\FiscalPeriodStatus;
use App\Enums\Finance\InvoiceStatus;
use App\Models\Customer;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceInvoice;
use App\Models\FinanceJournalEntry;
use App\Models\FinanceTaxRate;
use App\Models\Opportunity;
use App\Models\OpportunityLineItem;
use App\Models\Organization;
use App\Models\PipelineStage;
use App\Models\Product;
use Database\Seeders\FinanceFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FinanceInvoicingAndLedgerTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->seed(FinanceFoundationSeeder::class);
    }

    private function customer(): Customer
    {
        $org = Organization::factory()->create(['name' => 'Addis Tech PLC']);

        return Customer::factory()->create([
            'party_type' => 'organization',
            'organization_id' => $org->id,
            'contact_id' => null,
        ]);
    }

    public function test_invoice_lifecycle_payments_overpayment_guard_and_balanced_ledger_posting(): void
    {
        $manager = $this->userWithPermissions([
            'finance_invoices.view',
            'finance_invoices.create',
            'finance_invoices.update',
            'finance_invoices.send',
            'finance_invoices.record_payment',
            'finance_invoices.void',
        ]);

        $customer = $this->customer();
        $vat = FinanceTaxRate::query()->where('code', 'VAT15')->firstOrFail();

        // 0. Index & Create pages load cleanly.
        $this->actingAs($manager)->get('/finance/invoices')->assertOk();
        $this->actingAs($manager)->get('/finance/invoices/create')->assertOk();

        // 1. Create draft invoice: 2 x 5,000 = 10,000 subtotal + 15% VAT (1,500) = 11,500 total.
        $this->actingAs($manager)
            ->post('/finance/invoices', [
                'customer_id' => $customer->id,
                'issue_date' => now()->toDateString(),
                'due_date' => now()->addDays(30)->toDateString(),
                'currency' => 'ETB',
                'items' => [
                    [
                        'description' => 'ERP Implementation Phase 1',
                        'quantity' => 2,
                        'unit_price' => 5000,
                        'tax_rate_id' => $vat->id,
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $invoice = FinanceInvoice::query()->firstOrFail();
        $this->actingAs($manager)->get("/finance/invoices/{$invoice->id}")->assertOk();
        $this->actingAs($manager)->get("/finance/invoices/{$invoice->id}/edit")->assertOk();
        $this->assertSame(InvoiceStatus::Draft, $invoice->status);
        $this->assertEquals(10000.00, (float) $invoice->subtotal);
        $this->assertEquals(1500.00, (float) $invoice->tax_total);
        $this->assertEquals(11500.00, (float) $invoice->total);
        $this->assertEquals(11500.00, (float) $invoice->balance_due);

        // 2. Issue / send invoice -> posts balanced journal entry.
        $this->actingAs($manager)
            ->post("/finance/invoices/{$invoice->id}/send")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Sent, $invoice->status);
        $this->assertNotNull($invoice->journal_entry_id);

        $issueJournal = FinanceJournalEntry::query()->with('lines')->findOrFail($invoice->journal_entry_id);
        $this->assertEquals(11500.00, (float) $issueJournal->total_debit);
        $this->assertEquals(11500.00, (float) $issueJournal->total_credit);
        $this->assertCount(3, $issueJournal->lines);

        // 3. Partial payment (5,000 ETB).
        $this->actingAs($manager)
            ->post("/finance/invoices/{$invoice->id}/payments", [
                'payment_date' => now()->toDateString(),
                'amount' => 5000,
                'payment_method' => 'bank_transfer',
                'reference' => 'CBE-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->status);
        $this->assertEquals(5000.00, (float) $invoice->amount_paid);
        $this->assertEquals(6500.00, (float) $invoice->balance_due);

        // 4. Missing reference is rejected.
        $this->actingAs($manager)
            ->post("/finance/invoices/{$invoice->id}/payments", [
                'payment_date' => now()->toDateString(),
                'amount' => 1000,
                'payment_method' => 'cash',
            ])
            ->assertSessionHasErrors('reference');

        // 5. Overpayment (7,000 > 6,500) is rejected.
        $this->actingAs($manager)
            ->post("/finance/invoices/{$invoice->id}/payments", [
                'payment_date' => now()->toDateString(),
                'amount' => 7000,
                'payment_method' => 'cash',
                'reference' => 'CASH-OVER-01',
            ])
            ->assertSessionHasErrors('amount');

        // 5. Final payment (6,500 ETB) settles invoice.
        $this->actingAs($manager)
            ->post("/finance/invoices/{$invoice->id}/payments", [
                'payment_date' => now()->toDateString(),
                'amount' => 6500,
                'payment_method' => 'mobile_money',
                'reference' => 'TELEBIRR-99',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertEquals(11500.00, (float) $invoice->amount_paid);
        $this->assertEquals(0.00, (float) $invoice->balance_due);
        $this->assertSame(3, FinanceJournalEntry::query()->count());
    }

    public function test_voiding_sent_invoice_reverses_journal_and_closed_period_blocks_posting(): void
    {
        $manager = $this->userWithPermissions([
            'finance_invoices.view',
            'finance_invoices.create',
            'finance_invoices.send',
            'finance_invoices.void',
        ]);

        $customer = $this->customer();

        $this->actingAs($manager)
            ->post('/finance/invoices', [
                'customer_id' => $customer->id,
                'issue_date' => now()->toDateString(),
                'due_date' => now()->addDays(15)->toDateString(),
                'items' => [
                    ['description' => 'Consulting', 'quantity' => 1, 'unit_price' => 2000],
                ],
            ])
            ->assertRedirect();

        $invoice = FinanceInvoice::query()->firstOrFail();

        $this->actingAs($manager)->post("/finance/invoices/{$invoice->id}/send")->assertRedirect();
        $this->assertSame(1, FinanceJournalEntry::query()->count());

        // Voiding posts a reversing journal entry.
        $this->actingAs($manager)
            ->post("/finance/invoices/{$invoice->id}/void", ['reason' => 'Duplicate billing'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Void, $invoice->status);
        $this->assertEquals(0.00, (float) $invoice->balance_due);
        $this->assertSame(2, FinanceJournalEntry::query()->count());

        // Create a draft invoice backdated into a period that is still open, then close only that period.
        // Today's period stays open so the finance setup guard does not intercept the requests below.
        $backdated = now()->subMonthNoOverflow()->toDateString();

        $this->actingAs($manager)
            ->post('/finance/invoices', [
                'customer_id' => $customer->id,
                'issue_date' => $backdated,
                'due_date' => now()->addDays(15)->toDateString(),
                'items' => [
                    ['description' => 'Blocked', 'quantity' => 1, 'unit_price' => 1000],
                ],
            ])
            ->assertRedirect();

        $blockedInvoice = FinanceInvoice::query()->latest('id')->firstOrFail();

        // Closing the backdated invoice's fiscal period blocks both creating new invoices in that
        // date range and posting existing drafts whose journal date falls in it.
        FinanceFiscalPeriod::query()
            ->whereDate('starts_on', '<=', $backdated)
            ->whereDate('ends_on', '>=', $backdated)
            ->firstOrFail()
            ->update([
                'status' => FiscalPeriodStatus::Closed->value,
                'closed_at' => now(),
            ]);

        $this->actingAs($manager)
            ->post('/finance/invoices', [
                'customer_id' => $customer->id,
                'issue_date' => $backdated,
                'due_date' => now()->addDays(15)->toDateString(),
                'items' => [
                    ['description' => 'Blocked on Create', 'quantity' => 1, 'unit_price' => 1000],
                ],
            ])
            ->assertSessionHasErrors('issue_date');

        $this->actingAs($manager)
            ->post("/finance/invoices/{$blockedInvoice->id}/send")
            ->assertSessionHasErrors('date');
    }

    public function test_opportunity_with_products_prefills_invoice_and_supports_discounts(): void
    {
        $manager = $this->userWithPermissions([
            'finance_invoices.view',
            'finance_invoices.create',
        ]);

        $customer = $this->customer();
        $product = Product::factory()->create([
            'sku' => 'ERP-LIC',
            'name' => 'ERP Annual License',
            'unit_price' => 10000,
            'currency' => 'ETB',
            'is_active' => true,
        ]);

        $stage = PipelineStage::query()->create([
            'slug' => 'closed-won',
            'name' => 'Closed Won',
            'default_probability' => 100,
            'sort_order' => 1,
            'is_won' => true,
            'is_active' => true,
        ]);

        $opportunity = Opportunity::factory()->create([
            'customer_id' => $customer->id,
            'pipeline_stage_id' => $stage->id,
            'name' => 'Addis Tech ERP Deal',
            'currency' => 'ETB',
            'estimated_amount' => 19000,
        ]);

        OpportunityLineItem::query()->create([
            'opportunity_id' => $opportunity->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'product_sku' => $product->sku,
            'description' => '12-month enterprise license',
            'quantity' => 2,
            'unit_price' => 10000,
            'discount_amount' => 1000,
            'line_total' => 19000,
            'currency' => 'ETB',
            'currency_code' => 'ETB',
            'sort_order' => 0,
        ]);

        $this->actingAs($manager)
            ->get("/finance/invoices/create?opportunity_id={$opportunity->id}")
            ->assertOk();

        $this->actingAs($manager)
            ->post('/finance/invoices', [
                'customer_id' => $customer->id,
                'opportunity_id' => $opportunity->id,
                'issue_date' => now()->toDateString(),
                'due_date' => now()->addDays(30)->toDateString(),
                'currency' => 'ETB',
                'items' => [
                    [
                        'product_id' => $product->id,
                        'description' => 'ERP Annual License — 12-month enterprise license',
                        'quantity' => 2,
                        'unit_price' => 10000,
                        'discount_amount' => 1000,
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $invoice = FinanceInvoice::query()->with('items')->latest('id')->firstOrFail();
        $this->assertSame($opportunity->id, $invoice->opportunity_id);
        $this->assertEquals(19000.00, (float) $invoice->subtotal);
        $this->assertEquals(19000.00, (float) $invoice->total);
        $this->assertSame($product->id, $invoice->items->first()->product_id);
        $this->assertEquals(1000.00, (float) $invoice->items->first()->discount_amount);

        // Non-won opportunity must be excluded from options and rejected on invoice creation
        $openStage = PipelineStage::query()->create([
            'slug' => 'proposal',
            'name' => 'Proposal',
            'default_probability' => 50,
            'sort_order' => 0,
            'is_won' => false,
            'is_lost' => false,
            'is_active' => true,
        ]);

        $openOpportunity = Opportunity::factory()->create([
            'customer_id' => $customer->id,
            'pipeline_stage_id' => $openStage->id,
            'opportunity_status' => 'open',
            'name' => 'Unwon Proposal Deal',
            'currency' => 'ETB',
            'estimated_amount' => 5000,
        ]);

        $this->actingAs($manager)
            ->get('/finance/invoices/create')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('opportunities', 1)
                ->where('opportunities.0.id', $opportunity->id)
            );

        $this->actingAs($manager)
            ->post('/finance/invoices', [
                'customer_id' => $customer->id,
                'opportunity_id' => $openOpportunity->id,
                'issue_date' => now()->toDateString(),
                'due_date' => now()->addDays(15)->toDateString(),
                'currency' => 'ETB',
                'items' => [
                    [
                        'description' => 'Should be blocked',
                        'quantity' => 1,
                        'unit_price' => 5000,
                    ],
                ],
            ])
            ->assertSessionHasErrors('opportunity_id');
    }
}
