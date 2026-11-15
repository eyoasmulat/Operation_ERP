<?php

use App\Models\Status;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TYPE = 'ticket';

    public function up(): void
    {
        $now = now();

        DB::table('statuses')->upsert([
            [
                'type' => self::TYPE,
                'key' => 'waiting_customer',
                'label' => 'Waiting on Customer',
                'color' => 'amber',
                'sort_order' => 3,
                'is_active' => true,
                'is_terminal' => false,
                'is_closed' => false,
                'requires_reason' => false,
                'gates_dependencies' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ], ['type', 'key'], ['label', 'color', 'sort_order', 'is_active', 'updated_at']);

        $transitions = [
            ['in_progress', 'waiting_customer'],
            ['waiting_customer', 'in_progress'],
            ['waiting_customer', 'resolved'],
            ['blocked', 'waiting_customer'],
            ['waiting_customer', 'cancelled'],
        ];

        DB::table('status_transitions')->upsert(
            array_map(fn (array $pair): array => [
                'type' => self::TYPE,
                'from_key' => $pair[0],
                'to_key' => $pair[1],
                'created_at' => $now,
                'updated_at' => $now,
            ], $transitions),
            ['type', 'from_key', 'to_key'],
            ['updated_at'],
        );

        Status::flushCache(self::TYPE);
    }

    public function down(): void
    {
        DB::table('status_transitions')
            ->where('type', self::TYPE)
            ->where(function ($query): void {
                $query->where('from_key', 'waiting_customer')
                    ->orWhere('to_key', 'waiting_customer');
            })
            ->delete();

        DB::table('statuses')
            ->where('type', self::TYPE)
            ->where('key', 'waiting_customer')
            ->delete();

        Status::flushCache(self::TYPE);
    }
};
