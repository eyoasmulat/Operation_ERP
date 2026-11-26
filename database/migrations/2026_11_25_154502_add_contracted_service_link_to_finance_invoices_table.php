<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finance_invoices', function (Blueprint $table): void {
            $table->foreignId('contracted_service_id')
                ->nullable()
                ->after('opportunity_id')
                ->constrained('contracted_services')
                ->nullOnDelete();
            $table->string('billing_period_key', 32)
                ->nullable()
                ->after('contracted_service_id');

            $table->unique(['contracted_service_id', 'billing_period_key'], 'fin_invoices_service_period_unique');
        });
    }

    public function down(): void
    {
        Schema::table('finance_invoices', function (Blueprint $table): void {
            $table->dropUnique('fin_invoices_service_period_unique');
            $table->dropConstrainedForeignId('contracted_service_id');
            $table->dropColumn('billing_period_key');
        });
    }
};
