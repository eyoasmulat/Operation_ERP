<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Work schedules are configuration. The database is the only source of working hours:
        // nothing in the attendance code knows a start time, an end time or a grace period.
        Schema::create('work_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->nullable()->unique(); // stable id for system-created rows ("default"), so setup can be repeated safely
            $table->string('name', 100)->unique();
            $table->boolean('is_default')->default(false);
            $table->string('status', 30); // requires_configuration | inactive | active
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable(); // earlier than start_time means the shift ends the next day
            $table->json('working_days')->nullable(); // ISO weekdays, 1 = Monday ... 7 = Sunday
            $table->unsignedSmallInteger('grace_minutes')->nullable();
            $table->string('timezone', 64)->nullable();
            $table->unsignedSmallInteger('break_minutes')->default(0); // scheduled (expected) break; never deducted automatically
            $table->timestamps();

            $table->index('status');
        });

        // Who works which schedule, and from when. Ended, never deleted, so history keeps its meaning.
        Schema::create('work_schedule_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_schedule_id')->constrained('work_schedules')->restrictOnDelete();
            $table->foreignId('employee_profile_id')->nullable()->constrained('employee_profiles')->restrictOnDelete();
            $table->foreignId('organizational_unit_id')->nullable()->constrained('organizational_units')->restrictOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_profile_id', 'effective_from'], 'wsa_employee_effective_idx');
            $table->index(['organizational_unit_id', 'effective_from'], 'wsa_unit_effective_idx');
        });

        $driver = DB::getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            // At most one default schedule, enforced by the database.
            DB::statement('CREATE UNIQUE INDEX work_schedules_single_default ON work_schedules (is_default) WHERE is_default');
        }

        if ($driver === 'pgsql') {
            // An assignment targets exactly one of: an employee, an organizational unit.
            DB::statement('ALTER TABLE work_schedule_assignments ADD CONSTRAINT work_schedule_assignments_one_target CHECK ((employee_profile_id IS NOT NULL) <> (organizational_unit_id IS NOT NULL))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('work_schedule_assignments');
        Schema::dropIfExists('work_schedules');
    }
};
