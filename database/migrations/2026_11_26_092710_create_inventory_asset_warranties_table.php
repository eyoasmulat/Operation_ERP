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
        Schema::create('inventory_asset_warranties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained('inventory_assets')->onDelete('cascade');
            $table->string('provider', 255)->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('reference_no', 100)->nullable();
            $table->string('coverage_type', 100)->nullable(); // parts, labor, parts_and_labor, extended
            $table->string('status', 50)->default('active'); // active, expired, claimed, cancelled
            $table->string('document_path')->nullable();
            $table->text('terms')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('asset_id');
            $table->index('end_date');
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_asset_warranties');
    }
};
