<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_material_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_no')->unique();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('inventory_warehouses')->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained('tickets')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('organizational_units')->nullOnDelete();
            $table->string('status')->default('draft'); // draft, submitted, approved, rejected, partially_issued, issued, cancelled
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('reject_reason')->nullable();
            $table->text('notes')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['warehouse_id', 'status']);
            $table->index(['requester_id', 'status']);
            $table->index(['project_id']);
            $table->index(['ticket_id']);
        });

        Schema::create('inventory_material_request_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('inventory_material_requests')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->decimal('quantity_requested', 15, 4);
            $table->decimal('quantity_issued', 15, 4)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['request_id', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_material_request_lines');
        Schema::dropIfExists('inventory_material_requests');
    }
};
