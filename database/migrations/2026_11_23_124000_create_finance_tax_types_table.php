<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_tax_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('is_active', 'finance_tax_types_active_idx');
        });

        Schema::table('finance_tax_rates', function (Blueprint $table): void {
            $table->foreignId('tax_type_id')
                ->nullable()
                ->after('rate')
                ->constrained('finance_tax_types')
                ->restrictOnDelete();
            $table->string('type', 64)->nullable()->change();
        });

        $now = now();
        $starters = [
            ['code' => 'VAT', 'name' => 'Value Added Tax (VAT)', 'legacy' => 'vat'],
            ['code' => 'WITHHOLDING', 'name' => 'Withholding Tax', 'legacy' => 'withholding'],
            ['code' => 'SALES', 'name' => 'Sales Tax', 'legacy' => 'sales'],
            ['code' => 'EXCISE', 'name' => 'Excise Tax', 'legacy' => 'excise'],
            ['code' => 'OTHER', 'name' => 'Other Tax', 'legacy' => 'other'],
        ];

        $legacyMap = [];
        foreach ($starters as $item) {
            $id = DB::table('finance_tax_types')->insertGetId([
                'code' => $item['code'],
                'name' => $item['name'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $legacyMap[$item['legacy']] = ['id' => $id, 'name' => $item['name']];
        }

        $existingRates = DB::table('finance_tax_rates')->get(['id', 'type']);
        foreach ($existingRates as $rate) {
            $key = strtolower((string) $rate->type);
            $matched = $legacyMap[$key] ?? $legacyMap['other'];

            DB::table('finance_tax_rates')
                ->where('id', $rate->id)
                ->update([
                    'tax_type_id' => $matched['id'],
                    'type' => $matched['name'],
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('finance_tax_rates', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('tax_type_id');
        });

        Schema::dropIfExists('finance_tax_types');
    }
};
