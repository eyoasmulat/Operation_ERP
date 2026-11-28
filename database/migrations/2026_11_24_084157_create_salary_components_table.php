<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_components', function (Blueprint $table): void {
            $table->id();

            $table->string('name', 150);
            $table->string('code', 50)->unique();

            // earning, deduction, or employer contribution
            $table->string('type', 30);

            // fixed amount or percentage
            $table->string('calculation_type', 30)->default('fixed');

            $table->decimal('default_amount', 14, 2)->default(0);
            $table->decimal('default_percentage', 8, 4)->nullable();

            $table->char('currency_code', 3)->default('ETB');

            $table->boolean('is_taxable')->default(false);
            $table->boolean('is_pensionable')->default(false);
            $table->boolean('is_active')->default(true);

            $table->text('description')->nullable();

            $table->timestamps();

            $table->index(['type', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_components');
    }
};
