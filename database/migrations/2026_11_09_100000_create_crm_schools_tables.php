<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_schools', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 32)->unique();
            $table->string('code', 64)->nullable()->unique();
            $table->string('name');

            // Entity bridges into existing CRM & ERP tables
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->foreignId('primary_contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('organizational_unit_id')->nullable()->constrained('organizational_units')->nullOnDelete();

            // Lookups
            $table->foreignId('school_type_id')->nullable()->constrained('lookups')->nullOnDelete();
            $table->unsignedBigInteger('lead_source_id')->nullable()->index();

            // Contact & address
            $table->string('contact_name')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 64)->nullable();
            $table->text('address')->nullable();

            // Bank & District hierarchy
            $table->string('bank_manager_name')->nullable();
            $table->string('bank_manager_phone', 64)->nullable();
            $table->string('bank_manager_branch_name')->nullable();
            $table->string('district_name')->nullable();
            $table->string('district_manager_name')->nullable();
            $table->string('district_manager_phone', 64)->nullable();

            // Sizing rollup
            $table->unsignedInteger('total_student_count')->default(0);
            $table->string('grade_from', 32)->nullable();
            $table->string('grade_to', 32)->nullable();

            // Ownership
            $table->foreignId('sales_owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('implementation_owner_id')->nullable()->constrained('users')->nullOnDelete();

            // Onboarding & status
            $table->string('onboarding_stage', 48)->default('lead')->index();
            $table->string('status', 32)->default('onboarding')->index();
            $table->timestamp('stage_entered_at')->nullable();
            $table->timestamp('go_live_at')->nullable();

            // KYC workflow
            $table->string('kyc_status', 32)->default('not_sent')->index();
            $table->string('kyc_token', 64)->nullable()->unique();
            $table->timestamp('kyc_sent_at')->nullable();
            $table->timestamp('kyc_received_at')->nullable();
            $table->timestamp('kyc_verified_at')->nullable();
            $table->foreignId('kyc_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('kyc_notes')->nullable();

            // Audit
            $table->text('notes')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('crm_school_branches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('crm_schools')->cascadeOnDelete();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('contact_name')->nullable();
            $table->string('contact_phone', 64)->nullable();
            $table->unsignedInteger('student_count')->default(0);
            $table->string('grade_from', 32)->nullable();
            $table->string('grade_to', 32)->nullable();
            $table->boolean('is_main')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('crm_school_checklist_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('crm_schools')->cascadeOnDelete();
            $table->string('stage_key', 48)->index();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status', 24)->default('pending')->index();
            $table->foreignId('assigned_to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_date')->nullable()->index();
            $table->unsignedSmallInteger('remind_days_before')->default(1);
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        if (Schema::hasTable('lookups')) {
            $defaults = (array) config('crm_schools.default_school_types', []);
            $now = now();

            foreach ($defaults as $position => $row) {
                $exists = DB::table('lookups')
                    ->where('type', 'school_types')
                    ->where('code', $row['code'])
                    ->exists();

                if (! $exists) {
                    DB::table('lookups')->insert([
                        'type' => 'school_types',
                        'code' => $row['code'],
                        'name' => $row['name'],
                        'color' => $row['color'] ?? 'blue',
                        'position' => $position,
                        'is_active' => true,
                        'is_terminal' => false,
                        'is_converted' => false,
                        'requires_due_date' => false,
                        'requires_start_end' => false,
                        'counts_as_lead_response' => false,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_school_checklist_items');
        Schema::dropIfExists('crm_school_branches');
        Schema::dropIfExists('crm_schools');
    }
};
