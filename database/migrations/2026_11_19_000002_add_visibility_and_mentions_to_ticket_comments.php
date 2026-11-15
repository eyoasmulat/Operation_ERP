<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_comments', function (Blueprint $table): void {
            if (! Schema::hasColumn('ticket_comments', 'visibility')) {
                $table->string('visibility', 16)->default('public')->after('body')->index();
            }

            if (! Schema::hasColumn('ticket_comments', 'mentioned_user_ids')) {
                $table->json('mentioned_user_ids')->nullable()->after('visibility');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ticket_comments', function (Blueprint $table): void {
            if (Schema::hasColumn('ticket_comments', 'mentioned_user_ids')) {
                $table->dropColumn('mentioned_user_ids');
            }

            if (Schema::hasColumn('ticket_comments', 'visibility')) {
                $table->dropIndex(['visibility']);
                $table->dropColumn('visibility');
            }
        });
    }
};
