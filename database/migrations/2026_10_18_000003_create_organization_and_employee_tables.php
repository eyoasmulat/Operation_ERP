<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizational_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('organizational_units')->restrictOnDelete();
            $table->string('name');
            $table->string('code')->nullable()->unique();
            $table->string('type', 100)->default('department');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index('parent_id');
        });

        Schema::create('employee_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('employee_number')->unique();
            $table->string('full_name');
            $table->string('work_email')->nullable()->index();
            $table->string('job_title')->nullable();
            $table->string('employment_status', 50)->default('active');
            $table->foreignId('organizational_unit_id')->nullable()->constrained('organizational_units')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('organizational_unit_id');
        });

        Schema::create('organizational_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organizational_unit_id')->constrained('organizational_units')->restrictOnDelete();
            $table->foreignId('employee_profile_id')->constrained('employee_profiles')->restrictOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->unique(['organizational_unit_id', 'employee_profile_id'], 'org_membership_unit_employee_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizational_memberships');
        Schema::dropIfExists('employee_profiles');
        Schema::dropIfExists('organizational_units');
    }
};
