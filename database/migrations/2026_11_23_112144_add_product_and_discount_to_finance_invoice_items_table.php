<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finance_invoice_items', function (Blueprint $table): void {
            $table->foreignId('product_id')
                ->nullable()
                ->after('invoice_id')
                ->constrained('products')
                ->nullOnDelete();
            $table->decimal('discount_amount', 15, 2)
                ->default(0)
                ->after('unit_price');
        });
    }

    public function down(): void
    {
        Schema::table('finance_invoice_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('product_id');
            $table->dropColumn('discount_amount');
        });
    }
};
