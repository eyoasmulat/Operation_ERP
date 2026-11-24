<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table): void {
            if (! Schema::hasColumn('leads', 'first_response_sla_alerted_at')) {
                $table->timestamp('first_response_sla_alerted_at')->nullable()->after('first_response_time_minutes');
                $table->index('first_response_sla_alerted_at');
            }

            if (! Schema::hasColumn('leads', 'stale_alerted_at')) {
                $table->timestamp('stale_alerted_at')->nullable()->after('first_response_sla_alerted_at');
                $table->index('stale_alerted_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table): void {
            if (Schema::hasColumn('leads', 'stale_alerted_at')) {
                $table->dropIndex(['stale_alerted_at']);
                $table->dropColumn('stale_alerted_at');
            }

            if (Schema::hasColumn('leads', 'first_response_sla_alerted_at')) {
                $table->dropIndex(['first_response_sla_alerted_at']);
                $table->dropColumn('first_response_sla_alerted_at');
            }
        });
    }
};
