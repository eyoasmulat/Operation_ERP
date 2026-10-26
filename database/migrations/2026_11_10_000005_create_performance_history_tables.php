<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Historical records: every submit, return, approval, release and amendment is kept, append-only at database level. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('performance_review_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('performance_review_id')->constrained('performance_reviews')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('event', 24); // self_submitted | manager_submitted | returned | approved | released | amended
            $table->text('payload'); // encrypted JSON of the whole review at that moment
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['performance_review_id', 'version'], 'performance_review_snapshots_version_unique');
        });

        Schema::create('performance_review_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('performance_review_id')->constrained('performance_reviews')->restrictOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->text('reason')->nullable(); // encrypted
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['performance_review_id', 'created_at'], 'performance_review_status_history_review_index');
        });

        // Append-only triggers are PostgreSQL-only (tests run on SQLite).
        if (DB::getDriverName() === 'pgsql') {
            foreach (['performance_review_snapshots', 'performance_review_status_history'] as $table) {
                DB::unprepared("CREATE TRIGGER {$table}_block_mutation BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION audit_block_mutation()");
                DB::unprepared("CREATE TRIGGER {$table}_block_truncate BEFORE TRUNCATE ON {$table} FOR EACH STATEMENT EXECUTE FUNCTION audit_block_mutation()");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('performance_review_status_history');
        Schema::dropIfExists('performance_review_snapshots');
    }
};
