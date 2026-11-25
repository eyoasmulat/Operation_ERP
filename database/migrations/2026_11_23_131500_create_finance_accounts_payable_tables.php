<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_vendors', function (Blueprint $table): void {
            $table->id();
            $table->string('vendor_number', 40)->unique();
            $table->string('name', 180);
            $table->string('tax_id', 64)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('phone', 50)->nullable();
            $table->text('address')->nullable();
            $table->foreignId('default_expense_account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
            $table->unsignedSmallInteger('payment_terms_days')->default(30);
            $table->char('currency', 3)->default('ETB');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('is_active', 'finance_vendors_active_idx');
            $table->index('name', 'finance_vendors_name_idx');
        });

        Schema::create('finance_bills', function (Blueprint $table): void {
            $table->id();
            $table->string('bill_number', 40)->unique();
            $table->string('vendor_reference', 120)->nullable();
            $table->foreignId('vendor_id')->constrained('finance_vendors')->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained('finance_cost_centers')->nullOnDelete();
            $table->date('bill_date');
            $table->date('due_date');
            $table->string('status', 24)->default('draft');
            $table->char('currency', 3)->default('ETB');
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('tax_total', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('amount_paid', 15, 2)->default(0);
            $table->decimal('balance_due', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('finance_journal_entries')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'due_date'], 'finance_bills_status_due_idx');
            $table->index('vendor_id', 'finance_bills_vendor_idx');
        });

        Schema::create('finance_bill_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bill_id')->constrained('finance_bills')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('description', 255);
            $table->decimal('quantity', 12, 2)->default(1);
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->foreignId('tax_rate_id')->nullable()->constrained('finance_tax_rates')->nullOnDelete();
            $table->decimal('tax_rate_snapshot', 8, 4)->default(0);
            $table->foreignId('account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
            $table->decimal('line_subtotal', 15, 2)->default(0);
            $table->decimal('line_tax', 15, 2)->default(0);
            $table->decimal('line_total', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('finance_bill_payments', function (Blueprint $table): void {
            $table->id();
            $table->string('payment_number', 40)->unique();
            $table->foreignId('bill_id')->constrained('finance_bills')->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained('finance_vendors')->restrictOnDelete();
            $table->date('payment_date');
            $table->decimal('amount', 15, 2);
            $table->decimal('withholding_amount', 15, 2)->default(0);
            $table->char('currency', 3)->default('ETB');
            $table->string('payment_method', 32);
            $table->string('reference', 120);
            $table->string('withholding_reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('payment_account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('finance_journal_entries')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('bill_id', 'finance_bill_payments_bill_idx');
            $table->index('vendor_id', 'finance_bill_payments_vendor_idx');
        });

        // Ensure 1160 — Input VAT Receivable (Asset) exists for VAT paid on vendor bills.
        if (! DB::table('finance_accounts')->where('code', '1160')->exists()) {
            DB::table('finance_accounts')->insert([
                'code' => '1160',
                'name' => 'Input VAT Receivable',
                'type' => 'asset',
                'normal_balance' => 'debit',
                'currency' => 'ETB',
                'is_system' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_bill_payments');
        Schema::dropIfExists('finance_bill_items');
        Schema::dropIfExists('finance_bills');
        Schema::dropIfExists('finance_vendors');
    }
};
