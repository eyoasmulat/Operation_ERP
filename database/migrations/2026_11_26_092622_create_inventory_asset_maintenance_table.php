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
        Schema::create('inventory_asset_maintenance', function (Blueprint $table) {
            $table->id();
            $table->string('maintenance_no', 50)->unique();
            $table->foreignId('asset_id')->constrained('inventory_assets')->onDelete('cascade');
            $table->string('type', 50)->default('corrective'); // preventive, corrective
            $table->text('problem_description')->nullable();
            $table->dateTime('reported_at');
            $table->foreignId('reported_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('technician_id')->nullable()->constrained('users')->onDelete('set null');
            $table->string('external_provider', 255)->nullable();
            $table->decimal('cost', 15, 4)->nullable();
            $table->string('status', 50)->default('reported'); // reported, pending, in_progress, completed, cancelled
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->text('work_performed')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('maintenance_no');
            $table->index('asset_id');
            $table->index('status');
            $table->index('reported_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_asset_maintenance');
    }
};
