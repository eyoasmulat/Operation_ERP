<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_units', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('symbol')->unique();
            $table->foreignId('base_unit_id')->nullable()->constrained('inventory_units')->nullOnDelete();
            $table->decimal('conversion_factor', 15, 6)->default(1.000000);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['base_unit_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_units');
    }
};
