<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Parent/child tasks, configurable transition requirements and the Reviewed / Rejected task statuses.
 *
 * Every step checks what already exists, so the migration can be re-run safely after a partial run
 * (the previous version failed half way through on a mixed-column upsert).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tasks', 'parent_task_id')) {
            Schema::table('tasks', function (Blueprint $table): void {
                $table->foreignId('parent_task_id')->nullable()->after('project_id')->constrained('tasks')->nullOnDelete();
                $table->index('parent_task_id');
            });
        }

        if (! Schema::hasColumn('status_transitions', 'required_fields')) {
            Schema::table('status_transitions', function (Blueprint $table): void {
                $table->json('required_fields')->nullable()->after('to_key');
            });
        }

        if (! Schema::hasColumn('status_transitions', 'required_permission')) {
            Schema::table('status_transitions', function (Blueprint $table): void {
                $table->string('required_permission')->nullable()->after('required_fields');
            });
        }

        $now = now();

        // One consistent lifecycle order: ... In Review, Reviewed, Rejected, Completed, Cancelled.
        $statuses = [
            'todo' => ['To Do', 0],
            'in_progress' => ['In Progress', 1],
            'blocked' => ['Blocked', 2],
            'in_review' => ['In Review', 3],
            'reviewed' => ['Reviewed', 4],
            'rejected' => ['Rejected', 5],
            'completed' => ['Completed', 6],
            'cancelled' => ['Cancelled', 7],
        ];

        foreach ($statuses as $key => [$label, $order]) {
            $existing = DB::table('statuses')->where('type', 'task')->where('key', $key)->first();

            if ($existing === null) {
                DB::table('statuses')->insert(['type' => 'task', 'key' => $key, 'label' => $label, 'sort_order' => $order, 'created_at' => $now, 'updated_at' => $now]);
            } else {
                DB::table('statuses')->where('id', $existing->id)->update(['sort_order' => $order, 'updated_at' => $now]);
            }
        }

        // Approval is now a separate step after review: In Review -> Reviewed -> Completed.
        DB::table('status_transitions')->where('type', 'task')->where('from_key', 'in_review')->where('to_key', 'completed')->delete();

        // Who may take each step is decided by the task's reviewer / the review permissions in the
        // service; required_permission stays available for administrators to add per transition.
        $rules = [
            ['in_review', 'reviewed', ['reviewer_user_id']],
            ['in_review', 'rejected', ['reason']],
            ['reviewed', 'completed', ['reviewer_user_id']],
            ['reviewed', 'rejected', ['reason']],
            ['reviewed', 'in_progress', null],
            ['reviewed', 'cancelled', null],
            ['rejected', 'in_progress', null],
            ['rejected', 'cancelled', null],
        ];

        foreach ($rules as [$from, $to, $fields]) {
            $keys = ['type' => 'task', 'from_key' => $from, 'to_key' => $to];
            $values = ['required_fields' => $fields === null ? null : json_encode($fields), 'updated_at' => $now];

            if (DB::table('status_transitions')->where($keys)->exists()) {
                // An administrator may already have tuned this transition: keep their requirements.
                continue;
            }

            DB::table('status_transitions')->insert([...$keys, ...$values, 'required_permission' => null, 'created_at' => $now]);
        }
    }

    public function down(): void
    {
        $now = now();

        if (! DB::table('status_transitions')->where(['type' => 'task', 'from_key' => 'in_review', 'to_key' => 'completed'])->exists()) {
            DB::table('status_transitions')->insert(['type' => 'task', 'from_key' => 'in_review', 'to_key' => 'completed', 'created_at' => $now, 'updated_at' => $now]);
        }

        DB::table('status_transitions')->where('type', 'task')->where(fn ($q) => $q->whereIn('to_key', ['reviewed', 'rejected'])->orWhereIn('from_key', ['reviewed', 'rejected']))->delete();
        DB::table('statuses')->where('type', 'task')->whereIn('key', ['reviewed', 'rejected'])->delete();

        if (Schema::hasColumn('status_transitions', 'required_permission')) {
            Schema::table('status_transitions', fn (Blueprint $table) => $table->dropColumn('required_permission'));
        }

        if (Schema::hasColumn('status_transitions', 'required_fields')) {
            Schema::table('status_transitions', fn (Blueprint $table) => $table->dropColumn('required_fields'));
        }

        if (Schema::hasColumn('tasks', 'parent_task_id')) {
            Schema::table('tasks', fn (Blueprint $table) => $table->dropConstrainedForeignId('parent_task_id'));
        }
    }
};
