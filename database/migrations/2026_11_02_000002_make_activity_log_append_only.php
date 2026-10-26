<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Real tamper protection: the database itself refuses to change or remove audit rows, whatever the
 * application code (or a person with raw SQL access through the app's connection) tries.
 *
 * PostgreSQL only: the triggers are skipped on other drivers (the test suite runs on SQLite), so the
 * append-only guarantee is enforced by the database in production only.
 *
 * `audit.allow_mutation` is reserved for a future, explicit `audit:prune` job and for the tamper test
 * of `audit:verify`. Nothing in the application sets it.
 *
 * Sorts after 2026_11_02_000001 because that migration backfills existing rows with UPDATE.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION audit_block_mutation() RETURNS trigger AS $$
BEGIN
    IF current_setting('audit.allow_mutation', true) = 'on' THEN
        IF TG_OP = 'DELETE' THEN
            RETURN OLD;
        END IF;

        RETURN NEW;
    END IF;

    RAISE EXCEPTION '% is append-only', TG_TABLE_NAME USING ERRCODE = 'integrity_constraint_violation';
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared('DROP TRIGGER IF EXISTS activity_log_block_mutation ON activity_log');
        DB::unprepared('DROP TRIGGER IF EXISTS activity_log_block_truncate ON activity_log');

        DB::unprepared('CREATE TRIGGER activity_log_block_mutation BEFORE UPDATE OR DELETE ON activity_log FOR EACH ROW EXECUTE FUNCTION audit_block_mutation()');
        DB::unprepared('CREATE TRIGGER activity_log_block_truncate BEFORE TRUNCATE ON activity_log FOR EACH STATEMENT EXECUTE FUNCTION audit_block_mutation()');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS activity_log_block_mutation ON activity_log');
        DB::unprepared('DROP TRIGGER IF EXISTS activity_log_block_truncate ON activity_log');
        // CASCADE also removes the same protection on audit_seals, whose triggers share this function.
        DB::unprepared('DROP FUNCTION IF EXISTS audit_block_mutation() CASCADE');
    }
};
