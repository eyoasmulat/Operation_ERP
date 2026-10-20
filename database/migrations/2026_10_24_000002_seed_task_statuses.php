<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TYPE = 'task';

    public function up(): void
    {
        $statuses = [
            'todo' => 'To Do',
            'in_progress' => 'In Progress',
            'blocked' => 'Blocked',
            'in_review' => 'In Review',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
        ];

        $transitions = [
            ['todo', 'in_progress'], ['todo', 'blocked'], ['todo', 'cancelled'],
            ['in_progress', 'blocked'], ['in_progress', 'in_review'], ['in_progress', 'completed'], ['in_progress', 'todo'], ['in_progress', 'cancelled'],
            ['blocked', 'todo'], ['blocked', 'in_progress'], ['blocked', 'cancelled'],
            ['in_review', 'in_progress'], ['in_review', 'completed'], ['in_review', 'cancelled'],
            ['completed', 'in_progress'],
            ['cancelled', 'todo'],
        ];

        $now = now();
        $order = 0;
        $rows = [];

        foreach ($statuses as $key => $label) {
            $rows[] = ['type' => self::TYPE, 'key' => $key, 'label' => $label, 'sort_order' => $order++, 'created_at' => $now, 'updated_at' => $now];
        }

        DB::table('statuses')->upsert($rows, ['type', 'key'], ['updated_at']);

        DB::table('status_transitions')->upsert(
            array_map(fn (array $pair) => ['type' => self::TYPE, 'from_key' => $pair[0], 'to_key' => $pair[1], 'created_at' => $now, 'updated_at' => $now], $transitions),
            ['type', 'from_key', 'to_key'],
            ['updated_at'],
        );
    }

    public function down(): void
    {
        DB::table('status_transitions')->where('type', self::TYPE)->delete();
        DB::table('statuses')->where('type', self::TYPE)->delete();
    }
};
