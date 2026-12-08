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
        Schema::table('inventory_assignments', function (Blueprint $table): void {
            $table->decimal('quantity_assigned', 15, 4)->default(1)->after('inventory_serial_id');
            $table->dropUnique('inventory_assignments_active_item_id_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $hasMultipleActiveAssignments = DB::table('inventory_assignments')
            ->whereNotNull('active_item_id')
            ->select('active_item_id')
            ->groupBy('active_item_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasMultipleActiveAssignments) {
            throw new RuntimeException('Cannot restore one-active-assignment-per-item while multiple assignments for an item are active.');
        }

        Schema::table('inventory_assignments', function (Blueprint $table): void {
            $table->unique('active_item_id', 'inventory_assignments_active_item_id_unique');
            $table->dropColumn('quantity_assigned');
        });
    }
};
