<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->string('workflow_area', 24)->default('project')->index()->after('ticket_number');
        });

        // Backfill existing tickets based on their links and ticket type
        DB::table('tickets')
            ->whereNull('project_id')
            ->whereNull('task_id')
            ->whereNull('ticket_type_id')
            ->update(['workflow_area' => 'bpo']);

        DB::table('tickets')
            ->whereNull('project_id')
            ->whereNull('task_id')
            ->whereNotNull('ticket_type_id')
            ->update(['workflow_area' => 'department']);

        $now = now();

        $bpoStatuses = [
            [
                'key' => 'new',
                'label' => 'New',
                'color' => 'blue',
                'sort_order' => 0,
                'is_active' => true,
                'is_terminal' => false,
                'is_closed' => false,
                'is_resolved' => false,
                'pauses_sla' => false,
                'is_blocked' => false,
                'is_reopen_target' => false,
                'requires_reason' => false,
                'gates_dependencies' => false,
            ],
            [
                'key' => 'open',
                'label' => 'Open',
                'color' => 'indigo',
                'sort_order' => 1,
                'is_active' => true,
                'is_terminal' => false,
                'is_closed' => false,
                'is_resolved' => false,
                'pauses_sla' => false,
                'is_blocked' => false,
                'is_reopen_target' => true,
                'requires_reason' => false,
                'gates_dependencies' => false,
            ],
            [
                'key' => 'closed',
                'label' => 'Closed',
                'color' => 'emerald',
                'sort_order' => 2,
                'is_active' => true,
                'is_terminal' => true,
                'is_closed' => true,
                'is_resolved' => true,
                'pauses_sla' => false,
                'is_blocked' => false,
                'is_reopen_target' => false,
                'requires_reason' => false,
                'gates_dependencies' => false,
            ],
        ];

        foreach ($bpoStatuses as $row) {
            $exists = DB::table('statuses')
                ->where('type', 'bpo_ticket')
                ->where('key', $row['key'])
                ->exists();

            if (! $exists) {
                DB::table('statuses')->insert([
                    'type' => 'bpo_ticket',
                    ...$row,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $bpoTransitions = [
            ['new', 'open'],
            ['new', 'closed'],
            ['open', 'closed'],
            ['closed', 'open'],
        ];

        foreach ($bpoTransitions as [$from, $to]) {
            $exists = DB::table('status_transitions')
                ->where('type', 'bpo_ticket')
                ->where('from_key', $from)
                ->where('to_key', $to)
                ->exists();

            if (! $exists) {
                DB::table('status_transitions')->insert([
                    'type' => 'bpo_ticket',
                    'from_key' => $from,
                    'to_key' => $to,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        if (Schema::hasTable('workflow_definitions')) {
            $exists = DB::table('workflow_definitions')->where('entity_type', 'bpo_ticket')->exists();
            if (! $exists) {
                DB::table('workflow_definitions')->insert([
                    'entity_type' => 'bpo_ticket',
                    'name' => 'BPO & Service Desk Tickets',
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('workflow_definitions')) {
            DB::table('workflow_definitions')->where('entity_type', 'bpo_ticket')->delete();
        }

        DB::table('status_transitions')->where('type', 'bpo_ticket')->delete();
        DB::table('statuses')->where('type', 'bpo_ticket')->delete();

        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropIndex(['workflow_area']);
            $table->dropColumn('workflow_area');
        });
    }
};
