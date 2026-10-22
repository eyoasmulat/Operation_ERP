<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->foreignId('parent_task_id')->nullable()->after('project_id')->constrained('tasks')->nullOnDelete();
            $table->index('parent_task_id');
        });

        Schema::table('status_transitions', function (Blueprint $table): void {
            $table->json('required_fields')->nullable()->after('to_key');
            $table->string('required_permission')->nullable()->after('required_fields');
        });

        $now = now();
        $statuses = [
            ['type' => 'task', 'key' => 'reviewed', 'label' => 'Reviewed', 'sort_order' => 4],
            ['type' => 'task', 'key' => 'rejected', 'label' => 'Rejected', 'sort_order' => 5],
        ];
        DB::table('statuses')->upsert(
            array_map(fn (array $status): array => [...$status, 'created_at' => $now, 'updated_at' => $now], $statuses),
            ['type', 'key'],
            ['label', 'sort_order', 'updated_at'],
        );

        DB::table('status_transitions')->where('type', 'task')->where('from_key', 'in_review')->where('to_key', 'completed')->delete();
        DB::table('status_transitions')->upsert([
            ['type' => 'task', 'from_key' => 'in_review', 'to_key' => 'reviewed', 'required_fields' => json_encode(['reviewer_user_id']), 'required_permission' => 'tasks.change_status', 'created_at' => $now, 'updated_at' => $now],
            ['type' => 'task', 'from_key' => 'reviewed', 'to_key' => 'completed', 'required_fields' => null, 'required_permission' => 'tasks.change_status', 'created_at' => $now, 'updated_at' => $now],
            ['type' => 'task', 'from_key' => 'in_review', 'to_key' => 'rejected', 'required_fields' => json_encode(['reason']), 'required_permission' => 'tasks.change_status', 'created_at' => $now, 'updated_at' => $now],
            ['type' => 'task', 'from_key' => 'rejected', 'to_key' => 'in_progress', 'required_fields' => null, 'required_permission' => 'tasks.change_status', 'created_at' => $now, 'updated_at' => $now],
        ], ['type', 'from_key', 'to_key'], ['required_fields', 'required_permission', 'updated_at']);
    }

    public function down(): void
    {
        $now = now();
        DB::table('status_transitions')->insertOrIgnore([
            ['type' => 'task', 'from_key' => 'in_review', 'to_key' => 'completed', 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('status_transitions')->where('type', 'task')->whereIn('to_key', ['reviewed', 'rejected'])->delete();
        DB::table('statuses')->where('type', 'task')->whereIn('key', ['reviewed', 'rejected'])->delete();
        Schema::table('status_transitions', function (Blueprint $table): void {
            $table->dropColumn(['required_fields', 'required_permission']);
        });
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('parent_task_id');
        });
    }
};