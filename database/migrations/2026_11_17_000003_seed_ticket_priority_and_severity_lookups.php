<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $items = [
            // Ticket Priorities
            ['type' => 'ticket_priorities', 'code' => 'low', 'name' => 'Low', 'color' => 'emerald', 'position' => 10],
            ['type' => 'ticket_priorities', 'code' => 'medium', 'name' => 'Medium', 'color' => 'blue', 'position' => 20],
            ['type' => 'ticket_priorities', 'code' => 'high', 'name' => 'High', 'color' => 'amber', 'position' => 30],
            ['type' => 'ticket_priorities', 'code' => 'critical', 'name' => 'Critical', 'color' => 'rose', 'position' => 40],

            // Ticket Severities
            ['type' => 'ticket_severities', 'code' => 'low', 'name' => 'Low', 'color' => 'emerald', 'position' => 10],
            ['type' => 'ticket_severities', 'code' => 'medium', 'name' => 'Medium', 'color' => 'blue', 'position' => 20],
            ['type' => 'ticket_severities', 'code' => 'high', 'name' => 'High', 'color' => 'amber', 'position' => 30],
            ['type' => 'ticket_severities', 'code' => 'critical', 'name' => 'Critical', 'color' => 'rose', 'position' => 40],
        ];

        foreach ($items as $item) {
            DB::table('lookups')->updateOrInsert(
                ['type' => $item['type'], 'code' => $item['code']],
                [
                    'name' => $item['name'],
                    'color' => $item['color'],
                    'position' => $item['position'],
                    'is_active' => true,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }
    }

    public function down(): void
    {
        DB::table('lookups')
            ->whereIn('type', ['ticket_priorities', 'ticket_severities'])
            ->delete();
    }
};
