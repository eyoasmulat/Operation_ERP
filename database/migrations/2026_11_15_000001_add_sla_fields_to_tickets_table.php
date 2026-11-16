<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->timestamp('first_response_due_at')->nullable()->after('target_resolution_on');
            $table->timestamp('first_responded_at')->nullable()->after('first_response_due_at');
            $table->timestamp('resolution_due_at')->nullable()->after('first_responded_at');
            $table->string('sla_status', 30)->default('within_sla')->after('resolution_due_at');
            $table->boolean('sla_breached')->default(false)->after('sla_status');
            $table->timestamp('sla_breached_at')->nullable()->after('sla_breached');
            $table->timestamp('sla_breach_alerted_at')->nullable()->after('sla_breached_at');

            $table->index(['sla_breached', 'status']);
            $table->index(['first_response_due_at', 'first_responded_at']);
            $table->index(['resolution_due_at', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex(['sla_breached', 'status']);
            $table->dropIndex(['first_response_due_at', 'first_responded_at']);
            $table->dropIndex(['resolution_due_at', 'resolved_at']);
            $table->dropColumn([
                'first_response_due_at',
                'first_responded_at',
                'resolution_due_at',
                'sla_status',
                'sla_breached',
                'sla_breached_at',
                'sla_breach_alerted_at',
            ]);
        });
    }
};
