<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_project_billing_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->decimal('hourly_rate', 15, 2);
            $table->char('currency', 3)->default('ETB');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'user_id'], 'finance_project_billing_rates_unique');
        });

        Schema::create('finance_billed_time_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('time_entry_id')->unique()->constrained('time_entries')->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained('finance_invoices')->cascadeOnDelete();
            $table->foreignId('invoice_item_id')->nullable()->constrained('finance_invoice_items')->nullOnDelete();
            $table->decimal('billed_hours', 10, 2);
            $table->decimal('hourly_rate', 15, 2);
            $table->decimal('billed_amount', 15, 2);
            $table->char('currency', 3)->default('ETB');
            $table->timestamps();

            $table->index('invoice_id', 'finance_billed_time_entries_invoice_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_billed_time_entries');
        Schema::dropIfExists('finance_project_billing_rates');
    }
};
