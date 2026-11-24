<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_goods_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->constrained('inventory_goods_receipts')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('inventory_locations')->nullOnDelete();
            $table->decimal('quantity', 15, 4);
            $table->decimal('unit_cost', 15, 4)->default(0);
            $table->string('batch_no')->nullable();
            $table->date('expires_at')->nullable();
            $table->json('serial_numbers')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['receipt_id', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_goods_receipt_lines');
    }
};
