<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('weekly_commitments', function (Blueprint $table): void {
            $table->string('source', 30)->default('manual')->after('status');
            $table->date('planned_start_date')->nullable()->after('due_date');
            $table->date('planned_end_date')->nullable()->after('planned_start_date');
            $table->unsignedSmallInteger('part_number')->nullable()->after('planned_end_date');
            $table->string('part_label')->nullable()->after('part_number');

            $table->unique(['weekly_plan_id', 'task_id', 'part_number'], 'weekly_commitments_plan_task_part_unique');
        });
    }

    public function down(): void
    {
        Schema::table('weekly_commitments', function (Blueprint $table): void {
            $table->dropUnique('weekly_commitments_plan_task_part_unique');
            $table->dropColumn([
                'source',
                'planned_start_date',
                'planned_end_date',
                'part_number',
                'part_label',
            ]);
        });
    }
};
