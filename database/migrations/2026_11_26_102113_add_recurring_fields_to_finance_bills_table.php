<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finance_bills', function (Blueprint $table): void {
            $table->string('billing_cycle', 20)->default('one_time')->after('status');
            $table->date('next_bill_date')->nullable()->after('due_date');
            $table->date('recurring_ends_on')->nullable()->after('next_bill_date');
            $table->boolean('recurring_active')->default(false)->after('recurring_ends_on');
            $table->foreignId('parent_bill_id')
                ->nullable()
                ->after('vendor_id')
                ->constrained('finance_bills')
                ->nullOnDelete();
            $table->string('billing_period_key', 20)->nullable()->after('parent_bill_id');

            $table->index(['billing_cycle', 'recurring_active', 'next_bill_date'], 'finance_bills_recurring_due_idx');
            $table->unique(['parent_bill_id', 'billing_period_key'], 'finance_bills_parent_period_unique');
        });
    }

    public function down(): void
    {
        Schema::table('finance_bills', function (Blueprint $table): void {
            $table->dropUnique('finance_bills_parent_period_unique');
            $table->dropIndex('finance_bills_recurring_due_idx');
            $table->dropConstrainedForeignId('parent_bill_id');
            $table->dropColumn([
                'billing_cycle',
                'next_bill_date',
                'recurring_ends_on',
                'recurring_active',
                'billing_period_key',
            ]);
        });
    }
};
