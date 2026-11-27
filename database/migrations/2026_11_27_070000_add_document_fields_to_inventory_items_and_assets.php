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
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->string('document_path', 500)->nullable()->after('image_path');
            $table->string('document_name', 255)->nullable()->after('document_path');
        });

        Schema::table('inventory_assets', function (Blueprint $table) {
            $table->string('document_path', 500)->nullable()->after('image_path');
            $table->string('document_name', 255)->nullable()->after('document_path');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->dropColumn(['document_path', 'document_name']);
        });

        Schema::table('inventory_assets', function (Blueprint $table) {
            $table->dropColumn(['document_path', 'document_name']);
        });
    }
};
