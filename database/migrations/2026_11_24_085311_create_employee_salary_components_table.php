<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_salary_components', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('employee_salary_id')
                ->constrained('employee_salaries')
                ->cascadeOnDelete();

            $table->foreignId('salary_component_id')
                ->constrained('salary_components')
                ->restrictOnDelete();

            $table->string('calculation_type', 30)->default('fixed');

            $table->decimal('amount', 14, 2)->default(0);
            $table->decimal('percentage', 8, 4)->nullable();

            $table->char('currency_code', 3)->default('ETB');

            $table->date('effective_from');
            $table->date('effective_to')->nullable();

            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index(
                ['employee_salary_id', 'is_active'],
                'employee_salary_components_salary_active_index'
            );

            $table->unique(
                ['employee_salary_id', 'salary_component_id', 'effective_from'],
                'employee_salary_components_unique_period'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_salary_components');
    }
};
