<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. follow_up_rules extensions (§8.1)
        Schema::table('follow_up_rules', function (Blueprint $table) {
            if (! Schema::hasColumn('follow_up_rules', 'conditions')) {
                $table->json('conditions')->nullable()->after('trigger_event');
            }
            if (! Schema::hasColumn('follow_up_rules', 'delay_minutes')) {
                $table->integer('delay_minutes')->default(0)->after('conditions');
            }
            if (! Schema::hasColumn('follow_up_rules', 'created_by_user_id')) {
                $table->foreignId('created_by_user_id')->nullable()->after('is_active')->constrained('users')->nullOnDelete();
            }
        });

        // 2. follow_up_rule_actions (§8.2)
        if (! Schema::hasTable('follow_up_rule_actions')) {
            Schema::create('follow_up_rule_actions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('follow_up_rule_id')->constrained('follow_up_rules')->cascadeOnDelete();
                $table->string('action_type', 50)->default('create_activity');
                $table->json('action_configuration')->nullable();
                $table->integer('position')->default(0);
                $table->timestamps();

                $table->unique(['follow_up_rule_id', 'position'], 'rule_action_position_unique');
            });
        }

        // 3. automation_executions (§8.3)
        if (! Schema::hasTable('automation_executions')) {
            Schema::create('automation_executions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('follow_up_rule_id')->constrained('follow_up_rules')->cascadeOnDelete();
                $table->string('trigger_event_id', 160);
                $table->string('entity_type', 60);
                $table->unsignedBigInteger('entity_id');
                $table->string('status', 30)->default('pending');
                $table->timestamp('scheduled_at');
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->integer('attempt_count')->default(0);
                $table->text('error_summary')->nullable();
                $table->timestamps();

                $table->unique(['follow_up_rule_id', 'trigger_event_id'], 'auto_exec_rule_event_unique');
                $table->index(['status', 'scheduled_at']);
                $table->index(['entity_type', 'entity_id']);
            });
        }

        // 4. leads scoring & intelligence extensions
        Schema::table('leads', function (Blueprint $table) {
            $table->unsignedBigInteger('owner_id')->nullable()->change();

            if (! Schema::hasColumn('leads', 'numerical_score')) {
                $table->integer('numerical_score')->default(15)->index()->after('notes');
            }
            if (! Schema::hasColumn('leads', 'score_badge')) {
                $table->string('score_badge', 20)->default('cold')->index()->after('numerical_score');
            }
            if (! Schema::hasColumn('leads', 'score_source')) {
                $table->string('score_source', 20)->default('auto')->after('score_badge');
            }
            if (! Schema::hasColumn('leads', 'qualification_progress')) {
                $table->smallInteger('qualification_progress')->default(0)->after('score_source');
            }
            if (! Schema::hasColumn('leads', 'first_contacted_at')) {
                $table->timestamp('first_contacted_at')->nullable()->after('qualification_progress');
            }
            if (! Schema::hasColumn('leads', 'last_contacted_at')) {
                $table->timestamp('last_contacted_at')->nullable()->after('first_contacted_at');
            }
            if (! Schema::hasColumn('leads', 'first_response_time_minutes')) {
                $table->integer('first_response_time_minutes')->nullable()->after('last_contacted_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            if (Schema::hasColumn('leads', 'numerical_score')) {
                $table->dropIndex(['numerical_score']);
            }
            if (Schema::hasColumn('leads', 'score_badge')) {
                $table->dropIndex(['score_badge']);
            }
            $table->dropColumn(array_filter([
                Schema::hasColumn('leads', 'first_response_time_minutes') ? 'first_response_time_minutes' : null,
                Schema::hasColumn('leads', 'last_contacted_at') ? 'last_contacted_at' : null,
                Schema::hasColumn('leads', 'first_contacted_at') ? 'first_contacted_at' : null,
                Schema::hasColumn('leads', 'qualification_progress') ? 'qualification_progress' : null,
                Schema::hasColumn('leads', 'score_source') ? 'score_source' : null,
                Schema::hasColumn('leads', 'score_badge') ? 'score_badge' : null,
                Schema::hasColumn('leads', 'numerical_score') ? 'numerical_score' : null,
            ]));
        });

        Schema::dropIfExists('automation_executions');
        Schema::dropIfExists('follow_up_rule_actions');

        Schema::table('follow_up_rules', function (Blueprint $table) {
            if (Schema::hasColumn('follow_up_rules', 'created_by_user_id')) {
                $table->dropConstrainedForeignId('created_by_user_id');
            }
            $table->dropColumn(array_filter([
                Schema::hasColumn('follow_up_rules', 'delay_minutes') ? 'delay_minutes' : null,
                Schema::hasColumn('follow_up_rules', 'conditions') ? 'conditions' : null,
            ]));
        });
    }
};
