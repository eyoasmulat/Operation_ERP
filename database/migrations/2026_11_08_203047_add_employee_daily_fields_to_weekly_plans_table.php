<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('weekly_plans', function (Blueprint $table): void {
            $table->string('plan_scope', 24)->default('unit')->after('plan_number')->index();
            $table->text('expected_weekly_deliverables')->nullable()->after('notes');
            $table->boolean('include_saturday')->default(false)->after('period_end');
        });

        // Backfill existing rows: whereNotNull('project_id') -> 'project', else 'unit'
        DB::table('weekly_plans')
            ->whereNotNull('project_id')
            ->update(['plan_scope' => 'project']);

        DB::table('weekly_plans')
            ->whereNull('project_id')
            ->update(['plan_scope' => 'unit']);
    }

    public function down(): void
    {
        Schema::table('weekly_plans', function (Blueprint $table): void {
            $table->dropIndex(['plan_scope']);
            $table->dropColumn(['plan_scope', 'expected_weekly_deliverables', 'include_saturday']);
        });
    }
};
