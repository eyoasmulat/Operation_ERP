<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->string('brand', 100)->nullable()->after('description');
            $table->string('model_number', 100)->nullable()->after('brand');
            $table->string('manufacturer', 100)->nullable()->after('model_number');
            $table->decimal('list_price', 15, 4)->nullable()->after('standard_cost');
            $table->text('specifications')->nullable()->after('description');
            $table->string('part_number', 100)->nullable()->after('sku');
            $table->boolean('is_serialized')->default(false)->after('tracking_type');
            $table->boolean('is_consumable')->default(false)->after('is_serialized');

            $table->index('brand');
            $table->index('model_number');
            $table->index('part_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->dropIndex(['brand']);
            $table->dropIndex(['model_number']);
            $table->dropIndex(['part_number']);

            $table->dropColumn([
                'brand',
                'model_number',
                'manufacturer',
                'list_price',
                'specifications',
                'part_number',
                'is_serialized',
                'is_consumable',
            ]);
        });
    }
};
