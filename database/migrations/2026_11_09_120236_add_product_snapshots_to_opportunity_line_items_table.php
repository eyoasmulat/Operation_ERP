<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('opportunity_line_items', function (Blueprint $table) {
            if (! Schema::hasColumn('opportunity_line_items', 'product_name')) {
                $table->string('product_name')->nullable()->after('product_id');
            }
            if (! Schema::hasColumn('opportunity_line_items', 'product_sku')) {
                $table->string('product_sku')->nullable()->after('product_name');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('opportunity_line_items', function (Blueprint $table) {
            $drops = array_values(array_filter([
                Schema::hasColumn('opportunity_line_items', 'product_sku') ? 'product_sku' : null,
                Schema::hasColumn('opportunity_line_items', 'product_name') ? 'product_name' : null,
            ]));

            if ($drops !== []) {
                $table->dropColumn($drops);
            }
        });
    }
};
