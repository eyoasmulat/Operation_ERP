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
        Schema::create('inventory_assets', function (Blueprint $table) {
            $table->id();
            $table->string('asset_tag', 50)->unique();
            $table->foreignId('item_id')->constrained('inventory_items')->onDelete('restrict');
            $table->foreignId('serial_id')->nullable()->constrained('inventory_serials')->onDelete('restrict');
            $table->string('brand', 100)->nullable();
            $table->string('model', 100)->nullable();
            $table->string('manufacturer', 100)->nullable();
            $table->date('purchase_date')->nullable();
            $table->decimal('purchase_cost', 15, 4)->nullable();
            $table->unsignedBigInteger('supplier_id')->nullable(); // Remove FK constraint - suppliers table doesn't exist yet
            $table->string('condition', 50)->default('new'); // new, good, fair, damaged, unusable
            $table->string('status', 50)->default('received'); // received, available, assigned, under_maintenance, lost, damaged, retired, disposed
            $table->foreignId('warehouse_id')->nullable()->constrained('inventory_warehouses')->onDelete('set null');
            $table->foreignId('location_id')->nullable()->constrained('inventory_locations')->onDelete('set null');
            $table->string('image_path')->nullable();
            $table->text('specifications')->nullable();
            $table->text('notes')->nullable();
            $table->json('custom_fields')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('asset_tag');
            $table->index('status');
            $table->index(['item_id', 'status']);
            $table->index('purchase_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_assets');
    }
};
