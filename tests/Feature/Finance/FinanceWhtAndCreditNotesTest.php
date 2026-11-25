<?php

namespace Tests\Feature\Finance;

use App\Enums\Finance\InvoiceStatus;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\FinanceAccount;
use App\Models\FinanceCreditNote;
use App\Models\FinanceTaxRate;
use App\Models\Organization;
use App\Services\Finance\FinanceInvoiceService;
use App\Services\Finance\FinanceReportService;
use Database\Seeders\FinanceFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FinanceWhtAndCreditNotesTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->seed(FinanceFoundationSeeder::class);
    }

    public function test_payment_with_ethiopian_wht_posts_three_line_balanced_journal_and_settles_ar(): void
    {
        $user = $this->userWithPermissions([
            'finance_invoices.view',
            'finance_invoices.create',
            'finance_invoices.send',
            'finance_invoices.record_payment',
        ]);

        $org = Organization::factory()->create(['name' => 'Ethio Telecom Partner']);
        $customer = Customer::factory()->create(['organization_id' => $org->id, 'contact_id' => null]);
        $vat = FinanceTaxRate::query()->where('code', 'VAT15')->firstOrFail();
        $cash = FinanceAccount::query()->where('code', '1000')->firstOrFail();

        /** @var FinanceInvoiceService $service */
        $service = app(FinanceInvoiceService::class);
        $invoice = $service->createDraft([
            'customer_id' => $customer->id,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(15)->toDateString(),
            'currency' => 'ETB',
            'items' => [
                [
                    'description' => 'Software Development Retainer',
                    'quantity' => 1,
                    'unit_price' => 1000.00,
                    'tax_rate_id' => $vat->id,
                ],
            ],
        ], $user);

        // Total = 1,000 + 150 VAT = 1,150 ETB
        $service->send($invoice, $user);

        // WHT > 0 requires a WHT certificate reference
        $this->actingAs($user)
            ->post("/finance/invoices/{$invoice->id}/payments", [
                'payment_date' => now()->toDateString(),
                'amount' => 1130.00,
                'withholding_amount' => 20.00,
                'payment_method' => 'bank_transfer',
                'deposit_account_id' => $cash->id,
                'reference' => 'CBE-FT-9901',
            ])
            ->assertSessionHasErrors('withholding_reference');

        // Record payment: Cash 1,130 + 2% WHT 20 = 1,150 settled
        $this->actingAs($user)
            ->post("/finance/invoices/{$invoice->id}/payments", [
                'payment_date' => now()->toDateString(),
                'amount' => 1130.00,
                'withholding_amount' => 20.00,
                'withholding_reference' => 'WHT-CERT-2026-001',
                'payment_method' => 'bank_transfer',
                'deposit_account_id' => $cash->id,
                'reference' => 'CBE-FT-9901',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertEqualsWithDelta(1150.00, (float) $invoice->amount_paid, 0.01);
        $this->assertEqualsWithDelta(0.00, (float) $invoice->balance_due, 0.01);

        // Verify Trial Balance: Cash = 1130 DR, WHT Receivable (1150) = 20 DR, AR (1100) = 0, Revenue = 1000 CR, VAT = 150 CR
        $tb = app(FinanceReportService::class)->trialBalance();
        $this->assertTrue($tb['is_balanced']);
        $byCode = collect($tb['rows'])->keyBy('code');
        $this->assertEqualsWithDelta(1130.00, $byCode['1000']['debit_balance'], 0.01);
        $this->assertEqualsWithDelta(20.00, $byCode['1150']['debit_balance'], 0.01);
        $this->assertEqualsWithDelta(0.00, $byCode['1100']['debit_balance'], 0.01);

        // Verify explicit finance_journal_entry.posted audit rows exist with lines snapshot
        $postedAudits = AuditLog::query()->where('event', 'finance_journal_entry.posted')->get();
        $this->assertCount(2, $postedAudits);
    }

    public function test_credit_note_reduces_ar_reverses_revenue_and_tax_and_blocks_voiding(): void
    {
        $user = $this->userWithPermissions([
            'finance_invoices.view',
            'finance_invoices.create',
            'finance_invoices.send',
            'finance_invoices.void',
        ]);

        $org = Organization::factory()->create(['name' => 'Addis Cloud Corp']);
        $customer = Customer::factory()->create(['organization_id' => $org->id, 'contact_id' => null]);
        $vat = FinanceTaxRate::query()->where('code', 'VAT15')->firstOrFail();

        /** @var FinanceInvoiceService $service */
        $service = app(FinanceInvoiceService::class);
        $invoice = $service->createDraft([
            'customer_id' => $customer->id,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'currency' => 'ETB',
            'items' => [
                [
                    'description' => 'Annual License',
                    'quantity' => 1,
                    'unit_price' => 2000.00,
                    'tax_rate_id' => $vat->id,
                ],
            ],
        ], $user);

        // Total = 2,000 + 300 VAT = 2,300 ETB
        $service->send($invoice, $user);

        // Issue partial Credit Note for 500 + 75 VAT = 575 ETB
        $this->actingAs($user)
            ->post("/finance/invoices/{$invoice->id}/credit-notes", [
                'issue_date' => now()->toDateString(),
                'subtotal' => 500.00,
                'tax_total' => 75.00,
                'reason' => 'Scope adjustment discount',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $cn = FinanceCreditNote::query()->firstOrFail();
        $this->assertStringStartsWith('CN-', $cn->credit_note_number);
        $this->assertEqualsWithDelta(575.00, (float) $cn->total, 0.01);

        $invoice->refresh();
        $this->assertEqualsWithDelta(575.00, (float) $invoice->credited_total, 0.01);
        $this->assertEqualsWithDelta(1725.00, (float) $invoice->balance_due, 0.01);
        $this->assertSame(InvoiceStatus::Sent, $invoice->status);

        // Invoice with credit note cannot be voided
        $this->actingAs($user)
            ->post("/finance/invoices/{$invoice->id}/void", ['reason' => 'Attempt void'])
            ->assertForbidden();

        // Trial balance reflects net Revenue 1,500 CR, net VAT 225 CR, net AR 1,725 DR
        $tb = app(FinanceReportService::class)->trialBalance();
        $this->assertTrue($tb['is_balanced']);
        $byCode = collect($tb['rows'])->keyBy('code');
        $this->assertEqualsWithDelta(1725.00, $byCode['1100']['debit_balance'], 0.01);
        $this->assertEqualsWithDelta(1500.00, $byCode['4000']['credit_balance'], 0.01);
        $this->assertEqualsWithDelta(225.00, $byCode['2100']['credit_balance'], 0.01);

        // Credit note audit event recorded
        $this->assertTrue(
            AuditLog::query()->where('event', 'finance_credit_note.issued')->exists(),
        );
    }
}
