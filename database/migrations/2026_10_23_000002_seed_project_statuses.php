<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Default project statuses and the allowed moves between them, stored in the shared `statuses` /
 * `status_transitions` tables (type "project"). They are only a starting point: they can be edited in
 * those tables without touching code. Re-running only adds what is missing and never overwrites a
 * label or order someone has already changed.
 */
return new class extends Migration
{
    private const TYPE = 'project';

    public function up(): void
    {
        $statuses = [
            'draft' => 'Draft',
            'planned' => 'Planned',
            'active' => 'Active',
            'at_risk' => 'At Risk',
            'on_hold' => 'On Hold',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
        ];

        $transitions = [
            ['draft', 'planned'],
            ['draft', 'cancelled'],
            ['planned', 'active'],
            ['planned', 'on_hold'],
            ['planned', 'cancelled'],
            ['active', 'at_risk'],
            ['active', 'on_hold'],
            ['active', 'completed'],
            ['active', 'cancelled'],
            ['at_risk', 'active'],
            ['at_risk', 'on_hold'],
            ['at_risk', 'completed'],
            ['at_risk', 'cancelled'],
            ['on_hold', 'planned'],
            ['on_hold', 'active'],
            ['on_hold', 'cancelled'],
            ['completed', 'active'],
            ['cancelled', 'draft'],
        ];

        $now = now();
        $order = 0;

        $statusRows = [];
        foreach ($statuses as $key => $label) {
            $statusRows[] = ['type' => self::TYPE, 'key' => $key, 'label' => $label, 'sort_order' => $order++, 'created_at' => $now, 'updated_at' => $now];
        }

        // Existing rows are left as they are (updated_at only), so edited labels survive.
        DB::table('statuses')->upsert($statusRows, ['type', 'key'], ['updated_at']);

        DB::table('status_transitions')->upsert(
            array_map(fn (array $pair) => [
                'type' => self::TYPE,
                'from_key' => $pair[0],
                'to_key' => $pair[1],
                'created_at' => $now,
                'updated_at' => $now,
            ], $transitions),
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
