<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Audit schema v2: request context, severity, outcome, retention class and the indexes the explorer needs.
 *
 * The backfill below is the ONLY place existing audit rows are touched, and it must run before the
 * append-only triggers exist (2026_11_02_000002 sorts after this file on purpose).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_log', function (Blueprint $table): void {
            $columns = [
                'request_id' => fn () => $table->uuid('request_id')->nullable(),
                'batch_uuid' => fn () => $table->uuid('batch_uuid')->nullable(),
                'source' => fn () => $table->string('source', 16)->nullable(),
                'module' => fn () => $table->string('module', 64)->nullable(),
                'route_name' => fn () => $table->string('route_name', 128)->nullable(),
                'http_method' => fn () => $table->string('http_method', 8)->nullable(),
                'user_agent' => fn () => $table->string('user_agent', 255)->nullable(),
                'session_id_hash' => fn () => $table->string('session_id_hash', 64)->nullable(),
                'impersonator_id' => fn () => $table->unsignedBigInteger('impersonator_id')->nullable(),
                'outcome' => fn () => $table->string('outcome', 12)->default('success'),
                'severity' => fn () => $table->string('severity', 12)->default('info'),
                'is_sensitive' => fn () => $table->boolean('is_sensitive')->default(false),
                'retention_class' => fn () => $table->string('retention_class', 16)->default('operational'),
                'legal_hold' => fn () => $table->boolean('legal_hold')->default(false),
            ];

            foreach ($columns as $name => $define) {
                if (! Schema::hasColumn('activity_log', $name)) {
                    $define();
                }
            }
        });

        $this->backfill();
        $this->createIndexes();
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            foreach ($this->indexes() as $name => $unused) {
                DB::statement("DROP INDEX IF EXISTS {$name}");
            }

            DB::statement('DROP INDEX IF EXISTS audit_sensitive_created_at_index');
        } else {
            Schema::table('activity_log', function (Blueprint $table): void {
                $table->dropIndex('audit_subject_created_index');
                $table->dropIndex('audit_causer_created_index');
                $table->dropIndex('audit_module_event_created_index');
                $table->dropIndex('audit_request_id_index');
                $table->dropIndex('audit_batch_uuid_index');
                $table->dropIndex('audit_severity_created_index');
                $table->dropIndex('audit_sensitive_created_at_index');
            });
        }

        Schema::table('activity_log', function (Blueprint $table): void {
            $drop = array_values(array_filter([
                'request_id', 'batch_uuid', 'source', 'module', 'route_name', 'http_method', 'user_agent',
                'session_id_hash', 'impersonator_id', 'outcome', 'severity', 'is_sensitive', 'retention_class', 'legal_hold',
            ], fn (string $column) => Schema::hasColumn('activity_log', $column)));

            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }

    private function backfill(): void
    {
        DB::table('activity_log')->whereNull('module')->update(['module' => DB::raw('log_name')]);

        $security = ['auth.%', 'role.%', 'grant.%', 'cross_unit_access.%', 'resource_share.%', 'unit_role.%', 'account.%', 'user.%', 'audit.%'];
        $hr = ['employee%', 'leave%', 'performance%', 'attendance%'];

        // Login and logout are high-volume access noise; every other auth.* event is security evidence.
        DB::table('activity_log')->where('retention_class', 'operational')->whereIn('event', ['auth.login', 'auth.logout'])
            ->update(['retention_class' => 'access_noise']);

        DB::table('activity_log')->where('retention_class', 'operational')->where(function ($query) use ($security): void {
            foreach ($security as $pattern) {
                $query->orWhere('event', 'like', $pattern);
            }
        })->update(['retention_class' => 'security']);

        DB::table('activity_log')->where('retention_class', 'operational')->where(function ($query) use ($hr): void {
            foreach ($hr as $pattern) {
                $query->orWhere('event', 'like', $pattern);
            }
        })->update(['retention_class' => 'hr']);
    }

    /** @return array<string, string> index name => column list */
    private function indexes(): array
    {
        return [
            'audit_subject_created_index' => 'subject_type, subject_id, created_at',
            'audit_causer_created_index' => 'causer_type, causer_id, created_at',
            'audit_module_event_created_index' => 'module, event, created_at',
            'audit_request_id_index' => 'request_id',
            'audit_batch_uuid_index' => 'batch_uuid',
            'audit_severity_created_index' => 'severity, created_at',
        ];
    }

    private function createIndexes(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            foreach ($this->indexes() as $name => $columns) {
                DB::statement("CREATE INDEX IF NOT EXISTS {$name} ON activity_log ({$columns})");
            }

            DB::statement('CREATE INDEX IF NOT EXISTS audit_sensitive_created_at_index ON activity_log (created_at) WHERE is_sensitive');
        } else {
            Schema::table('activity_log', function (Blueprint $table): void {
                $table->index(['subject_type', 'subject_id', 'created_at'], 'audit_subject_created_index');
                $table->index(['causer_type', 'causer_id', 'created_at'], 'audit_causer_created_index');
                $table->index(['module', 'event', 'created_at'], 'audit_module_event_created_index');
                $table->index('request_id', 'audit_request_id_index');
                $table->index('batch_uuid', 'audit_batch_uuid_index');
                $table->index(['severity', 'created_at'], 'audit_severity_created_index');
                $table->index(['is_sensitive', 'created_at'], 'audit_sensitive_created_at_index');
            });
        }
    }
};
