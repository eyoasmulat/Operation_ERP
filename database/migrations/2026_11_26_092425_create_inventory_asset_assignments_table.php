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
        Schema::create('inventory_asset_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained('inventory_assets')->onDelete('cascade');
            $table->foreignId('employee_id')->nullable()->constrained('employee_profiles')->onDelete('set null');
            $table->foreignId('department_id')->nullable()->constrained('organizational_units')->onDelete('set null');
            $table->foreignId('location_id')->nullable()->constrained('inventory_locations')->onDelete('set null');
            $table->dateTime('assigned_at');
            $table->date('expected_return_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('issued_by')->nullable()->constrained('users')->onDelete('set null');
            $table->text('notes')->nullable();
            $table->dateTime('returned_at')->nullable();
            $table->string('return_condition', 50)->nullable(); // good, fair, damaged, unusable
            $table->foreignId('received_by')->nullable()->constrained('users')->onDelete('set null');
            $table->text('return_notes')->nullable();
            $table->timestamps();

            $table->index('asset_id');
            $table->index('employee_id');
            $table->index('assigned_at');
            $table->index('returned_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_asset_assignments');
    }
};
