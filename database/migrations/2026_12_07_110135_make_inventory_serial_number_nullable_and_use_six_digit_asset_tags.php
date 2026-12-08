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
            $table->string('serial_number', 150)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('inventory_serials')->whereNull('serial_number')->exists()) {
            throw new RuntimeException('Cannot make inventory serial numbers required while received units have no manufacturer serial number.');
        }

        Schema::table('inventory_serials', function (Blueprint $table): void {
            $table->string('serial_number', 150)->nullable(false)->change();
        });
    }
};
