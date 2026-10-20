<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name', 150);
            $table->timestamps();
        });

        Schema::table('leave_types', function (Blueprint $table) {
            // working_days = company weekdays minus holidays; calendar_days = every day in the range.
            $table->string('day_counting', 20)->default('working_days')->after('allows_half_day');
            $table->boolean('requires_document')->default(false)->after('day_counting');
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            // Last day of leave actually taken when the employee returns early (inclusive).
            $table->date('actual_return_date')->nullable()->after('end_date');
            $table->string('attachment_path')->nullable()->after('reason');
            $table->string('attachment_original_name', 255)->nullable()->after('attachment_path');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE leave_types ADD CONSTRAINT leave_types_day_counting_check CHECK (day_counting IN ('working_days', 'calendar_days'))");
            DB::statement('ALTER TABLE leave_requests ADD CONSTRAINT leave_requests_return_date_check CHECK (actual_return_date IS NULL OR (actual_return_date >= start_date AND actual_return_date <= end_date))');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE leave_requests DROP CONSTRAINT IF EXISTS leave_requests_return_date_check');
            DB::statement('ALTER TABLE leave_types DROP CONSTRAINT IF EXISTS leave_types_day_counting_check');
        }

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropColumn(['actual_return_date', 'attachment_path', 'attachment_original_name']);
        });

        Schema::table('leave_types', function (Blueprint $table) {
            $table->dropColumn(['day_counting', 'requires_document']);
        });

        Schema::dropIfExists('holidays');
    }
};
