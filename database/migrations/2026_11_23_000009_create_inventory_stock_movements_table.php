<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_stock_movements', function (Blueprint $table) {
            $table->id();
            $table->string('movement_no')->unique();
            $table->foreignId('item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('inventory_warehouses')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('inventory_locations')->nullOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('inventory_batches')->nullOnDelete();
            $table->foreignId('serial_id')->nullable()->constrained('inventory_serials')->nullOnDelete();
            $table->string('type');
            $table->decimal('quantity', 15, 4); // Signed: positive in, negative out
            $table->decimal('unit_cost', 15, 4)->default(0);
            $table->decimal('balance_after', 15, 4);
            $table->decimal('average_cost_after', 15, 4)->default(0);
            $table->nullableMorphs('reference'); // GRN, request, transfer, stocktake
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained('tickets')->nullOnDelete();
            $table->foreignId('performed_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason')->nullable();
            $table->timestamp('moved_at');
            $table->timestamp('created_at')->useCurrent(); // Immutable: no updated_at, no deleted_at

            $table->index(['item_id', 'warehouse_id', 'moved_at'], 'inv_movements_item_wh_moved_idx');
            $table->index(['project_id'], 'inv_movements_project_idx');
            $table->index(['ticket_id'], 'inv_movements_ticket_idx');
            $table->index(['type', 'moved_at'], 'inv_movements_type_moved_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_stock_movements');
    }
};
