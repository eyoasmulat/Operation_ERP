<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add score_override_reason to leads table
        Schema::table('leads', function (Blueprint $table) {
            if (! Schema::hasColumn('leads', 'score_override_reason')) {
                $table->string('score_override_reason', 500)->nullable()->after('score_source');
            }
        });

        // 2. Create lead_score_histories table
        if (! Schema::hasTable('lead_score_histories')) {
            Schema::create('lead_score_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
                $table->integer('numerical_score');
                $table->string('score_badge', 32);
                $table->string('score_source', 32); // 'calculated' | 'manual'
                $table->json('breakdown_json')->nullable();
                $table->string('override_reason', 500)->nullable();
                $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['lead_id', 'created_at']);
            });
        }

        // 3. Create crm_user_capacities table
        if (! Schema::hasTable('crm_user_capacities')) {
            Schema::create('crm_user_capacities', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->boolean('is_available')->default(true);
                $table->unsignedInteger('max_active_leads')->nullable();
                $table->json('eligible_sources_json')->nullable();
                $table->timestamps();
            });
        }

        // 4. Create lead_assignment_histories table
        if (! Schema::hasTable('lead_assignment_histories')) {
            Schema::create('lead_assignment_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
                $table->foreignId('previous_owner_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('new_owner_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('previous_assigned_to_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('new_assigned_to_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('assignment_strategy', 64); // 'manual', 'round_robin', 'load_balanced', 'intake_auto', 'bulk_reassign'
                $table->string('reason', 500)->nullable();
                $table->timestamp('assigned_at');
                $table->timestamps();

                $table->index(['lead_id', 'assigned_at']);
            });
        }

        // 5. Add meeting & performer columns to activities table
        Schema::table('activities', function (Blueprint $table) {
            if (! Schema::hasColumn('activities', 'performed_by_user_id')) {
                $table->foreignId('performed_by_user_id')->nullable()->after('assigned_to_id')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('activities', 'starts_at')) {
                $table->timestamp('starts_at')->nullable()->after('due_at');
            }
            if (! Schema::hasColumn('activities', 'ends_at')) {
                $table->timestamp('ends_at')->nullable()->after('starts_at');
            }
            if (! Schema::hasColumn('activities', 'meeting_mode')) {
                $table->string('meeting_mode', 32)->nullable()->after('location'); // 'in_person', 'video', 'phone'
            }
            if (! Schema::hasColumn('activities', 'meeting_url')) {
                $table->string('meeting_url')->nullable()->after('meeting_mode');
            }
            if (! Schema::hasColumn('activities', 'agenda')) {
                $table->text('agenda')->nullable()->after('meeting_url');
            }
            if (! Schema::hasColumn('activities', 'host_meeting_id')) {
                $table->foreignId('host_meeting_id')->nullable()->after('agenda')->constrained('meetings')->nullOnDelete();
            }
        });

        // 6. Create activity_external_attendees table
        if (! Schema::hasTable('activity_external_attendees')) {
            Schema::create('activity_external_attendees', function (Blueprint $table) {
                $table->id();
                $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
                $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
                $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
                $table->string('attendee_name')->nullable();
                $table->string('attendee_email')->nullable();
                $table->string('attendee_phone')->nullable();
                $table->string('attendance_status', 32)->default('invited'); // 'invited', 'confirmed', 'attended', 'no_show', 'declined'
                $table->timestamps();

                $table->index(['activity_id', 'contact_id']);
                $table->index(['activity_id', 'lead_id']);
            });
        }

        // 7. Add unique target indexes to activity_links
        if (Schema::hasTable('activity_links')) {
            Schema::table('activity_links', function (Blueprint $table) {
                // Unique per target per activity to prevent duplicate links
                $table->unique(['activity_id', 'lead_id'], 'uq_act_link_lead');
                $table->unique(['activity_id', 'customer_id'], 'uq_act_link_customer');
                $table->unique(['activity_id', 'opportunity_id'], 'uq_act_link_opp');
                $table->unique(['activity_id', 'contact_id'], 'uq_act_link_contact');
                $table->unique(['activity_id', 'organization_id'], 'uq_act_link_org');
                $table->unique(['activity_id', 'ticket_id'], 'uq_act_link_ticket');
            });
        }

        // 8. Create merge_histories table
        if (! Schema::hasTable('merge_histories')) {
            Schema::create('merge_histories', function (Blueprint $table) {
                $table->id();
                $table->string('entity_type', 32); // 'organization' | 'contact'
                $table->unsignedBigInteger('master_id');
                $table->unsignedBigInteger('merged_id');
                $table->json('merged_snapshot_json');
                $table->json('reassigned_counts_json');
                $table->foreignId('merged_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('reason', 500)->nullable();
                $table->timestamps();

                $table->index(['entity_type', 'master_id']);
                $table->index(['entity_type', 'merged_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('merge_histories');

        if (Schema::hasTable('activity_links')) {
            Schema::table('activity_links', function (Blueprint $table) {
                $table->dropUnique('uq_act_link_lead');
                $table->dropUnique('uq_act_link_customer');
                $table->dropUnique('uq_act_link_opp');
                $table->dropUnique('uq_act_link_contact');
                $table->dropUnique('uq_act_link_org');
                $table->dropUnique('uq_act_link_ticket');
            });
        }

        Schema::dropIfExists('activity_external_attendees');

        Schema::table('activities', function (Blueprint $table) {
            if (Schema::hasColumn('activities', 'host_meeting_id')) {
                $table->dropForeign(['host_meeting_id']);
            }
            if (Schema::hasColumn('activities', 'performed_by_user_id')) {
                $table->dropForeign(['performed_by_user_id']);
            }
            $table->dropColumn(array_filter([
                Schema::hasColumn('activities', 'host_meeting_id') ? 'host_meeting_id' : null,
                Schema::hasColumn('activities', 'agenda') ? 'agenda' : null,
                Schema::hasColumn('activities', 'meeting_url') ? 'meeting_url' : null,
                Schema::hasColumn('activities', 'meeting_mode') ? 'meeting_mode' : null,
                Schema::hasColumn('activities', 'ends_at') ? 'ends_at' : null,
                Schema::hasColumn('activities', 'starts_at') ? 'starts_at' : null,
                Schema::hasColumn('activities', 'performed_by_user_id') ? 'performed_by_user_id' : null,
            ]));
        });

        Schema::dropIfExists('lead_assignment_histories');
        Schema::dropIfExists('crm_user_capacities');
        Schema::dropIfExists('lead_score_histories');

        Schema::table('leads', function (Blueprint $table) {
            if (Schema::hasColumn('leads', 'score_override_reason')) {
                $table->dropColumn('score_override_reason');
            }
        });
    }
};
