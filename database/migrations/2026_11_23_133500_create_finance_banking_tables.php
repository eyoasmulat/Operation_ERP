<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('account_code', 32)->unique();
            $table->string('name', 150);
            $table->string('bank_name', 120);
            $table->string('account_number', 64)->nullable();
            $table->string('branch', 120)->nullable();
            $table->foreignId('gl_account_id')->constrained('finance_accounts')->restrictOnDelete();
            $table->char('currency', 3)->default('ETB');
            $table->decimal('opening_balance', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('gl_account_id', 'finance_bank_accounts_gl_idx');
            $table->index('is_active', 'finance_bank_accounts_active_idx');
        });

        Schema::create('finance_bank_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->string('reconciliation_number', 40)->unique();
            $table->foreignId('bank_account_id')->constrained('finance_bank_accounts')->restrictOnDelete();
            $table->date('statement_date');
            $table->decimal('statement_ending_balance', 15, 2);
            $table->decimal('book_balance', 15, 2)->default(0);
            $table->decimal('cleared_balance', 15, 2)->default(0);
            $table->decimal('difference', 15, 2)->default(0);
            $table->string('status', 24)->default('in_progress');
            $table->text('notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['bank_account_id', 'statement_date'], 'finance_bank_reconciliations_acct_date_idx');
        });

        Schema::create('finance_bank_reconciliation_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reconciliation_id')->constrained('finance_bank_reconciliations')->cascadeOnDelete();
            $table->foreignId('journal_line_id')->unique()->constrained('finance_journal_lines')->restrictOnDelete();
            $table->decimal('cleared_amount', 15, 2);
            $table->timestamps();

            $table->index('reconciliation_id', 'finance_bank_rec_lines_rec_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_bank_reconciliation_lines');
        Schema::dropIfExists('finance_bank_reconciliations');
        Schema::dropIfExists('finance_bank_accounts');
    }
};
