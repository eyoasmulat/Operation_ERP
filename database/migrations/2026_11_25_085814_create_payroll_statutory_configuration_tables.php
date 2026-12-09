<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_tax_schedules', function (Blueprint $table): void {
            $table->id();

            $table->string('name', 150);
            $table->string('code', 80)->unique();

            $table->char('country_code', 2)->default('ET');
            $table->char('currency_code', 3)->default('ETB');

            $table->date('effective_from');
            $table->date('effective_to')->nullable();

            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index([
                'is_active',
                'effective_from',
                'effective_to',
            ], 'payroll_tax_sched_active_effective_index');
        });

        Schema::create('payroll_tax_brackets', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('tax_schedule_id')
                ->constrained('payroll_tax_schedules')
                ->cascadeOnDelete();

            $table->decimal('minimum_income', 14, 2);
            $table->decimal('maximum_income', 14, 2)->nullable();

            // Editable percentage, e.g. 15.0000 means 15%.
            $table->decimal('tax_rate', 8, 4)->default(0);

            // Deductible amount used by the tax calculation formula.
            $table->decimal('deductible_amount', 14, 2)->default(0);

            $table->unsignedInteger('sort_order')->default(0);

            $table->timestamps();

            $table->index([
                'tax_schedule_id',
                'sort_order',
            ]);
        });

        Schema::create('payroll_pension_settings', function (Blueprint $table): void {
            $table->id();

            $table->string('name', 150);
            $table->string('code', 80)->unique();

            $table->char('country_code', 2)->default('ET');
            $table->char('currency_code', 3)->default('ETB');

            // Both rates are administrator-configurable.
            $table->decimal('employee_contribution_rate', 8, 4)->default(0);
            $table->decimal('employer_contribution_rate', 8, 4)->default(0);

            // Selects the existing formula used to determine pensionable income.
            $table->foreignId('calculation_base_id')
                ->nullable()
                ->constrained('payroll_calculation_bases')
                ->restrictOnDelete();

            $table->date('effective_from');
            $table->date('effective_to')->nullable();

            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index([
                'is_active',
                'effective_from',
                'effective_to',
            ], 'payroll_pension_active_effective_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_pension_settings');
        Schema::dropIfExists('payroll_tax_brackets');
        Schema::dropIfExists('payroll_tax_schedules');
    }
};
