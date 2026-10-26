<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_log', function (Blueprint $table): void {
            $table->string('ip_address', 45)->nullable();
            $table->text('reason')->nullable();
            $table->index('created_at', 'audit_created_at_index');
            $table->index('event', 'audit_event_index');
        });
    }

    public function down(): void
    {
        Schema::table('activity_log', function (Blueprint $table): void {
            $table->dropIndex('audit_created_at_index');
            $table->dropIndex('audit_event_index');
            $table->dropColumn(['ip_address', 'reason']);
        });
    }
};
