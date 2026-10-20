<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TYPE = 'meeting';

    public function up(): void
    {
        $statuses = [
            'draft' => 'Draft',
            'scheduled' => 'Scheduled',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
        ];

        $transitions = [
            ['draft', 'scheduled'],
            ['draft', 'cancelled'],
            ['scheduled', 'completed'],
            ['scheduled', 'cancelled'],
            ['completed', 'scheduled'],
        ];

        $now = now();
        $order = 0;
        $rows = [];

        foreach ($statuses as $key => $label) {
            $rows[] = [
                'type' => self::TYPE,
                'key' => $key,
                'label' => $label,
                'sort_order' => $order++,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('statuses')->upsert($rows, ['type', 'key'], ['label', 'sort_order', 'updated_at']);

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
