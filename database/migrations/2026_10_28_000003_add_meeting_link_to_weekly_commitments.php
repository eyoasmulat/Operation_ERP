<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('meetings') || Schema::hasColumn('weekly_commitments', 'meeting_id')) {
            return;
        }

        Schema::table('weekly_commitments', function (Blueprint $table): void {
            $table->foreignId('meeting_id')->nullable()->after('project_deliverable_id')->constrained('meetings')->nullOnDelete();
            $table->index('meeting_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('weekly_commitments', 'meeting_id')) {
            return;
        }

        Schema::table('weekly_commitments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('meeting_id');
        });
    }
};
