<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_expenses', function (Blueprint $table): void {
            $table->id();
            $table->string('expense_number', 40)->unique();
            $table->foreignId('employee_profile_id')->nullable()->constrained('employee_profiles')->nullOnDelete();
            $table->foreignId('submitted_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('organizational_unit_id')->nullable()->constrained('organizational_units')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained('finance_cost_centers')->nullOnDelete();
            $table->foreignId('expense_account_id')->nullable()->constrained('finance_accounts')->restrictOnDelete();
            $table->string('title', 180);
            $table->string('category', 64)->default('other');
            $table->date('expense_date');
            $table->decimal('amount', 15, 2);
            $table->char('currency', 3)->default('ETB');
            $table->string('status', 24)->default('submitted');
            $table->string('merchant', 150)->nullable();
            $table->text('description')->nullable();
            $table->string('receipt_path', 255)->nullable();
            $table->string('receipt_name', 255)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_reference', 120)->nullable();
            $table->foreignId('payment_account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
            $table->foreignId('approval_journal_entry_id')->nullable()->constrained('finance_journal_entries')->nullOnDelete();
            $table->foreignId('payment_journal_entry_id')->nullable()->constrained('finance_journal_entries')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'expense_date'], 'finance_expenses_status_date_idx');
            $table->index('submitted_by_user_id', 'finance_expenses_submitter_idx');
            $table->index('organizational_unit_id', 'finance_expenses_unit_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_expenses');
    }
};
