<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('crm_ticket_meta', 'organization_id')) {
            Schema::table('crm_ticket_meta', function (Blueprint $table): void {
                $table->foreignId('organization_id')->nullable()->after('ticket_id')->constrained('organizations')->nullOnDelete();
            });
        }

        Schema::create('ticket_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('ticket_categories')->nullOnDelete();
            $table->string('name', 120);
            $table->string('code', 60)->unique();
            $table->string('scope', 30)->default('all');
            $table->text('description')->nullable();
            $table->string('color', 30)->default('slate');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'scope', 'sort_order'], 'ticket_cat_active_scope_idx');
        });

        Schema::create('ticket_category_ticket', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('ticket_category_id')->constrained('ticket_categories')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['ticket_id', 'ticket_category_id'], 'ticket_cat_ticket_unique');
        });

        Schema::create('ticket_assignees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamps();

            $table->unique(['ticket_id', 'user_id'], 'ticket_assignees_unique');
            $table->index('user_id');
        });

        Schema::create('ticket_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk', 40)->default('local');
            $table->string('path', 500);
            $table->string('original_name', 255);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('kind', 30)->default('attachment');
            $table->timestamps();

            $table->index(['ticket_id', 'kind'], 'ticket_attachments_kind_idx');
        });

        Schema::create('ticket_field_definitions', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('key', 80)->unique();
            $table->string('field_type', 30)->default('text');
            $table->json('options')->nullable();
            $table->string('placeholder', 255)->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('is_filterable')->default(false);
            $table->boolean('show_in_table')->default(false);
            $table->boolean('is_global')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('ticket_category_field', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_category_id')->constrained('ticket_categories')->cascadeOnDelete();
            $table->foreignId('ticket_field_definition_id')->constrained('ticket_field_definitions')->cascadeOnDelete();
            $table->boolean('is_required_override')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['ticket_category_id', 'ticket_field_definition_id'], 'ticket_cat_field_unique');
        });

        Schema::create('ticket_field_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('ticket_field_definition_id')->constrained('ticket_field_definitions')->cascadeOnDelete();
            $table->string('value_text', 500)->nullable();
            $table->text('value_long')->nullable();
            $table->timestamps();

            $table->unique(['ticket_id', 'ticket_field_definition_id'], 'ticket_field_val_unique');
            $table->index(['ticket_field_definition_id', 'value_text'], 'ticket_field_val_lookup_idx');
        });

        Schema::create('ticket_sla_policies', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('priority', 40);
            $table->foreignId('ticket_category_id')->nullable()->constrained('ticket_categories')->nullOnDelete();
            $table->unsignedInteger('response_hours');
            $table->unsignedInteger('resolution_hours');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['priority', 'ticket_category_id'], 'ticket_sla_priority_cat_unique');
        });

        Schema::create('ticket_escalation_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('trigger_type', 40);
            $table->string('priority', 40)->nullable();
            $table->string('severity', 40)->nullable();
            $table->foreignId('ticket_category_id')->nullable()->constrained('ticket_categories')->nullOnDelete();
            $table->unsignedInteger('delay_minutes')->default(0);
            $table->string('notify_target', 40)->default('reviewer');
            $table->foreignId('notify_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('ticket_escalation_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('ticket_escalation_rule_id')->constrained('ticket_escalation_rules')->cascadeOnDelete();
            $table->timestamp('triggered_at');
            $table->json('notified_user_ids')->nullable();
            $table->timestamps();

            $table->unique(['ticket_id', 'ticket_escalation_rule_id'], 'ticket_esc_log_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_escalation_logs');
        Schema::dropIfExists('ticket_escalation_rules');
        Schema::dropIfExists('ticket_sla_policies');
        Schema::dropIfExists('ticket_field_values');
        Schema::dropIfExists('ticket_category_field');
        Schema::dropIfExists('ticket_field_definitions');
        Schema::dropIfExists('ticket_attachments');
        Schema::dropIfExists('ticket_assignees');
        Schema::dropIfExists('ticket_category_ticket');
        Schema::dropIfExists('ticket_categories');

        if (Schema::hasColumn('crm_ticket_meta', 'organization_id')) {
            Schema::table('crm_ticket_meta', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('organization_id');
            });
        }
    }
};
