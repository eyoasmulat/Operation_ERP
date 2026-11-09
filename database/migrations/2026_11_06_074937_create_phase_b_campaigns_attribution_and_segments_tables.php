<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Audience Segments
        Schema::create('crm_segments', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('entity_type')->default('lead'); // lead, contact, customer, organization
            $table->string('segment_type')->default('dynamic'); // dynamic, static
            $table->json('filter_rules_json')->nullable();
            $table->foreignId('owner_id')->constrained('users');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('crm_segment_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('segment_id')->constrained('crm_segments')->cascadeOnDelete();
            $table->string('entity_type');
            $table->unsignedBigInteger('entity_id');
            $table->foreignId('added_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['segment_id', 'entity_type', 'entity_id']);
            $table->index(['entity_type', 'entity_id']);
        });

        // 2. Marketing Campaigns
        Schema::create('campaigns', function (Blueprint $table): void {
            $table->id();
            $table->string('number')->unique();
            $table->string('name');
            $table->string('code')->nullable()->unique();
            $table->string('type'); // email, paid_search, paid_social, event, webinar, content, referral, outbound
            $table->string('channel')->nullable();
            $table->text('objective')->nullable();
            $table->string('status')->default('draft'); // draft, planned, active, paused, completed, cancelled
            $table->foreignId('owner_id')->constrained('users');
            $table->foreignId('assigned_to_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('currency', 3)->default('USD');
            $table->decimal('planned_budget', 15, 2)->default(0);
            $table->decimal('actual_spend', 15, 2)->default(0);
            $table->text('target_audience_summary')->nullable();
            $table->foreignId('target_segment_id')->nullable()->constrained('crm_segments')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        // 3. Campaign Lead Membership & Sales Handoff
        Schema::create('campaign_leads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_id')->constrained('campaigns')->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('touch_type')->default('first_touch'); // first_touch, last_touch, nurture_touch, conversion_touch
            $table->string('member_status')->default('responded'); // sent, responded, mql, sql_accepted, sql_rejected, converted
            $table->text('sales_handoff_reason')->nullable();
            $table->foreignId('handoff_reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handoff_reviewed_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['campaign_id', 'lead_id']);
        });

        // 4. Campaign Attribution Touches (Append-only history)
        Schema::create('campaign_attribution_touches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_id')->constrained('campaigns')->restrictOnDelete();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('opportunity_id')->nullable()->constrained('opportunities')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('touch_role'); // first_touch, last_touch, nurture, conversion
            $table->string('touch_channel')->nullable();
            $table->string('utm_source')->nullable();
            $table->string('utm_medium')->nullable();
            $table->string('utm_campaign')->nullable();
            $table->string('utm_content')->nullable();
            $table->timestamp('touched_at');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['lead_id', 'touched_at']);
            $table->index(['campaign_id', 'touched_at']);
        });

        // 5. Add Campaign Attribution Columns to Leads
        Schema::table('leads', function (Blueprint $table): void {
            $table->foreignId('first_touch_campaign_id')->nullable()->constrained('campaigns')->nullOnDelete();
            $table->foreignId('last_touch_campaign_id')->nullable()->constrained('campaigns')->nullOnDelete();
            $table->foreignId('conversion_campaign_id')->nullable()->constrained('campaigns')->nullOnDelete();
            $table->string('handoff_status')->nullable(); // mql, sql_accepted, sql_rejected
            $table->text('handoff_reason')->nullable();
        });

        // 6. Add Campaign Column to Opportunities
        Schema::table('opportunities', function (Blueprint $table): void {
            $table->foreignId('campaign_id')->nullable()->constrained('campaigns')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('opportunities', function (Blueprint $table): void {
            $table->dropForeign(['campaign_id']);
            $table->dropColumn('campaign_id');
        });

        Schema::table('leads', function (Blueprint $table): void {
            $table->dropForeign(['first_touch_campaign_id']);
            $table->dropForeign(['last_touch_campaign_id']);
            $table->dropForeign(['conversion_campaign_id']);
            $table->dropColumn([
                'first_touch_campaign_id',
                'last_touch_campaign_id',
                'conversion_campaign_id',
                'handoff_status',
                'handoff_reason',
            ]);
        });

        Schema::dropIfExists('campaign_attribution_touches');
        Schema::dropIfExists('campaign_leads');
        Schema::dropIfExists('campaigns');
        Schema::dropIfExists('crm_segment_members');
        Schema::dropIfExists('crm_segments');
    }
};
