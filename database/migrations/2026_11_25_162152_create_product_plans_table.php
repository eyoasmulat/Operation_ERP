<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('code', 40)->nullable();
            $table->string('billing_cycle', 20)->default('monthly');
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->string('currency', 3)->default('ETB');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'name'], 'product_plans_product_name_unique');
            $table->index(['product_id', 'is_active', 'sort_order'], 'product_plans_active_order_idx');
        });

        Schema::table('contracted_services', function (Blueprint $table): void {
            $table->foreignId('product_plan_id')
                ->nullable()
                ->after('product_id')
                ->constrained('product_plans')
                ->nullOnDelete();
            $table->string('plan_name', 100)
                ->nullable()
                ->after('product_plan_id');
        });
    }

    public function down(): void
    {
        Schema::table('contracted_services', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('product_plan_id');
            $table->dropColumn('plan_name');
        });

        Schema::dropIfExists('product_plans');
    }
};
