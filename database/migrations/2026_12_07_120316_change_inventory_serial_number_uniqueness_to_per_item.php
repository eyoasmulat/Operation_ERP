<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('inventory_serials', function (Blueprint $table): void {
            $table->dropUnique('inventory_serials_serial_number_unique');
            $table->unique(['item_id', 'serial_number'], 'inventory_serials_item_id_serial_number_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $hasCrossItemDuplicates = DB::table('inventory_serials')
            ->whereNotNull('serial_number')
            ->select('serial_number')
            ->groupBy('serial_number')
            ->havingRaw('COUNT(DISTINCT item_id) > 1')
            ->exists();

        if ($hasCrossItemDuplicates) {
            throw new RuntimeException('Cannot restore global serial number uniqueness while serial numbers are shared across inventory items.');
        }

        Schema::table('inventory_serials', function (Blueprint $table): void {
            $table->dropUnique('inventory_serials_item_id_serial_number_unique');
            $table->unique('serial_number', 'inventory_serials_serial_number_unique');
        });
    }
};
