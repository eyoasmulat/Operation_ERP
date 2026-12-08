<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_material_requests', function (Blueprint $table): void {
            $table->dropForeign(['warehouse_id']);
            $table->dropColumn('warehouse_id');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_material_requests', function (Blueprint $table): void {
            $table->foreignId('warehouse_id')->nullable()->constrained('inventory_warehouses')->restrictOnDelete();
            $table->index(['warehouse_id', 'status']);
        });
    }
};
