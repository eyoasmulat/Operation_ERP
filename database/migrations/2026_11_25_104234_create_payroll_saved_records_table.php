<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_saved_records', function (Blueprint $table) {
            $table->id();

            $table->foreignId('employee_salary_id')
                ->constrained('employee_salaries')
                ->restrictOnDelete();

            $table->unsignedBigInteger('employee_profile_id');

            $table->date('period_date');
            $table->char('country_code', 2);
            $table->char('currency_code', 3);

            // Employee identity snapshot at calculation time.
            $table->string('employee_number')->nullable();
            $table->string('employee_name');

            // Payroll calculation snapshot.
            $table->decimal('basic_salary', 15, 2)->default(0);
            $table->decimal('gross_salary', 15, 2)->default(0);
            $table->decimal('taxable_income', 15, 2)->default(0);
            $table->decimal('pensionable_income', 15, 2)->default(0);

            $table->decimal('income_tax', 15, 2)->default(0);
            $table->decimal('employee_pension', 15, 2)->default(0);
            $table->decimal('employer_pension', 15, 2)->default(0);

            $table->decimal('other_deductions', 15, 2)->default(0);
            $table->decimal('statutory_deductions', 15, 2)->default(0);
            $table->decimal('total_deductions', 15, 2)->default(0);

            $table->decimal('net_before_statutory', 15, 2)->default(0);
            $table->decimal('net_salary', 15, 2)->default(0);
            $table->decimal('total_employer_cost', 15, 2)->default(0);

            // Complete immutable calculation details.
            $table->json('calculation_data');

            // Saving creates a draft; payment is a separate workflow.
            $table->string('status')->default('draft');
            $table->string('calculation_status')->default('calculated');

            $table->unsignedBigInteger('saved_by')->nullable();
            $table->timestamp('saved_at')->nullable();

            $table->timestamps();

            // Prevent duplicate payroll snapshots for the same salary profile and period.
            $table->unique(
                ['employee_salary_id', 'period_date'],
                'payroll_saved_salary_period_unique'
            );

            $table->index(['period_date', 'status']);
            $table->index('employee_profile_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_saved_records');
    }
};
