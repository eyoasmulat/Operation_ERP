<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_school_stages')) {
            Schema::create('crm_school_stages', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 64)->unique();
                $table->string('name', 255);
                $table->unsignedInteger('default_due_days')->nullable();
                $table->unsignedInteger('position')->default(0)->index();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('crm_school_checklist_templates')) {
            Schema::create('crm_school_checklist_templates', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('stage_id')->constrained('crm_school_stages')->cascadeOnDelete();
                $table->string('group_name', 128)->nullable();
                $table->string('title', 255);
                $table->unsignedInteger('default_due_days')->nullable();
                $table->unsignedInteger('default_remind_days')->default(1);
                $table->unsignedInteger('position')->default(0)->index();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('crm_school_checklist_items')) {
            Schema::table('crm_school_checklist_items', function (Blueprint $table): void {
                if (! Schema::hasColumn('crm_school_checklist_items', 'stage_id')) {
                    $table->foreignId('stage_id')->nullable()->after('school_id')->constrained('crm_school_stages')->nullOnDelete();
                }
                if (! Schema::hasColumn('crm_school_checklist_items', 'template_id')) {
                    $table->foreignId('template_id')->nullable()->after('stage_key')->constrained('crm_school_checklist_templates')->nullOnDelete();
                }
                if (! Schema::hasColumn('crm_school_checklist_items', 'group_name')) {
                    $table->string('group_name', 128)->nullable()->after('template_id');
                }
            });
        }

        $now = now();
        $stages = (array) config('crm_schools.stages', []);

        foreach ($stages as $code => $meta) {
            $stageRow = DB::table('crm_school_stages')->where('code', (string) $code)->first();

            if ($stageRow === null) {
                $stageId = DB::table('crm_school_stages')->insertGetId([
                    'code' => (string) $code,
                    'name' => (string) ($meta['label'] ?? $code),
                    'default_due_days' => isset($meta['default_due_days']) ? (int) $meta['default_due_days'] : null,
                    'position' => (int) ($meta['order'] ?? 0),
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $stageId = (int) $stageRow->id;
            }

            $groupName = isset($meta['group_name']) ? (string) $meta['group_name'] : null;

            foreach (($meta['items'] ?? []) as $idx => $itemDef) {
                $title = is_array($itemDef) ? (string) ($itemDef['title'] ?? '') : (string) $itemDef;
                $itemDueDays = is_array($itemDef) && isset($itemDef['default_due_days'])
                    ? (int) $itemDef['default_due_days']
                    : (isset($meta['default_due_days']) ? (int) $meta['default_due_days'] : null);
                $itemGroup = is_array($itemDef) && array_key_exists('group_name', $itemDef)
                    ? $itemDef['group_name']
                    : $groupName;

                if ($title === '') {
                    continue;
                }

                $exists = DB::table('crm_school_checklist_templates')
                    ->where('stage_id', $stageId)
                    ->where('title', $title)
                    ->exists();

                if (! $exists) {
                    DB::table('crm_school_checklist_templates')->insert([
                        'stage_id' => $stageId,
                        'group_name' => $itemGroup,
                        'title' => $title,
                        'default_due_days' => $itemDueDays,
                        'default_remind_days' => 1,
                        'position' => $idx + 1,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('crm_school_checklist_items')) {
            Schema::table('crm_school_checklist_items', function (Blueprint $table): void {
                if (Schema::hasColumn('crm_school_checklist_items', 'group_name')) {
                    $table->dropColumn('group_name');
                }
                if (Schema::hasColumn('crm_school_checklist_items', 'template_id')) {
                    $table->dropConstrainedForeignId('template_id');
                }
                if (Schema::hasColumn('crm_school_checklist_items', 'stage_id')) {
                    $table->dropConstrainedForeignId('stage_id');
                }
            });
        }

        Schema::dropIfExists('crm_school_checklist_templates');
        Schema::dropIfExists('crm_school_stages');
    }
};
