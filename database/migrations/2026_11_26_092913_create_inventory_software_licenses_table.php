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
        Schema::create('inventory_software_licenses', function (Blueprint $table) {
            $table->id();
            $table->string('license_no', 50)->unique();
            $table->string('name');
            $table->string('vendor', 255)->nullable();
            $table->string('version', 50)->nullable();
            $table->string('license_type', 100); // perpetual, subscription, concurrent, named_user, device
            $table->integer('purchased_seats')->default(1);
            $table->date('purchase_date')->nullable();
            $table->decimal('purchase_cost', 15, 4)->nullable();
            $table->date('expiry_date')->nullable();
            $table->date('renewal_date')->nullable();
            $table->decimal('renewal_cost', 15, 4)->nullable();
            $table->string('status', 50)->default('active'); // active, expired, cancelled, suspended
            $table->text('license_key')->nullable(); // Will be encrypted at application level
            $table->text('notes')->nullable();
            $table->string('document_path')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('license_no');
            $table->index('name');
            $table->index('vendor');
            $table->index('expiry_date');
            $table->index('status');
        });

        Schema::create('inventory_software_license_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('license_id')->constrained('inventory_software_licenses')->onDelete('cascade');
            $table->foreignId('employee_id')->nullable()->constrained('employee_profiles')->onDelete('set null');
            $table->foreignId('asset_id')->nullable()->constrained('inventory_assets')->onDelete('set null');
            $table->dateTime('assigned_at');
            $table->foreignId('assigned_by')->nullable()->constrained('users')->onDelete('set null');
            $table->dateTime('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->onDelete('set null');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('license_id');
            $table->index('employee_id');
            $table->index('asset_id');
            $table->index('assigned_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_software_license_assignments');
        Schema::dropIfExists('inventory_software_licenses');
    }
};
