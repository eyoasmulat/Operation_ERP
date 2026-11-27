<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_item_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active');
        });

        // Insert initial standard ERP item types
        $now = now();
        DB::table('inventory_item_types')->insert([
            [
                'name' => 'Physical Goods',
                'code' => 'GOODS',
                'description' => 'Stocked finished goods and tangible products',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Raw Materials',
                'code' => 'RAW',
                'description' => 'Unprocessed components and raw items used in operations',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Consumables',
                'code' => 'CONSUMABLE',
                'description' => 'Operational supplies and non-capitalized consumables',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Services',
                'code' => 'SERVICE',
                'description' => 'Intangible labor, maintenance, or service contracts',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Fixed Assets',
                'code' => 'ASSET',
                'description' => 'Capitalized machinery, computers, and facility assets',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $defaultTypeId = DB::table('inventory_item_types')->where('code', 'GOODS')->value('id');

        Schema::table('inventory_items', function (Blueprint $table) {
            $table->foreignId('item_type_id')->nullable()->after('category_id')->constrained('inventory_item_types')->nullOnDelete();
            $table->string('image_path')->nullable()->after('description');

            $table->index('item_type_id');
        });

        if ($defaultTypeId) {
            DB::table('inventory_items')->whereNull('item_type_id')->update(['item_type_id' => $defaultTypeId]);
        }
    }

    public function down(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->dropForeign(['item_type_id']);
            $table->dropIndex(['item_type_id']);
            $table->dropColumn(['item_type_id', 'image_path']);
        });

        Schema::dropIfExists('inventory_item_types');
    }
};
