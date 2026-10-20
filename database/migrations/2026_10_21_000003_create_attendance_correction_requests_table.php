<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A proposed change to an existing record, waiting for someone else to decide. The record
        // itself is untouched until approval; the applied change lands in attendance_adjustments.
        Schema::create('attendance_correction_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_record_id')->constrained('attendance_records')->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('proposed');
            $table->text('reason');
            $table->string('status', 20)->default('pending'); // pending | approved | rejected | cancelled
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->foreignId('attendance_adjustment_id')->nullable()->constrained('attendance_adjustments')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('attendance_record_id');
        });

        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            // One open request per record at a time.
            DB::statement("CREATE UNIQUE INDEX attendance_correction_one_pending ON attendance_correction_requests (attendance_record_id) WHERE status = 'pending'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_correction_requests');
    }
};
