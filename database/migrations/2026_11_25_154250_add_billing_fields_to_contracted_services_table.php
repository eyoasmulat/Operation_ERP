<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contracted_services', function (Blueprint $table): void {
            $table->string('billing_cycle', 20)->default('one_time')->after('status');
            $table->decimal('quantity', 12, 2)->default(1)->after('unit_price');
            $table->date('next_billing_date')->nullable()->after('ends_on');
            $table->timestamp('last_billed_at')->nullable()->after('next_billing_date');

            $table->index(['status', 'billing_cycle', 'next_billing_date'], 'contracted_services_billing_due_idx');
        });
    }

    public function down(): void
    {
        Schema::table('contracted_services', function (Blueprint $table): void {
            $table->dropIndex('contracted_services_billing_due_idx');
            $table->dropColumn(['billing_cycle', 'quantity', 'next_billing_date', 'last_billed_at']);
        });
    }
};
