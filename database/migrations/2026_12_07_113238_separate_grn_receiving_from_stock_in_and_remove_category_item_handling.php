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
        Schema::table('procurement_receipts', function (Blueprint $table): void {
            $table->timestamp('stocked_in_at')->nullable()->after('notes');
            $table->foreignId('stocked_in_by_user_id')->nullable()->after('stocked_in_at')->constrained('users')->nullOnDelete();
        });

        DB::table('procurement_receipts')
            ->whereIn('receipt_number', DB::table('inventory_stock_movements')
                ->where('type', 'receipt')
                ->whereNotNull('reference')
                ->select('reference'))
            ->update(['stocked_in_at' => DB::raw('received_date')]);

        if (Schema::hasColumn('inventory_categories', 'track_individually')) {
            Schema::table('inventory_categories', function (Blueprint $table): void {
                $table->dropColumn('track_individually');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('procurement_receipts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('stocked_in_by_user_id');
            $table->dropColumn('stocked_in_at');
        });

        if (! Schema::hasColumn('inventory_categories', 'track_individually')) {
            Schema::table('inventory_categories', function (Blueprint $table): void {
                $table->boolean('track_individually')->default(false);
            });
        }

        DB::table('inventory_categories')
            ->whereIn('id', DB::table('inventory_items')
                ->where('tracking_mode', 'serial_number')
                ->whereNotNull('category_id')
                ->select('category_id'))
            ->update(['track_individually' => true]);
    }
};
