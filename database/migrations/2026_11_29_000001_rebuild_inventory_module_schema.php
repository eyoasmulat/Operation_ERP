<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Inventory tables that are replaced by the simplified module.
     *
     * @var list<string>
     */
    private array $legacyTables = [
        'inventory_asset_assignments',
        'inventory_asset_disposals',
        'inventory_asset_maintenance',
        'inventory_asset_status_history',
        'inventory_asset_warranties',
        'inventory_assets',
        'inventory_batches',
        'inventory_categories',
        'inventory_goods_receipt_lines',
        'inventory_goods_receipts',
        'inventory_item_stock_backfills',
        'inventory_item_types',
        'inventory_items',
        'inventory_locations',
        'inventory_material_request_lines',
        'inventory_material_requests',
        'inventory_phase7_snapshots',
        'inventory_serials',
        'inventory_software_license_assignments',
        'inventory_software_licenses',
        'inventory_stock_levels',
        'inventory_stock_movements',
        'inventory_stocktake_lines',
        'inventory_stocktakes',
        'inventory_transfer_lines',
        'inventory_transfers',
        'inventory_units',
        'inventory_warehouses',
    ];

    /**
     * Original migrations required to rebuild the pre-refactor schema on rollback.
     *
     * @var list<string>
     */
    private array $legacyMigrations = [
        '2026_11_23_000001_create_inventory_categories_table.php',
        '2026_11_23_000002_create_inventory_units_table.php',
        '2026_11_23_000003_create_inventory_warehouses_table.php',
        '2026_11_23_000004_create_inventory_locations_table.php',
        '2026_11_23_000005_create_inventory_items_table.php',
        '2026_11_23_000006_create_inventory_batches_table.php',
        '2026_11_23_000007_create_inventory_serials_table.php',
        '2026_11_23_000008_create_inventory_stock_levels_table.php',
        '2026_11_23_000009_create_inventory_stock_movements_table.php',
        '2026_11_24_000001_create_inventory_goods_receipts_table.php',
        '2026_11_24_000002_create_inventory_goods_receipt_lines_table.php',
        '2026_11_24_000003_create_inventory_material_requests_tables.php',
        '2026_11_24_000004_create_inventory_transfers_tables.php',
        '2026_11_24_000005_create_inventory_stocktakes_tables.php',
        '2026_11_25_000001_create_inventory_item_types_and_update_items_table.php',
        '2026_11_25_000002_add_item_type_id_to_inventory_categories_table.php',
        '2026_11_26_092118_add_extended_fields_to_inventory_items_table.php',
        '2026_11_26_092217_create_inventory_assets_table.php',
        '2026_11_26_092425_create_inventory_asset_assignments_table.php',
        '2026_11_26_092538_create_inventory_asset_status_history_table.php',
        '2026_11_26_092622_create_inventory_asset_maintenance_table.php',
        '2026_11_26_092710_create_inventory_asset_warranties_table.php',
        '2026_11_26_092812_create_inventory_asset_disposals_table.php',
        '2026_11_26_092913_create_inventory_software_licenses_table.php',
        '2026_11_27_070000_add_document_fields_to_inventory_items_and_assets.php',
    ];

    public function up(): void
    {
        Schema::disableForeignKeyConstraints();

        foreach ($this->legacyTables as $table) {
            Schema::dropIfExists($table);
        }

        Schema::enableForeignKeyConstraints();

        $this->createCategoriesTable();
        $this->createWarehousesTable();
        $this->createItemsTable();
        $this->createStockMovementsTable();
        $this->createMaterialRequestsTables();
        $this->createTransfersTable();
        $this->createAssignmentsTable();
        $this->createMaintenanceTable();
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();

        foreach ([
            'inventory_maintenance',
            'inventory_assignments',
            'inventory_transfers',
            'inventory_material_request_lines',
            'inventory_material_requests',
            'inventory_stock_movements',
            'inventory_items',
            'inventory_warehouses',
            'inventory_categories',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::enableForeignKeyConstraints();

        foreach ($this->legacyMigrations as $file) {
            $path = database_path('migrations/'.$file);

            if (! is_file($path)) {
                continue;
            }

            $migration = require $path;

            if (is_object($migration) && method_exists($migration, 'up')) {
                $migration->up();
            }
        }
    }

    private function createCategoriesTable(): void
    {
        Schema::create('inventory_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('code', 4)->unique();
            $table->boolean('track_individually')->default(false);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    private function createWarehousesTable(): void
    {
        Schema::create('inventory_warehouses', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150)->unique();
            $table->string('location', 255);
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('allow_negative_stock')->default(false);
            $table->foreignId('organizational_unit_id')->nullable()->constrained('organizational_units')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    private function createItemsTable(): void
    {
        Schema::create('inventory_items', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->uuid('product_key')->index();
            $table->string('name', 255)->index();
            $table->text('description')->nullable();
            $table->string('brand', 150)->nullable();
            $table->foreignId('category_id')->constrained('inventory_categories')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('inventory_warehouses')->restrictOnDelete();
            $table->string('unit', 20)->default('pcs');
            $table->decimal('quantity', 15, 4)->default(0);
            $table->decimal('reserved_quantity', 15, 4)->default(0);
            $table->decimal('reorder_level', 15, 4)->default(0);
            $table->date('expiry_date')->nullable()->index();
            $table->string('condition', 20)->nullable();
            $table->string('item_status', 20)->default('available')->index();
            $table->string('image_path', 255)->nullable();
            $table->string('document_path', 500)->nullable();
            $table->string('document_name', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['warehouse_id', 'category_id']);
            $table->index(['category_id', 'name']);
        });
    }

    private function createStockMovementsTable(): void
    {
        Schema::create('inventory_stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->string('movement_no', 40)->unique();
            $table->foreignId('item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('inventory_warehouses')->restrictOnDelete();
            $table->string('type', 20)->index();
            $table->decimal('quantity', 15, 4);
            $table->decimal('balance_after', 15, 4)->default(0);
            $table->string('reference', 150)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moved_at');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['item_id', 'moved_at']);
        });
    }

    private function createMaterialRequestsTables(): void
    {
        Schema::create('inventory_material_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('request_no', 40)->unique();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('organizational_units')->nullOnDelete();
            $table->foreignId('warehouse_id')->constrained('inventory_warehouses')->restrictOnDelete();
            $table->date('required_date')->nullable();
            $table->text('purpose')->nullable();
            $table->string('status', 30)->default('draft')->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('reject_reason')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('inventory_material_request_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('request_id')->constrained('inventory_material_requests')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->decimal('quantity_requested', 15, 4);
            $table->decimal('quantity_reserved', 15, 4)->default(0);
            $table->decimal('quantity_issued', 15, 4)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['request_id', 'item_id']);
        });
    }

    private function createTransfersTable(): void
    {
        Schema::create('inventory_transfers', function (Blueprint $table): void {
            $table->id();
            $table->string('transfer_no', 40)->unique();
            $table->foreignId('from_warehouse_id')->constrained('inventory_warehouses')->restrictOnDelete();
            $table->foreignId('to_warehouse_id')->constrained('inventory_warehouses')->restrictOnDelete();
            $table->foreignId('item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->foreignId('destination_item_id')->nullable()->constrained('inventory_items')->nullOnDelete();
            $table->decimal('quantity', 15, 4);
            $table->decimal('quantity_received', 15, 4)->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->date('transfer_date')->nullable();
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dispatched_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    private function createAssignmentsTable(): void
    {
        Schema::create('inventory_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->unsignedBigInteger('active_item_id')->nullable()->unique();
            $table->foreignId('employee_id')->nullable()->constrained('employee_profiles')->nullOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at');
            $table->date('expected_return_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->string('condition_before', 20)->nullable();
            $table->string('condition_after', 20)->nullable();
            $table->text('notes')->nullable();
            $table->text('return_notes')->nullable();
            $table->timestamps();

            $table->index(['item_id', 'returned_at']);
        });
    }

    private function createMaintenanceTable(): void
    {
        Schema::create('inventory_maintenance', function (Blueprint $table): void {
            $table->id();
            $table->string('maintenance_no', 40)->unique();
            $table->foreignId('item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->string('type', 20)->default('corrective');
            $table->text('issue');
            $table->timestamp('reported_at');
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('technician', 150)->nullable();
            $table->decimal('estimated_cost', 15, 4)->nullable();
            $table->string('status', 20)->default('reported')->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('work_performed')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }
};
