<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Simplification requested for the inventory module:
 *
 * 1. Stock movement reasons now live on the movement itself (the
 *    inventory_stock_reasons lookup table is removed).
 * 2. The unused inventory_maintenance table is removed; item-level
 *    maintenance is expressed through inventory_items.item_status
 *    (under_maintenance) and notes on movements.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('inventory_stock_movements') && ! Schema::hasColumn('inventory_stock_movements', 'reason')) {
            Schema::table('inventory_stock_movements', function (Blueprint $table): void {
                $table->string('reason', 120)->nullable()->after('type')->index();
            });
        }

        // Backfill: derive a human reason from the movement type where none
        // was recorded, so history stays readable.
        if (Schema::hasTable('inventory_stock_movements')) {
            DB::table('inventory_stock_movements')
                ->whereNull('reason')
                ->update(['reason' => DB::raw(
                    'CASE type'
                    ." WHEN 'receipt' THEN 'Stock In'"
                    ." WHEN 'issue' THEN 'Issue'"
                    ." WHEN 'return' THEN 'Return'"
                    ." WHEN 'transfer_out' THEN 'Transfer Dispatch'"
                    ." WHEN 'transfer_in' THEN 'Transfer Arrival'"
                    ." WHEN 'adjustment_in' THEN 'Positive Adjustment'"
                    ." WHEN 'adjustment_out' THEN 'Negative Adjustment'"
                    ." WHEN 'disposal' THEN 'Disposal'"
                    ." ELSE 'Stock Movement' END"
                )]);
        }

        Schema::dropIfExists('inventory_stock_reasons');
        Schema::dropIfExists('inventory_maintenance');
    }

    public function down(): void
    {
        if (Schema::hasTable('inventory_stock_movements') && Schema::hasColumn('inventory_stock_movements', 'reason')) {
            Schema::table('inventory_stock_movements', function (Blueprint $table): void {
                $table->dropIndex(['reason']);
                $table->dropColumn('reason');
            });
        }

        Schema::create('inventory_stock_reasons', function (Blueprint $table): void {
            $table->id();
            $table->string('direction', 10)->index();
            $table->string('name', 120);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['direction', 'name']);
        });

        Schema::create('inventory_maintenance', function (Blueprint $table): void {
            $table->id();
            $table->string('maintenance_no', 40)->unique();
            $table->foreignId('item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->string('type', 20)->default('corrective');
            $table->text('issue');
            $table->string('status', 20)->default('scheduled')->index();
            $table->timestamp('reported_at');
            $table->date('scheduled_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('technician', 150)->nullable();
            $table->string('technician_email', 150)->nullable();
            $table->decimal('estimated_cost', 15, 4)->nullable();
            $table->decimal('actual_cost', 15, 4)->nullable();
            $table->text('work_performed')->nullable();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }
};
