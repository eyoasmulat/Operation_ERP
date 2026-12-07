<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_categories', function (Blueprint $table) {
            $table->foreignId('item_type_id')
                ->nullable()
                ->after('parent_id')
                ->constrained('inventory_item_types')
                ->nullOnDelete();

            $table->index('item_type_id');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_categories', function (Blueprint $table) {
            $table->dropForeign(['item_type_id']);
            $table->dropIndex(['item_type_id']);
            $table->dropColumn('item_type_id');
        });
    }
};
