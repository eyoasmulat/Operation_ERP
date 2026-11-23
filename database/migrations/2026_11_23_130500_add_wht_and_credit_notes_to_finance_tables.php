<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finance_payments', function (Blueprint $table): void {
            $table->decimal('withholding_amount', 15, 2)->default(0)->after('amount');
            $table->string('withholding_reference', 120)->nullable()->after('reference');
        });

        Schema::table('finance_invoices', function (Blueprint $table): void {
            $table->decimal('credited_total', 15, 2)->default(0)->after('amount_paid');
        });

        Schema::create('finance_credit_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('credit_note_number', 40)->unique();
            $table->foreignId('invoice_id')->constrained('finance_invoices')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->date('issue_date');
            $table->char('currency', 3)->default('ETB');
            $table->decimal('subtotal', 15, 2);
            $table->decimal('tax_total', 15, 2)->default(0);
            $table->decimal('total', 15, 2);
            $table->text('reason');
            $table->foreignId('revenue_account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
            $table->foreignId('tax_account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('finance_journal_entries')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('invoice_id', 'finance_credit_notes_invoice_idx');
            $table->index('customer_id', 'finance_credit_notes_customer_idx');
        });

        // Ensure 1150 — Withholding Tax Receivable (Asset) exists for AR WHT deductions.
        if (! DB::table('finance_accounts')->where('code', '1150')->exists()) {
            DB::table('finance_accounts')->insert([
                'code' => '1150',
                'name' => 'Withholding Tax Receivable',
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
        Schema::dropIfExists('finance_credit_notes');

        Schema::table('finance_invoices', function (Blueprint $table): void {
            $table->dropColumn('credited_total');
        });

        Schema::table('finance_payments', function (Blueprint $table): void {
            $table->dropColumn(['withholding_amount', 'withholding_reference']);
        });
    }
};
