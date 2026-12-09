<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_salaries', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('employee_profile_id')
                ->constrained('employee_profiles')
                ->cascadeOnDelete();

            $table->decimal('basic_salary', 14, 2);
            $table->char('currency_code', 3)->default('ETB');

            $table->date('effective_from');
            $table->date('effective_to')->nullable();

            $table->string('status', 20)->default('draft');
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index(
                ['employee_profile_id', 'status', 'effective_from'],
                'employee_salaries_employee_status_date_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_salaries');
    }
};
