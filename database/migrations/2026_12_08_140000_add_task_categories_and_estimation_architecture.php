<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const WEIGHTED_TABLES = [
        'tasks',
        'project_milestones',
        'project_deliverables',
    ];

    public function up(): void
    {
        Schema::create('task_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120)->unique();
            $table->unsignedSmallInteger('weight')->default(1);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Round and clamp existing weights to 1..100 before narrowing the column type.
        foreach (self::WEIGHTED_TABLES as $tableName) {
            DB::table($tableName)
                ->whereNull('progress_weight')
                ->orWhere('progress_weight', '<', 1)
                ->update(['progress_weight' => 1]);

            DB::table($tableName)
                ->where('progress_weight', '>', 100)
                ->update(['progress_weight' => 100]);

            DB::table($tableName)->update([
                'progress_weight' => DB::raw('ROUND(progress_weight)'),
            ]);

            Schema::table($tableName, function (Blueprint $table): void {
                $table->unsignedSmallInteger('progress_weight')->default(1)->change();
            });
        }

        Schema::table('tasks', function (Blueprint $table): void {
            $table->foreignId('task_category_id')
                ->nullable()
                ->after('deliverable_id')
                ->constrained('task_categories')
                ->nullOnDelete();
            $table->string('weight_source', 20)
                ->nullable()
                ->after('progress_weight');
            $table->decimal('actual_duration_hours', 8, 2)
                ->nullable()
                ->after('estimated_hours');
        });

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'pgsql'], true)) {
            try {
                DB::statement('ALTER TABLE task_categories ADD CONSTRAINT chk_task_categories_weight CHECK (weight >= 1 AND weight <= 100)');
                foreach (self::WEIGHTED_TABLES as $tableName) {
                    DB::statement("ALTER TABLE {$tableName} ADD CONSTRAINT chk_{$tableName}_progress_weight CHECK (progress_weight >= 1 AND progress_weight <= 100)");
                }
            } catch (Throwable) {
                // Older MariaDB/MySQL engines without ALTER CHECK support still rely on FormRequest + service clamping.
            }
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            foreach (self::WEIGHTED_TABLES as $tableName) {
                try {
                    DB::statement("ALTER TABLE {$tableName} DROP CHECK chk_{$tableName}_progress_weight");
                } catch (Throwable) {
                }
            }
        } elseif ($driver === 'pgsql') {
            foreach (self::WEIGHTED_TABLES as $tableName) {
                try {
                    DB::statement("ALTER TABLE {$tableName} DROP CONSTRAINT IF EXISTS chk_{$tableName}_progress_weight");
                } catch (Throwable) {
                }
            }
        }

        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('task_category_id');
            $table->dropColumn(['weight_source', 'actual_duration_hours']);
        });

        foreach (self::WEIGHTED_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->decimal('progress_weight', 10, 2)->default(1)->change();
            });
        }

        Schema::dropIfExists('task_categories');
    }
};
