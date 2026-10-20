<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Leave types are configuration (rows), not code. Deactivate instead of deleting.
        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('code', 30)->unique();
            $table->string('description', 500)->nullable();
            // Days per calendar year. NULL = no balance is tracked (usage is still recorded).
            $table->decimal('annual_days', 5, 1)->nullable();
            $table->boolean('requires_approval')->default(true);
            $table->boolean('allows_half_day')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_profile_id')->constrained('employee_profiles')->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('is_half_day')->default(false);
            // Working days, counted when the request was made (see config/hr.php working_days).
            $table->decimal('days', 5, 1);
            $table->text('reason')->nullable();
            $table->string('status', 20)->default('pending'); // pending | approved | rejected | cancelled
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_comment')->nullable();
            $table->timestamps();

            $table->index(['employee_profile_id', 'start_date', 'end_date'], 'leave_requests_employee_dates_index');
            $table->index('status');
            $table->index('leave_type_id');
        });

        // Every decision and status change is kept: who, when, from what, to what, why.
        Schema::create('leave_request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_request_id')->constrained('leave_requests')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 30); // submitted | auto_approved | approved | rejected | cancelled
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->index('leave_request_id');
        });

        // Database-level safety nets (PostgreSQL). The application validates the same rules;
        // SQLite (used by the automated tests) cannot add constraints to an existing table.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE leave_requests ADD CONSTRAINT leave_requests_dates_check CHECK (end_date >= start_date)');
            DB::statement('ALTER TABLE leave_requests ADD CONSTRAINT leave_requests_days_check CHECK (days > 0)');
            DB::statement("ALTER TABLE leave_requests ADD CONSTRAINT leave_requests_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'cancelled'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_request_events');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('leave_types');
    }
};
