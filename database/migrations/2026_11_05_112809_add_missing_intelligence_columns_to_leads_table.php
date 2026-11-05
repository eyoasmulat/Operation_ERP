<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            if (! Schema::hasColumn('leads', 'score_source')) {
                $table->string('score_source', 20)->default('auto');
            }
            if (! Schema::hasColumn('leads', 'qualification_progress')) {
                $table->smallInteger('qualification_progress')->default(0);
            }
            if (! Schema::hasColumn('leads', 'first_contacted_at')) {
                $table->timestamp('first_contacted_at')->nullable();
            }
            if (! Schema::hasColumn('leads', 'last_contacted_at')) {
                $table->timestamp('last_contacted_at')->nullable();
            }
            if (! Schema::hasColumn('leads', 'first_response_time_minutes')) {
                $table->integer('first_response_time_minutes')->nullable();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $drop = array_filter([
                Schema::hasColumn('leads', 'first_response_time_minutes') ? 'first_response_time_minutes' : null,
                Schema::hasColumn('leads', 'last_contacted_at') ? 'last_contacted_at' : null,
                Schema::hasColumn('leads', 'first_contacted_at') ? 'first_contacted_at' : null,
                Schema::hasColumn('leads', 'qualification_progress') ? 'qualification_progress' : null,
                Schema::hasColumn('leads', 'score_source') ? 'score_source' : null,
            ]);

            if (! empty($drop)) {
                $table->dropColumn($drop);
            }
        });
    }
};
