<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finance_fiscal_years', function (Blueprint $table): void {
            if (! Schema::hasColumn('finance_fiscal_years', 'legacy_gross_turnover')) {
                $table->decimal('legacy_gross_turnover', 18, 2)->nullable()->after('status');
            }
            if (! Schema::hasColumn('finance_fiscal_years', 'legacy_final_tax_amount')) {
                $table->decimal('legacy_final_tax_amount', 18, 2)->nullable()->after('legacy_gross_turnover');
            }
        });

        Schema::create('finance_import_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('batch_number', 40)->unique();
            $table->string('import_type', 40);
            $table->string('original_filename', 255);
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);
            $table->string('status', 24)->default('previewed');
            $table->json('payload_json');
            $table->timestamp('committed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['import_type', 'status'], 'finance_import_batches_type_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_import_batches');

        Schema::table('finance_fiscal_years', function (Blueprint $table): void {
            if (Schema::hasColumn('finance_fiscal_years', 'legacy_final_tax_amount')) {
                $table->dropColumn('legacy_final_tax_amount');
            }
            if (Schema::hasColumn('finance_fiscal_years', 'legacy_gross_turnover')) {
                $table->dropColumn('legacy_gross_turnover');
            }
        });
    }
};
