<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('statuses', function (Blueprint $table) {
            $table->string('color', 32)->default('slate')->after('label');
            $table->boolean('is_active')->default(true)->after('color');
            $table->boolean('is_terminal')->default(false)->after('is_active');
            $table->boolean('is_closed')->default(false)->after('is_terminal');
            $table->boolean('requires_reason')->default(false)->after('is_closed');
            $table->boolean('gates_dependencies')->default(false)->after('requires_reason');
        });

        // Backfill existing rows in statuses from config arrays and current tones
        $this->backfillStatuses();
    }

    public function down(): void
    {
        Schema::table('statuses', function (Blueprint $table) {
            $table->dropColumn([
                'color',
                'is_active',
                'is_terminal',
                'is_closed',
                'requires_reason',
                'gates_dependencies',
            ]);
        });
    }

    private function backfillStatuses(): void
    {
        $types = [
            'project' => [
                'config' => config('projects.statuses', []),
                'colors' => [
                    'draft' => 'slate',
                    'planned' => 'indigo',
                    'active' => 'emerald',
                    'at_risk' => 'amber',
                    'on_hold' => 'amber',
                    'completed' => 'emerald',
                    'cancelled' => 'rose',
                ],
            ],
            'task' => [
                'config' => config('tasks.statuses', []),
                'colors' => [
                    'todo' => 'slate',
                    'in_progress' => 'indigo',
                    'blocked' => 'amber',
                    'in_review' => 'purple',
                    'completed' => 'emerald',
                    'cancelled' => 'rose',
                ],
            ],
            'ticket' => [
                'config' => config('tickets.statuses', []),
                'colors' => [
                    'new' => 'blue',
                    'triaged' => 'amber',
                    'in_progress' => 'indigo',
                    'blocked' => 'rose',
                    'resolved' => 'emerald',
                    'closed' => 'slate',
                    'reopened' => 'amber',
                ],
            ],
            'meeting' => [
                'config' => config('meetings.statuses', []),
                'colors' => [
                    'draft' => 'slate',
                    'scheduled' => 'indigo',
                    'completed' => 'emerald',
                    'cancelled' => 'rose',
                ],
            ],
            'weekly_plan' => [
                'config' => config('weekly_plans.statuses', []),
                'colors' => [
                    'draft' => 'slate',
                    'pending_approval' => 'amber',
                    'active' => 'indigo',
                    'closed' => 'emerald',
                    'cancelled' => 'rose',
                ],
            ],
            'document' => [
                'config' => config('documents.statuses', []),
                'colors' => [
                    'draft' => 'slate',
                    'in_review' => 'purple',
                    'approved' => 'emerald',
                    'rejected' => 'rose',
                ],
            ],
        ];

        foreach ($types as $type => $info) {
            $cfg = $info['config'];
            $colors = $info['colors'];
            $completed = (array) ($cfg['completed'] ?? []);
            $closed = (array) ($cfg['closed'] ?? []);
            $reasonRequired = (array) ($cfg['reason_required'] ?? []);
            $gated = (array) ($cfg['gated_by_dependencies'] ?? []);

            $rows = DB::table('statuses')->where('type', $type)->get();
            foreach ($rows as $row) {
                $isClosed = in_array($row->key, $closed, true);
                $isTerminal = in_array($row->key, $completed, true) || $isClosed;
                $reqReason = in_array($row->key, $reasonRequired, true);
                $gates = in_array($row->key, $gated, true);
                $color = $colors[$row->key] ?? 'slate';

                DB::table('statuses')->where('id', $row->id)->update([
                    'color' => $color,
                    'is_active' => true,
                    'is_terminal' => $isTerminal,
                    'is_closed' => $isClosed,
                    'requires_reason' => $reqReason,
                    'gates_dependencies' => $gates,
                ]);
            }
        }
    }
};
