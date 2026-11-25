<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_stocktakes', function (Blueprint $table) {
            $table->id();
            $table->string('count_no')->unique();
            $table->foreignId('warehouse_id')->constrained('inventory_warehouses')->restrictOnDelete();
            $table->string('scope')->default('full'); // full, category, location
            $table->string('status')->default('draft'); // draft, in_progress, completed, approved, cancelled
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('counted_at')->nullable();
            $table->text('notes')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['warehouse_id', 'status']);
        });

        Schema::create('inventory_stocktake_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stocktake_id')->constrained('inventory_stocktakes')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('inventory_locations')->nullOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('inventory_batches')->nullOnDelete();
            $table->decimal('expected_qty', 15, 4); // Snapshot of quantity_on_hand at initiation
            $table->decimal('counted_qty', 15, 4)->nullable(); // Actual physical count
            $table->decimal('variance', 15, 4)->nullable(); // counted_qty - expected_qty
            $table->string('reason')->nullable();
            $table->timestamps();

            $table->index(['stocktake_id', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_stocktake_lines');
        Schema::dropIfExists('inventory_stocktakes');
    }
};
