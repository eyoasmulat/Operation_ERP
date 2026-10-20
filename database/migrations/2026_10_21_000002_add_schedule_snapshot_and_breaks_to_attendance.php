<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Existing rows keep every value they have; the new columns stay empty for them
        // (no schedule snapshot = a record from before schedules existed).
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->unsignedBigInteger('work_schedule_id')->nullable()->index();
            $table->json('schedule_snapshot')->nullable(); // the schedule as it was when the record was made
            $table->unsignedInteger('late_minutes')->nullable(); // minutes after the scheduled start, only when beyond the grace period
            $table->unsignedInteger('early_departure_minutes')->nullable();
        });

        Schema::create('attendance_breaks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_record_id')->constrained('attendance_records')->restrictOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable(); // null = still open; never guessed
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['attendance_record_id', 'started_at']);
        });

        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            Schema::table('attendance_records', function (Blueprint $table) {
                $table->foreign('work_schedule_id')->references('id')->on('work_schedules')->restrictOnDelete();
            });
        }

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            // A person can only be on one break at a time, even when two requests arrive together.
            DB::statement('CREATE UNIQUE INDEX attendance_breaks_one_open_per_record ON attendance_breaks (attendance_record_id) WHERE ended_at IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_breaks');

        if (DB::getDriverName() === 'pgsql') {
            Schema::table('attendance_records', function (Blueprint $table) {
                $table->dropForeign(['work_schedule_id']);
            });
        }

        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropIndex(['work_schedule_id']);
            $table->dropColumn(['work_schedule_id', 'schedule_snapshot', 'late_minutes', 'early_departure_minutes']);
        });
    }
};
