<?php

namespace Tests\Feature\Finance;

use App\Authorization\DataScope;
use App\Enums\CustomerPartyType;
use App\Models\Customer;
use App\Models\FinanceAccount;
use App\Models\FinanceBill;
use App\Models\FinanceFiscalYear;
use App\Models\FinanceImportBatch;
use App\Models\FinanceInvoice;
use App\Models\FinanceJournalEntry;
use App\Services\Finance\FinanceTaxRuleService;
use Database\Seeders\FinanceFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FinanceLegacyImportTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->seed(FinanceFoundationSeeder::class);
    }

    public function test_prior_year_legacy_tax_baseline_drives_quarterly_advance_cit_in_new_fiscal_year(): void
    {
        $admin = $this->userWithPermissions(['finance_settings.view', 'finance_settings.manage'], DataScope::All);

        $priorFy = FinanceFiscalYear::query()->where('name', 'FY 2018 EC')->firstOrFail();
        $currentFy = FinanceFiscalYear::query()->where('name', 'FY 2019 EC')->firstOrFail();

        $this->actingAs($admin)->get('/finance/migration-import')->assertOk();

        $this->actingAs($admin)
            ->post('/finance/migration-import/legacy-tax-baseline', [
                'fiscal_year_id' => $priorFy->id,
                'legacy_gross_turnover' => 12000000.00,
                'legacy_final_tax_amount' => 480000.00,
            ])
            ->assertRedirect();

        $priorFy->refresh();
        $this->assertSame('12000000.00', $priorFy->legacy_gross_turnover);
        $this->assertSame('480000.00', $priorFy->legacy_final_tax_amount);

        // Even with zero prior-year ledger entries in Operation ERP, FY 2019 EC now computes 25% of 480,000 = 120,000 per quarter!
        $taxPosition = app(FinanceTaxRuleService::class)->computeTaxPosition(
            $currentFy->starts_on->toDateString(),
            $currentFy->ends_on->toDateString(),
        );

        $qtr = $taxPosition['quarterly_advance'];
        $this->assertNotNull($qtr);
        $this->assertFalse($qtr['is_first_year_exempt']);
        $this->assertSame(480000.0, $qtr['prior_year_binding_tax']);
        $this->assertSame(120000.0, $qtr['quarterly_installment']);
        $this->assertSame(480000.0, $qtr['annual_advance_total']);
    }

    public function test_csv_and_xlsx_templates_download_and_xlsx_round_trips_through_preview(): void
    {
        $admin = $this->userWithPermissions(['finance_settings.view', 'finance_settings.manage'], DataScope::All);

        $csvResp = $this->actingAs($admin)->get('/finance/migration-import/template/accounts?format=csv');
        $csvResp->assertOk();
        $this->assertStringContainsString('code,name,type,normal_balance,is_cash_account,description', $csvResp->streamedContent());

        $xlsxResp = $this->actingAs($admin)->get('/finance/migration-import/template/accounts?format=xlsx');
        $xlsxResp->assertOk();
        $xlsxBinary = $xlsxResp->streamedContent();
        $this->assertNotEmpty($xlsxBinary);

        $tmpPath = tempnam(sys_get_temp_dir(), 'import_xlsx_test_').'.xlsx';
        file_put_contents($tmpPath, $xlsxBinary);

        try {
            $upload = new UploadedFile(
                $tmpPath,
                'accounts-template.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true,
            );

            $this->actingAs($admin)
                ->post('/finance/migration-import/preview', [
                    'import_type' => 'accounts',
                    'file' => $upload,
                ])
                ->assertRedirect();

            $batch = FinanceImportBatch::query()->latest('id')->firstOrFail();
            $this->assertSame('accounts', $batch->import_type);
            $this->assertSame(2, $batch->total_rows);
            $this->assertSame(0, $batch->error_rows);

            $this->actingAs($admin)
                ->post("/finance/migration-import/{$batch->id}/commit")
                ->assertRedirect();

            $createdBank = FinanceAccount::query()->where('code', '1025')->first();
            $this->assertNotNull($createdBank);
            $this->assertTrue($createdBank->is_cash_account);
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_dry_run_preview_blocks_commit_when_validation_errors_exist(): void
    {
        $admin = $this->userWithPermissions(['finance_settings.view', 'finance_settings.manage'], DataScope::All);

        $invalidCsv = implode("\n", [
            'cutover_date,account_code,debit,credit,description',
            '2026-11-10,999999,1000.00,500.00,Invalid account and both debit+credit',
        ]);

        $file = UploadedFile::fake()->createWithContent('bad-opening.csv', $invalidCsv);

        $this->actingAs($admin)
            ->post('/finance/migration-import/preview', [
                'import_type' => 'opening_balances',
                'file' => $file,
            ])
            ->assertRedirect();

        $batch = FinanceImportBatch::query()->latest('id')->firstOrFail();
        $this->assertGreaterThan(0, $batch->error_rows);
        $this->assertSame('previewed', $batch->status);

        $journalCountBefore = FinanceJournalEntry::query()->count();

        $this->actingAs($admin)
            ->post("/finance/migration-import/{$batch->id}/commit")
            ->assertSessionHasErrors('batch');

        $this->assertSame($journalCountBefore, FinanceJournalEntry::query()->count());
        $this->assertSame('previewed', $batch->fresh()->status);
    }

    public function test_opening_balances_invoices_and_bills_import_atomically_into_gl_and_ar_ap(): void
    {
        $admin = $this->userWithPermissions(['finance_settings.view', 'finance_settings.manage'], DataScope::All);

        // 1. Opening Balances with auto-plug to 3000 Owner's Equity
        $openingCsv = implode("\n", [
            'cutover_date,account_code,debit,credit,description',
            '2026-07-10,1000,750000.00,0.00,Legacy Commercial Bank balance',
            '2026-07-10,2000,0.00,150000.00,Legacy unitemized payable control',
        ]);

        $this->actingAs($admin)->post('/finance/migration-import/preview', [
            'import_type' => 'opening_balances',
            'file' => UploadedFile::fake()->createWithContent('opening.csv', $openingCsv),
        ])->assertRedirect();

        $openingBatch = FinanceImportBatch::query()->latest('id')->firstOrFail();
        $this->assertSame(0, $openingBatch->error_rows);
        $this->assertEquals(600000.0, $openingBatch->payload_json['summary']['equity_plug_amount']);

        $this->actingAs($admin)->post("/finance/migration-import/{$openingBatch->id}/commit")->assertRedirect();
        $this->assertSame('committed', $openingBatch->fresh()->status);

        $openingJournal = FinanceJournalEntry::query()
            ->where('reference_type', 'legacy_opening_balance')
            ->where('reference_id', $openingBatch->id)
            ->firstOrFail();
        $this->assertSame('750000.00', $openingJournal->total_debit);
        $this->assertSame('750000.00', $openingJournal->total_credit);

        // 2. Legacy Unpaid Customer Invoice (creates Organization + XOR-valid Organizational Customer + Sent Invoice + GL)
        $invoiceCsv = implode("\n", [
            'legacy_invoice_ref,customer_name,customer_tin,customer_email,issue_date,due_date,description,quantity,unit_price,tax_code,revenue_account_code,currency',
            'OLD-INV-77,Awash Insurance S.C.,0055667788,finance@awashinsurance.com,2026-08-01,2026-08-31,Core Policy Module Cutover Balance,1,200000.00,VAT15,4000,ETB',
        ]);

        $this->actingAs($admin)->post('/finance/migration-import/preview', [
            'import_type' => 'invoices',
            'file' => UploadedFile::fake()->createWithContent('legacy-invoices.csv', $invoiceCsv),
        ])->assertRedirect();

        $invBatch = FinanceImportBatch::query()->latest('id')->firstOrFail();
        $this->assertSame(0, $invBatch->error_rows);
        $this->actingAs($admin)->post("/finance/migration-import/{$invBatch->id}/commit")->assertRedirect();

        $invoice = FinanceInvoice::query()->latest('id')->firstOrFail();
        $this->assertSame('sent', $invoice->status->value);
        $this->assertSame('230000.00', $invoice->total);
        $this->assertSame('230000.00', $invoice->balance_due);

        $customer = Customer::query()->findOrFail($invoice->customer_id);
        $this->assertSame(CustomerPartyType::Organization, $customer->party_type);
        $this->assertNotNull($customer->organization_id);
        $this->assertNull($customer->contact_id);

        // 3. Legacy Unpaid Vendor Bill
        $billCsv = implode("\n", [
            'vendor_reference,vendor_name,vendor_tin,bill_date,due_date,description,quantity,unit_price,tax_code,expense_account_code,currency',
            'VND-BILL-901,Ethio Cloud Hosting PLC,0099887766,2026-08-05,2026-09-04,Dedicated Server Rack Cutover,1,60000.00,VAT15,5000,ETB',
        ]);

        $this->actingAs($admin)->post('/finance/migration-import/preview', [
            'import_type' => 'bills',
            'file' => UploadedFile::fake()->createWithContent('legacy-bills.csv', $billCsv),
        ])->assertRedirect();

        $billBatch = FinanceImportBatch::query()->latest('id')->firstOrFail();
        $this->assertSame(0, $billBatch->error_rows);
        $this->actingAs($admin)->post("/finance/migration-import/{$billBatch->id}/commit")->assertRedirect();

        $bill = FinanceBill::query()->where('vendor_reference', 'VND-BILL-901')->firstOrFail();
        $this->assertSame('posted', $bill->status->value);
        $this->assertSame('69000.00', $bill->total);
        $this->assertNotNull($bill->journal_entry_id);
    }
}
