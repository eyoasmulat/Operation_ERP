<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->string('batch_no');
            $table->date('manufactured_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->string('supplier_ref')->nullable();
            $table->timestamps();

            $table->unique(['item_id', 'batch_no']);
            $table->index(['item_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_batches');
    }
};
