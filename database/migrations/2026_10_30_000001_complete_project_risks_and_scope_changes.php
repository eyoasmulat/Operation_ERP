<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('projects', 'original_planned_end_date')) {
            Schema::table('projects', function (Blueprint $table): void {
                $table->date('original_planned_end_date')->nullable()->after('planned_end_date');
            });

            DB::table('projects')->whereNull('original_planned_end_date')->update(['original_planned_end_date' => DB::raw('planned_end_date')]);
        }

        Schema::table('project_scope_changes', function (Blueprint $table): void {
            foreach (['requested_planned_end_date' => 'date', 'schedule_impact' => 'text', 'budget_impact' => 'text', 'deliverable_impact' => 'text', 'milestone_impact' => 'text', 'resource_impact' => 'text', 'risk_impact' => 'text', 'applied_at' => 'timestamp'] as $column => $type) {
                if (! Schema::hasColumn('project_scope_changes', $column)) {
                    $table->{$type}($column)->nullable();
                }
            }
        });

        if (! Schema::hasColumn('project_risks', 'closed_at')) {
            Schema::table('project_risks', function (Blueprint $table): void {
                $table->timestamp('closed_at')->nullable();
            });
        }

        if (! Schema::hasTable('project_risk_histories')) {
            Schema::create('project_risk_histories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('project_risk_id')->constrained('project_risks')->cascadeOnDelete();
                $table->string('event', 30);
                $table->string('from_status', 20)->nullable();
                $table->string('to_status', 20)->nullable();
                $table->unsignedSmallInteger('score')->nullable();
                $table->text('note')->nullable();
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['project_risk_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_risk_histories');

        Schema::table('project_risks', fn (Blueprint $table) => $table->dropColumn('closed_at'));
        Schema::table('project_scope_changes', fn (Blueprint $table) => $table->dropColumn(['requested_planned_end_date', 'schedule_impact', 'budget_impact', 'deliverable_impact', 'milestone_impact', 'resource_impact', 'risk_impact', 'applied_at']));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('original_planned_end_date'));
    }
};
