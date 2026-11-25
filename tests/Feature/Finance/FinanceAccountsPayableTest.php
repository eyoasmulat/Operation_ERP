<?php

namespace Tests\Feature\Finance;

use App\Enums\Finance\BillStatus;
use App\Models\FinanceAccount;
use App\Models\FinanceBill;
use App\Models\FinanceTaxRate;
use App\Models\FinanceVendor;
use App\Services\Finance\FinanceReportService;
use Database\Seeders\FinanceFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FinanceAccountsPayableTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->seed(FinanceFoundationSeeder::class);
    }

    public function test_vendor_bill_lifecycle_with_input_vat_and_wht_payout_posts_balanced_ledger(): void
    {
        $user = $this->userWithPermissions([
            'finance_payables.view',
            'finance_payables.create',
            'finance_payables.update',
            'finance_payables.post',
            'finance_payables.pay',
            'finance_payables.void',
        ]);

        $this->actingAs($user)->get('/finance/vendors')->assertOk();
        $this->actingAs($user)->get('/finance/bills')->assertOk();
        $this->actingAs($user)->get('/finance/bills/create')->assertOk();

        // 1. Create Vendor
        $this->actingAs($user)
            ->post('/finance/vendors', [
                'name' => 'AWS Cloud Services',
                'tax_id' => '0099887766',
                'email' => 'billing@aws.example',
                'payment_terms_days' => 15,
                'currency' => 'ETB',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $vendor = FinanceVendor::query()->where('name', 'AWS Cloud Services')->firstOrFail();
        $this->assertStringStartsWith('VND-', $vendor->vendor_number);

        $vat = FinanceTaxRate::query()->where('code', 'VAT15')->firstOrFail();
        $cash = FinanceAccount::query()->where('code', '1000')->firstOrFail();

        // 2. Create Draft Vendor Bill (2,000 + 15% VAT 300 = 2,300 ETB)
        $this->actingAs($user)
            ->post('/finance/bills', [
                'vendor_id' => $vendor->id,
                'vendor_reference' => 'AWS-INV-2026-11',
                'bill_date' => now()->toDateString(),
                'due_date' => now()->addDays(15)->toDateString(),
                'currency' => 'ETB',
                'items' => [
                    [
                        'description' => 'EC2 & RDS Hosting',
                        'quantity' => 1,
                        'unit_price' => 2000.00,
                        'tax_rate_id' => $vat->id,
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $bill = FinanceBill::query()->firstOrFail();
        $this->assertSame(BillStatus::Draft, $bill->status);
        $this->assertEqualsWithDelta(2300.00, (float) $bill->total, 0.01);

        // 3. Post Bill -> DR 5000 Expense 2000, DR 1160 Input VAT 300, CR 2000 AP 2300
        $this->actingAs($user)
            ->post("/finance/bills/{$bill->id}/post")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $bill->refresh();
        $this->assertSame(BillStatus::Posted, $bill->status);
        $this->assertNotNull($bill->journal_entry_id);

        // AP Aging shows 2,300 current
        $apAging = app(FinanceReportService::class)->apAging();
        $this->assertSame(1, $apAging['totals']['open_bill_count']);
        $this->assertEqualsWithDelta(2300.00, $apAging['totals']['current'], 0.01);

        // 4. Pay Bill with 2% WHT on subtotal (40 ETB) -> Cash out 2,260 + WHT Payable 40 = 2,300 AP settled
        $this->actingAs($user)
            ->post("/finance/bills/{$bill->id}/payments", [
                'payment_date' => now()->toDateString(),
                'amount' => 2260.00,
                'withholding_amount' => 40.00,
                'withholding_reference' => 'WHT-OUT-2026-001',
                'payment_method' => 'bank_transfer',
                'payment_account_id' => $cash->id,
                'reference' => 'CBE-OUT-8812',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $bill->refresh();
        $this->assertSame(BillStatus::Paid, $bill->status);
        $this->assertEqualsWithDelta(0.00, (float) $bill->balance_due, 0.01);

        // Verify Trial Balance
        $tb = app(FinanceReportService::class)->trialBalance();
        $this->assertTrue($tb['is_balanced']);
        $byCode = collect($tb['rows'])->keyBy('code');
        $this->assertEqualsWithDelta(2000.00, $byCode['5000']['debit_balance'], 0.01);
        $this->assertEqualsWithDelta(300.00, $byCode['1160']['debit_balance'], 0.01);
        $this->assertEqualsWithDelta(0.00, $byCode['2000']['credit_balance'], 0.01);
        $this->assertEqualsWithDelta(40.00, $byCode['2150']['credit_balance'], 0.01);
        $this->assertEqualsWithDelta(2260.00, $byCode['1000']['credit_balance'], 0.01);

        // Paid bill cannot be voided
        $this->actingAs($user)
            ->post("/finance/bills/{$bill->id}/void", ['reason' => 'Try void'])
            ->assertForbidden();
    }

    public function test_unpaid_posted_bill_can_be_voided_and_reverses_ledger(): void
    {
        $user = $this->userWithPermissions([
            'finance_payables.view',
            'finance_payables.create',
            'finance_payables.post',
            'finance_payables.void',
        ]);

        $this->actingAs($user)->post('/finance/vendors', ['name' => 'Office Landlord'])->assertRedirect();
        $vendor = FinanceVendor::query()->firstOrFail();

        $this->actingAs($user)->post('/finance/bills', [
            'vendor_id' => $vendor->id,
            'bill_date' => now()->toDateString(),
            'due_date' => now()->addDays(10)->toDateString(),
            'items' => [
                ['description' => 'Office Rent', 'quantity' => 1, 'unit_price' => 5000],
            ],
        ])->assertRedirect();

        $bill = FinanceBill::query()->firstOrFail();
        $this->actingAs($user)->post("/finance/bills/{$bill->id}/post")->assertRedirect();

        $this->actingAs($user)
            ->post("/finance/bills/{$bill->id}/void", ['reason' => 'Duplicate entry'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $bill->refresh();
        $this->assertSame(BillStatus::Void, $bill->status);
        $this->assertEqualsWithDelta(0.00, (float) $bill->balance_due, 0.01);

        // Trial balance nets to 0 across all accounts
        $tb = app(FinanceReportService::class)->trialBalance();
        $this->assertTrue($tb['is_balanced']);
        $this->assertEqualsWithDelta(0.00, $tb['total_debit_balance'], 0.01);
    }
}
