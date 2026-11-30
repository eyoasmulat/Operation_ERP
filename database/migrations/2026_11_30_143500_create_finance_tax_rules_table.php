<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_tax_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name', 200);
            $table->string('tax_category', 40);
            $table->string('calculation_basis', 40)->default('transaction_subtotal');
            $table->decimal('rate', 8, 4)->default(0);
            $table->decimal('threshold_amount', 18, 2)->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('gl_account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
            $table->string('proclamation_ref', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tax_category', 'is_active', 'effective_from', 'effective_to'], 'finance_tax_rules_lookup_idx');
        });

        // Seed Ethiopia 2025/2026 baseline rules (Proclamation 1341/2024 & 1395/2025)
        $vatPayableId = DB::table('finance_accounts')->where('code', '2100')->value('id');
        $whtPayableId = DB::table('finance_accounts')->where('code', '2150')->value('id');
        $now = now();

        $rules = [
            [
                'code' => 'ET-VAT-STD',
                'name' => 'Standard VAT (15%)',
                'tax_category' => 'vat',
                'calculation_basis' => 'vat_net',
                'rate' => 15.0000,
                'threshold_amount' => 2000000.00,
                'effective_from' => '2024-07-08',
                'effective_to' => null,
                'gl_account_id' => $vatPayableId,
                'proclamation_ref' => 'VAT Proclamation No. 1341/2024',
                'is_active' => true,
                'notes' => 'Standard 15% VAT. Mandatory registration threshold ETB 2,000,000 over 12 months.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'ET-WHT-GOODS',
                'name' => 'Withholding Tax — Supply of Goods (3%)',
                'tax_category' => 'wht_goods',
                'calculation_basis' => 'transaction_subtotal',
                'rate' => 3.0000,
                'threshold_amount' => 20000.00,
                'effective_from' => '2025-07-08',
                'effective_to' => null,
                'gl_account_id' => $whtPayableId,
                'proclamation_ref' => 'Income Tax (Amendment) Proclamation No. 1395/2025',
                'is_active' => true,
                'notes' => '3% WHT on domestic supply of goods at or above ETB 20,000 with valid TIN & license.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'ET-WHT-SERVICES',
                'name' => 'Withholding Tax — Provision of Services (3%)',
                'tax_category' => 'wht_services',
                'calculation_basis' => 'transaction_subtotal',
                'rate' => 3.0000,
                'threshold_amount' => 10000.00,
                'effective_from' => '2025-07-08',
                'effective_to' => null,
                'gl_account_id' => $whtPayableId,
                'proclamation_ref' => 'Income Tax (Amendment) Proclamation No. 1395/2025',
                'is_active' => true,
                'notes' => '3% WHT on domestic services at or above ETB 10,000 with valid TIN & license.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'ET-WHT-NOTIN',
                'name' => 'Withholding Tax — No TIN / License (30%)',
                'tax_category' => 'wht_no_tin',
                'calculation_basis' => 'transaction_subtotal',
                'rate' => 30.0000,
                'threshold_amount' => 0.00,
                'effective_from' => '2025-07-08',
                'effective_to' => null,
                'gl_account_id' => $whtPayableId,
                'proclamation_ref' => 'Income Tax (Amendment) Proclamation No. 1395/2025',
                'is_active' => true,
                'notes' => 'Punitive 30% withholding rate when supplier fails to present valid TIN and business license.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'ET-CIT-STD',
                'name' => 'Corporate Income Tax (30%)',
                'tax_category' => 'cit',
                'calculation_basis' => 'net_profit',
                'rate' => 30.0000,
                'threshold_amount' => 0.00,
                'effective_from' => '2025-07-08',
                'effective_to' => null,
                'gl_account_id' => null,
                'proclamation_ref' => 'Income Tax (Amendment) Proclamation No. 1395/2025',
                'is_active' => true,
                'notes' => '30% standard Corporate Income Tax on net taxable profit.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'ET-MAT-MIN',
                'name' => 'Minimum Alternative Tax (2.5% Turnover)',
                'tax_category' => 'mat',
                'calculation_basis' => 'gross_turnover',
                'rate' => 2.5000,
                'threshold_amount' => 0.00,
                'effective_from' => '2025-07-08',
                'effective_to' => null,
                'gl_account_id' => null,
                'proclamation_ref' => 'Income Tax (Amendment) Proclamation No. 1395/2025',
                'is_active' => true,
                'notes' => 'Minimum Alternative Tax floor of 2.5% of gross turnover when regular CIT is lower.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        foreach ($rules as $rule) {
            DB::table('finance_tax_rules')->updateOrInsert(['code' => $rule['code']], $rule);
        }

        // Also ensure WHT3 (3%) exists in finance_tax_rates alongside legacy rates
        $whtTypeId = DB::table('finance_tax_types')->where('code', 'WITHHOLDING')->value('id');
        if ($whtTypeId !== null && $whtPayableId !== null) {
            DB::table('finance_tax_rates')->updateOrInsert(
                ['code' => 'WHT3'],
                [
                    'name' => 'Withholding Tax (3%)',
                    'rate' => 3.0000,
                    'tax_type_id' => $whtTypeId,
                    'type' => 'Withholding Tax',
                    'is_inclusive' => false,
                    'tax_account_id' => $whtPayableId,
                    'is_default' => false,
                    'is_active' => true,
                    'description' => 'Ethiopia 3% domestic WHT (Proclamation No. 1395/2025).',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_tax_rules');
    }
};
