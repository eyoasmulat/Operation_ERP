<?php

use App\Models\Status;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TYPE = 'ticket';

    private const TRANSITIONS = [
        ['new', 'waiting_customer'],
        ['triaged', 'waiting_customer'],
        ['reopened', 'waiting_customer'],
    ];

    public function up(): void
    {
        $now = now();

        DB::table('status_transitions')->upsert(
            array_map(fn (array $pair): array => [
                'type' => self::TYPE,
                'from_key' => $pair[0],
                'to_key' => $pair[1],
                'created_at' => $now,
                'updated_at' => $now,
            ], self::TRANSITIONS),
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
                $froms = array_column(self::TRANSITIONS, 0);
                $query->whereIn('from_key', $froms)
                    ->where('to_key', 'waiting_customer');
            })
            ->delete();

        Status::flushCache(self::TYPE);
    }
};
