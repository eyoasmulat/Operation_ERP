<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_cost_center_budgets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cost_center_id')->constrained('finance_cost_centers')->cascadeOnDelete();
            $table->foreignId('fiscal_period_id')->constrained('finance_fiscal_periods')->cascadeOnDelete();
            $table->decimal('budget_amount', 15, 2);
            $table->string('currency', 3)->default('ETB');
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['cost_center_id', 'fiscal_period_id'], 'fin_cc_budgets_cc_period_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_cost_center_budgets');
    }
};
