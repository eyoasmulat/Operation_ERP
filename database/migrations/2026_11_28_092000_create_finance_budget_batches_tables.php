<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_budget_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('budget_number', 40)->unique();
            $table->string('name', 255);
            $table->foreignId('fiscal_year_id')->nullable()->constrained('finance_fiscal_years')->nullOnDelete();
            $table->unsignedSmallInteger('duration_months')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('currency', 3)->default('ETB');
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->string('status', 20)->default('draft');
            $table->text('notes')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'starts_on', 'ends_on'], 'fin_budget_batches_status_dates_idx');
            $table->index(['fiscal_year_id', 'status'], 'fin_budget_batches_fy_status_idx');
        });

        Schema::create('finance_budget_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('budget_batch_id')->constrained('finance_budget_batches')->cascadeOnDelete();
            $table->foreignId('cost_center_id')->constrained('finance_cost_centers')->restrictOnDelete();
            $table->decimal('budget_amount', 15, 2);
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['budget_batch_id', 'cost_center_id'], 'fin_budget_alloc_batch_cc_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_budget_allocations');
        Schema::dropIfExists('finance_budget_batches');
    }
};
