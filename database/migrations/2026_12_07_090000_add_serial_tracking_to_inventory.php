<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $table): void {
            $table->string('tracking_mode', 30)->default('quantity')->after('unit');
            $table->decimal('expected_quantity', 15, 4)->default(0)->after('tracking_mode');
        });

        DB::table('inventory_items')->join('inventory_categories', 'inventory_categories.id', '=', 'inventory_items.category_id')
            ->where('inventory_categories.track_individually', true)
            ->update(['inventory_items.tracking_mode' => 'serial_number']);
        DB::table('inventory_items')->update(['expected_quantity' => DB::raw('quantity')]);

        Schema::table('procurement_receipt_items', function (Blueprint $table): void {
            $table->decimal('quantity_delivered', 12, 2)->default(0)->after('quantity_received');
            $table->decimal('quantity_rejected', 12, 2)->default(0)->after('quantity_delivered');
        });
        DB::table('procurement_receipt_items')->update(['quantity_delivered' => DB::raw('quantity_received')]);

        Schema::create('inventory_serials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('inventory_warehouses')->restrictOnDelete();
            $table->foreignId('receipt_id')->constrained('procurement_receipts')->restrictOnDelete();
            $table->foreignId('receipt_item_id')->constrained('procurement_receipt_items')->restrictOnDelete();
            $table->string('asset_tag', 100)->unique();
            $table->string('serial_number', 150)->unique();
            $table->string('condition', 30);
            $table->string('status', 30)->default('available');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['item_id', 'warehouse_id', 'status']);
        });

        Schema::table('inventory_assignments', function (Blueprint $table): void {
            $table->foreignId('inventory_serial_id')->nullable()->after('item_id')->constrained('inventory_serials')->restrictOnDelete();
            $table->unsignedBigInteger('active_serial_id')->nullable()->unique()->after('active_item_id');
            $table->foreign('active_serial_id')->references('id')->on('inventory_serials')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inventory_assignments', function (Blueprint $table): void {
            $table->dropForeign(['active_serial_id']);
            $table->dropUnique(['active_serial_id']);
            $table->dropForeign(['inventory_serial_id']);
            $table->dropColumn(['active_serial_id', 'inventory_serial_id']);
        });
        Schema::dropIfExists('inventory_serials');
        Schema::table('procurement_receipt_items', function (Blueprint $table): void {
            $table->dropColumn(['quantity_delivered', 'quantity_rejected']);
        });
        Schema::table('inventory_items', function (Blueprint $table): void {
            $table->dropColumn(['tracking_mode', 'expected_quantity']);
        });
    }
};
