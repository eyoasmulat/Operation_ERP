<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Named, versioned workflow definitions plus richer transition rules
 * (safe conditions, notifications, escalations, whitelist actions).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflows', function (Blueprint $table): void {
            $table->id();
            $table->string('entity_type', 50)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('trigger', 50)->default('status_change');
            $table->boolean('is_active')->default(true);
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->timestamps();
        });

        if (! Schema::hasColumn('status_transitions', 'conditions')) {
            Schema::table('status_transitions', function (Blueprint $table): void {
                $table->json('conditions')->nullable()->after('required_permission');
                $table->json('notify_targets')->nullable()->after('conditions');
                $table->unsignedInteger('escalate_after_hours')->nullable()->after('notify_targets');
                $table->json('escalate_targets')->nullable()->after('escalate_after_hours');
                $table->json('actions')->nullable()->after('escalate_targets');
            });
        }

        Schema::create('workflow_escalations', function (Blueprint $table): void {
            $table->id();
            $table->string('entity_type', 50);
            $table->unsignedBigInteger('entity_id');
            $table->string('status_key', 50);
            $table->foreignId('status_transition_id')->nullable()->constrained('status_transitions')->nullOnDelete();
            $table->timestamp('due_at');
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['entity_type', 'entity_id', 'resolved_at']);
            $table->index(['due_at', 'resolved_at', 'notified_at']);
        });

        $now = now();
        $definitions = [
            ['project', 'Project workflow', 'Status moves for projects.'],
            ['task', 'Task workflow', 'Status moves, review and approval for tasks.'],
            ['document', 'Document workflow', 'Review and approval for controlled documents.'],
            ['ticket', 'Ticket workflow', 'Status moves for tickets, issues and risks.'],
            ['meeting', 'Meeting workflow', 'Status moves for meetings.'],
            ['weekly_plan', 'Weekly plan workflow', 'Draft, approval and close for weekly plans.'],
        ];

        foreach ($definitions as [$type, $name, $description]) {
            if (DB::table('workflows')->where('entity_type', $type)->exists()) {
                continue;
            }

            DB::table('workflows')->insert([
                'entity_type' => $type,
                'name' => $name,
                'description' => $description,
                'version' => 1,
                'trigger' => 'status_change',
                'is_active' => true,
                'effective_from' => null,
                'effective_to' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_escalations');

        if (Schema::hasColumn('status_transitions', 'conditions')) {
            Schema::table('status_transitions', function (Blueprint $table): void {
                $table->dropColumn(['conditions', 'notify_targets', 'escalate_after_hours', 'escalate_targets', 'actions']);
            });
        }

        Schema::dropIfExists('workflows');
    }
};
