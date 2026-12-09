<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_product', function (Blueprint $table) {
            $table->foreignId('product_plan_id')
                ->nullable()
                ->after('product_id')
                ->constrained('product_plans')
                ->restrictOnDelete();

            $table->string('plan_name', 100)
                ->nullable()
                ->after('product_plan_id');

            $table->string('description')
                ->nullable()
                ->after('plan_name');

            $table->decimal('quantity', 12, 2)
                ->default(1)
                ->after('description');

            $table->decimal('unit_price', 15, 2)
                ->default(0)
                ->after('quantity');

            $table->decimal('discount_amount', 15, 2)
                ->default(0)
                ->after('unit_price');

            $table->unsignedInteger('sort_order')
                ->default(0)
                ->after('discount_amount');
        });
    }

    public function down(): void
    {
        Schema::table('lead_product', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_plan_id');
            $table->dropColumn(['plan_name', 'description', 'quantity', 'unit_price', 'discount_amount', 'sort_order']);
        });
    }
};
