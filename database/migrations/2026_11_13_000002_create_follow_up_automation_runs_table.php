<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('follow_up_automation_runs')) {
            Schema::create('follow_up_automation_runs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
                $table->string('run_type', 32); // 'reminder', 'escalation'
                $table->string('idempotency_key', 128)->unique();
                $table->foreignId('recipient_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('status', 32)->default('pending'); // 'pending', 'completed', 'failed'
                $table->text('error_message')->nullable();
                $table->timestamp('attempted_at');
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->index(['activity_id', 'run_type']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_up_automation_runs');
    }
};
