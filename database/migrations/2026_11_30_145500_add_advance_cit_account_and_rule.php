<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        if (Schema::hasTable('finance_accounts')) {
            DB::table('finance_accounts')->updateOrInsert(
                ['code' => '1170'],
                [
                    'name' => 'Advance Corporate Income Tax Receivable',
                    'type' => 'asset',
                    'normal_balance' => 'debit',
                    'currency' => 'ETB',
                    'is_system' => true,
                    'is_cash_account' => false,
                    'is_active' => true,
                    'description' => 'Quarterly advance Corporate Income Tax installments paid during the fiscal year (credited against annual CIT/MAT).',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }

        if (Schema::hasTable('finance_tax_rules')) {
            $advAccountId = DB::table('finance_accounts')->where('code', '1170')->value('id');

            DB::table('finance_tax_rules')->updateOrInsert(
                ['code' => 'ET-CIT-ADV-QTR'],
                [
                    'name' => 'Quarterly Advance Corporate Tax (25% of Prior Year)',
                    'tax_category' => 'cit_quarterly_advance',
                    'calculation_basis' => 'prior_year_tax',
                    'rate' => 25.0000,
                    'threshold_amount' => 0.00,
                    'effective_from' => '2025-07-08',
                    'effective_to' => null,
                    'gl_account_id' => $advAccountId,
                    'proclamation_ref' => 'Income Tax (Amendment) Proclamation No. 1395/2025',
                    'is_active' => true,
                    'notes' => '25% of prior fiscal year final CIT/MAT liability payable within 30 days after each quarter-end (exempt in first year of operation).',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('finance_tax_rules')) {
            DB::table('finance_tax_rules')->where('code', 'ET-CIT-ADV-QTR')->delete();
        }
    }
};
