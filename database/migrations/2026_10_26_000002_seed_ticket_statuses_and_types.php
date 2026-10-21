<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TYPE = 'ticket';

    public function up(): void
    {
        $statuses = [
            'new' => 'New',
            'triaged' => 'Triaged',
            'in_progress' => 'In Progress',
            'blocked' => 'Blocked',
            'resolved' => 'Resolved',
            'closed' => 'Closed',
            'reopened' => 'Reopened',
            'cancelled' => 'Cancelled',
        ];

        $transitions = [
            ['new', 'triaged'], ['new', 'in_progress'], ['new', 'cancelled'],
            ['triaged', 'in_progress'], ['triaged', 'blocked'], ['triaged', 'cancelled'],
            ['in_progress', 'blocked'], ['in_progress', 'resolved'], ['in_progress', 'cancelled'],
            ['blocked', 'in_progress'], ['blocked', 'cancelled'],
            ['resolved', 'closed'], ['resolved', 'reopened'],
            ['reopened', 'in_progress'], ['reopened', 'blocked'], ['reopened', 'cancelled'],
            ['closed', 'reopened'],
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

        $types = [
            ['name' => 'Operational issue', 'code' => 'OPS_ISSUE', 'kind' => 'issue', 'description' => 'Day-to-day operational problem'],
            ['name' => 'Project defect', 'code' => 'PROJ_DEFECT', 'kind' => 'issue', 'description' => 'Defect on a project deliverable or process'],
            ['name' => 'Risk', 'code' => 'RISK', 'kind' => 'risk', 'description' => 'Identified risk to track and mitigate'],
            ['name' => 'Blocker', 'code' => 'BLOCKER', 'kind' => 'blocker', 'description' => 'Something blocking progress on work'],
            ['name' => 'Service request', 'code' => 'SVC_REQ', 'kind' => 'request', 'description' => 'Request for support or change'],
            ['name' => 'General incident', 'code' => 'INCIDENT', 'kind' => 'other', 'description' => 'General incident record'],
        ];

        foreach ($types as $type) {
            DB::table('ticket_types')->updateOrInsert(
                ['code' => $type['code']],
                [
                    ...$type,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }
    }

    public function down(): void
    {
        DB::table('status_transitions')->where('type', self::TYPE)->delete();
        DB::table('statuses')->where('type', self::TYPE)->delete();
        DB::table('ticket_types')->whereIn('code', [
            'OPS_ISSUE', 'PROJ_DEFECT', 'RISK', 'BLOCKER', 'SVC_REQ', 'INCIDENT',
        ])->delete();
    }
};
