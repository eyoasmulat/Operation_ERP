<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** One seal per UTC day over the audit rows written since the previous seal. Append-only like activity_log. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_seals', function (Blueprint $table): void {
            $table->id();
            $table->date('period_date')->unique();
            $table->unsignedBigInteger('first_id')->nullable();
            $table->unsignedBigInteger('last_id')->nullable();
            $table->unsignedBigInteger('row_count')->default(0);
            $table->char('seal_hash', 64);
            $table->char('prev_seal_hash', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared('CREATE TRIGGER audit_seals_block_mutation BEFORE UPDATE OR DELETE ON audit_seals FOR EACH ROW EXECUTE FUNCTION audit_block_mutation()');
        DB::unprepared('CREATE TRIGGER audit_seals_block_truncate BEFORE TRUNCATE ON audit_seals FOR EACH STATEMENT EXECUTE FUNCTION audit_block_mutation()');
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_seals');
    }
};
