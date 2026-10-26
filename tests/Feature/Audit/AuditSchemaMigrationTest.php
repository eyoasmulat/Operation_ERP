<?php

namespace Tests\Feature\Audit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuditSchemaMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const SCHEMA = 'database/migrations/2026_11_02_000001_add_context_columns_to_activity_log_table.php';

    private const TRIGGERS = 'database/migrations/2026_11_02_000002_make_activity_log_append_only.php';

    public function test_the_context_columns_and_indexes_exist(): void
    {
        foreach (['request_id', 'batch_uuid', 'source', 'module', 'route_name', 'http_method', 'user_agent', 'session_id_hash',
            'impersonator_id', 'outcome', 'severity', 'is_sensitive', 'retention_class', 'legal_hold'] as $column) {
            $this->assertTrue(Schema::hasColumn('activity_log', $column), $column);
        }

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $indexes = collect(DB::select("select indexname from pg_indexes where tablename = 'activity_log'"))->pluck('indexname');

        foreach (['audit_subject_created_index', 'audit_causer_created_index', 'audit_module_event_created_index', 'audit_request_id_index',
            'audit_batch_uuid_index', 'audit_severity_created_index', 'audit_sensitive_created_at_index'] as $index) {
            $this->assertContains($index, $indexes);
        }
    }

    public function test_the_migration_is_idempotent_and_backfills_existing_rows(): void
    {
        $triggers = require base_path(self::TRIGGERS);
        $schema = require base_path(self::SCHEMA);

        // Go back to the old shape, with legacy rows that have no context columns.
        $triggers->down();
        $schema->down();

        $row = fn (string $event) => ['log_name' => explode('.', $event)[0], 'description' => $event, 'event' => $event, 'created_at' => now(), 'updated_at' => now(), 'properties' => '{}'];

        DB::table('activity_log')->insert([
            $row('role.created'), $row('auth.login'), $row('auth.lockout'), $row('leave.approved'), $row('task.created'),
        ]);

        // Running it twice must not fail or change the result.
        $schema->up();
        $schema->up();
        $triggers->up();

        $retention = DB::table('activity_log')->pluck('retention_class', 'event');

        $this->assertSame('security', $retention['role.created']);
        $this->assertSame('access_noise', $retention['auth.login']);
        $this->assertSame('security', $retention['auth.lockout']);
        $this->assertSame('hr', $retention['leave.approved']);
        $this->assertSame('operational', $retention['task.created']);
        $this->assertSame('role', DB::table('activity_log')->where('event', 'role.created')->value('module'));
    }
}
