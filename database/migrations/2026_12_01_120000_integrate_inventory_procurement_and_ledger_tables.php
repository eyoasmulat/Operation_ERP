<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_material_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('inventory_units', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 40)->unique();
            $table->string('symbol', 20)->nullable();
            $table->string('unit_type', 40)->default('Count');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('inventory_stock_reasons', function (Blueprint $table): void {
            $table->id();
            $table->string('direction', 10)->index();
            $table->string('name', 120);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['direction', 'name']);
        });

        Schema::table('inventory_items', function (Blueprint $table): void {
            $table->foreignId('material_type_id')
                ->nullable()
                ->after('category_id')
                ->constrained('inventory_material_types')
                ->nullOnDelete();
            $table->decimal('max_stock_level', 15, 4)
                ->nullable()
                ->after('reorder_level');
        });

        Schema::create('inventory_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->string('adjustment_no', 40)->unique();
            $table->foreignId('item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('inventory_warehouses')->restrictOnDelete();
            $table->decimal('system_quantity', 15, 4);
            $table->decimal('counted_quantity', 15, 4);
            $table->decimal('difference', 15, 4);
            $table->string('reason', 120);
            $table->text('notes');
            $table->foreignId('adjusted_by')->constrained('users')->restrictOnDelete();
            $table->date('adjusted_at');
            $table->foreignId('movement_id')->nullable()->constrained('inventory_stock_movements')->nullOnDelete();
            $table->timestamps();

            $table->index(['item_id', 'adjusted_at']);
            $table->index(['warehouse_id', 'adjusted_at']);
        });

        Schema::create('inventory_reservations', function (Blueprint $table): void {
            $table->id();
            $table->string('reservation_no', 40)->unique();
            $table->foreignId('item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('inventory_warehouses')->restrictOnDelete();
            $table->decimal('quantity', 15, 4);
            $table->string('demand_reference', 150);
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('reserved')->index();
            $table->foreignId('reserved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reserved_at');
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->index(['item_id', 'status']);
        });

        Schema::table('procurement_requisition_items', function (Blueprint $table): void {
            $table->foreignId('inventory_item_id')
                ->nullable()
                ->after('requisition_id')
                ->constrained('inventory_items')
                ->nullOnDelete();
        });

        Schema::table('procurement_order_items', function (Blueprint $table): void {
            $table->foreignId('inventory_item_id')
                ->nullable()
                ->after('requisition_item_id')
                ->constrained('inventory_items')
                ->nullOnDelete();
        });

        $this->seedDefaults();
    }

    public function down(): void
    {
        Schema::table('procurement_order_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('inventory_item_id');
        });

        Schema::table('procurement_requisition_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('inventory_item_id');
        });

        Schema::dropIfExists('inventory_reservations');
        Schema::dropIfExists('inventory_adjustments');

        Schema::table('inventory_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('material_type_id');
            $table->dropColumn('max_stock_level');
        });

        Schema::dropIfExists('inventory_stock_reasons');
        Schema::dropIfExists('inventory_units');
        Schema::dropIfExists('inventory_material_types');
    }

    private function seedDefaults(): void
    {
        $now = now();

        foreach ([
            ['name' => 'Consumable', 'description' => 'Supplies consumed during normal operations.'],
            ['name' => 'Fixed Asset', 'description' => 'Long-term equipment and individually tracked assets.'],
            ['name' => 'Spare Part', 'description' => 'Replacement parts kept for repairs and servicing.'],
            ['name' => 'Raw Material', 'description' => 'Input materials used for internal assembly or delivery.'],
            ['name' => 'Service', 'description' => 'Service-linked catalog items.'],
        ] as $row) {
            DB::table('inventory_material_types')->insertOrIgnore([
                'name' => $row['name'],
                'description' => $row['description'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach ([
            ['name' => 'pcs', 'symbol' => 'pcs', 'unit_type' => 'Count'],
            ['name' => 'box', 'symbol' => 'box', 'unit_type' => 'Packaging'],
            ['name' => 'kg', 'symbol' => 'kg', 'unit_type' => 'Weight'],
            ['name' => 'meter', 'symbol' => 'm', 'unit_type' => 'Length'],
            ['name' => 'set', 'symbol' => 'set', 'unit_type' => 'Count'],
            ['name' => 'ream', 'symbol' => 'ream', 'unit_type' => 'Count'],
            ['name' => 'pack', 'symbol' => 'pack', 'unit_type' => 'Packaging'],
            ['name' => 'liter', 'symbol' => 'L', 'unit_type' => 'Volume'],
        ] as $unit) {
            DB::table('inventory_units')->insertOrIgnore([
                'name' => $unit['name'],
                'symbol' => $unit['symbol'],
                'unit_type' => $unit['unit_type'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach ([
            ['direction' => 'in', 'name' => 'Opening Balance', 'is_system' => true],
            ['direction' => 'in', 'name' => 'PO Receipt (GRN)', 'is_system' => true],
            ['direction' => 'in', 'name' => 'Return from Department', 'is_system' => false],
            ['direction' => 'in', 'name' => 'Donation', 'is_system' => false],
            ['direction' => 'in', 'name' => 'Positive Adjustment', 'is_system' => true],
            ['direction' => 'out', 'name' => 'Issue to Department', 'is_system' => false],
            ['direction' => 'out', 'name' => 'Damage / Write-off', 'is_system' => false],
            ['direction' => 'out', 'name' => 'Return to Supplier', 'is_system' => false],
            ['direction' => 'out', 'name' => 'Negative Adjustment', 'is_system' => true],
        ] as $reason) {
            DB::table('inventory_stock_reasons')->insertOrIgnore([
                'direction' => $reason['direction'],
                'name' => $reason['name'],
                'is_system' => $reason['is_system'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
