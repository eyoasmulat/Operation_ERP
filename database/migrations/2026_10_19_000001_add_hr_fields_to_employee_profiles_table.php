<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_profiles', function (Blueprint $table) {
            $table->string('phone', 50)->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->foreignId('reporting_manager_id')->nullable()->constrained('employee_profiles')->nullOnDelete();
            $table->text('skills')->nullable();

            // Sensitive HR fields. text because the model stores them encrypted.
            $table->text('date_of_birth')->nullable();
            $table->text('home_address')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employee_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reporting_manager_id');
            $table->dropColumn(['phone', 'start_date', 'end_date', 'skills', 'date_of_birth', 'home_address']);
        });
    }
};
