<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizational_units', function (Blueprint $table) {
            // Temporary working groups and projects: both dates are optional and inclusive.
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();

            // Head of the unit (team lead, department head, project lead).
            $table->foreignId('lead_employee_profile_id')->nullable()->constrained('employee_profiles')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('organizational_units', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lead_employee_profile_id');
            $table->dropColumn(['starts_on', 'ends_on']);
        });
    }
};
