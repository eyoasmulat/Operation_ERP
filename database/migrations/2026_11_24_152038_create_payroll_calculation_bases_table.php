<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_calculation_bases', function (Blueprint $table): void {
            $table->id();

            $table->string('name', 150);
            $table->string('code', 80)->unique();
            $table->text('description')->nullable();

            // Structured, data-driven calculation definition.
            // The calculation engine will interpret this safely.
            $table->json('definition');

            $table->boolean('is_active')->default(true);
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();

            $table->timestamps();

            $table->index(['is_active', 'effective_from', 'effective_to'], 'payroll_calc_bases_active_effective_index');
        });

        Schema::table('salary_components', function (Blueprint $table): void {
            $table->foreignId('calculation_base_id')
                ->nullable()
                ->after('calculation_type')
                ->constrained('payroll_calculation_bases')
                ->restrictOnDelete();

            $table->index(
                ['calculation_base_id', 'is_active'],
                'salary_components_calculation_base_active_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('salary_components', function (Blueprint $table): void {
            $table->dropIndex('salary_components_calculation_base_active_index');
            $table->dropConstrainedForeignId('calculation_base_id');
        });

        Schema::dropIfExists('payroll_calculation_bases');
    }
};
