<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            // Set atomically when a reminder / escalation is sent, so a follow-up is never notified twice.
            $table->timestamp('reminder_sent_at')->nullable()->after('completed_at');
            $table->timestamp('escalated_at')->nullable()->after('reminder_sent_at');
            $table->index(['status', 'due_at'], 'activities_status_due_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropIndex('activities_status_due_at_index');
            $table->dropColumn(['reminder_sent_at', 'escalated_at']);
        });
    }
};
