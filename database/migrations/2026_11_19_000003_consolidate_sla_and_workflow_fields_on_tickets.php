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
            if (! Schema::hasColumn('tickets', 'sla_paused_at')) {
                $table->timestamp('sla_paused_at')->nullable()->after('sla_breach_alerted_at');
            }
            if (! Schema::hasColumn('tickets', 'sla_paused_seconds')) {
                $table->unsignedInteger('sla_paused_seconds')->default(0)->after('sla_paused_at');
            }
            if (! Schema::hasColumn('tickets', 'sla_warning_at')) {
                $table->timestamp('sla_warning_at')->nullable()->after('sla_paused_seconds');
            }
            if (! Schema::hasColumn('tickets', 'sla_warning_alerted_at')) {
                $table->timestamp('sla_warning_alerted_at')->nullable()->after('sla_warning_at');
            }
        });

        Schema::table('ticket_sla_policies', function (Blueprint $table): void {
            if (! Schema::hasColumn('ticket_sla_policies', 'is_24_7')) {
                $table->boolean('is_24_7')->default(true)->after('resolution_hours');
            }
        });

        if (Schema::hasTable('crm_ticket_meta') && Schema::hasColumns('crm_ticket_meta', ['first_response_at', 'sla_response_due_at'])) {
            $rows = DB::table('crm_ticket_meta')
                ->whereNotNull('first_response_at')
                ->orWhereNotNull('sla_response_due_at')
                ->get(['ticket_id', 'first_response_at', 'sla_response_due_at']);

            foreach ($rows as $row) {
                $ticket = DB::table('tickets')
                    ->where('id', $row->ticket_id)
                    ->first(['id', 'first_responded_at', 'first_response_due_at']);

                if ($ticket === null) {
                    continue;
                }

                $updates = [];
                if ($ticket->first_responded_at === null && $row->first_response_at !== null) {
                    $updates['first_responded_at'] = $row->first_response_at;
                }
                if ($ticket->first_response_due_at === null && $row->sla_response_due_at !== null) {
                    $updates['first_response_due_at'] = $row->sla_response_due_at;
                }

                if ($updates !== []) {
                    DB::table('tickets')->where('id', $row->ticket_id)->update($updates);
                }
            }

            Schema::table('crm_ticket_meta', function (Blueprint $table): void {
                $table->dropColumn(['first_response_at', 'sla_response_due_at']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('crm_ticket_meta') && ! Schema::hasColumn('crm_ticket_meta', 'first_response_at')) {
            Schema::table('crm_ticket_meta', function (Blueprint $table): void {
                $table->timestamp('first_response_at')->nullable()->after('opportunity_id');
                $table->timestamp('sla_response_due_at')->nullable()->after('first_response_at');
            });

            $rows = DB::table('crm_ticket_meta')
                ->join('tickets', 'tickets.id', '=', 'crm_ticket_meta.ticket_id')
                ->select(['crm_ticket_meta.id', 'tickets.first_responded_at', 'tickets.first_response_due_at'])
                ->get();

            foreach ($rows as $row) {
                DB::table('crm_ticket_meta')->where('id', $row->id)->update([
                    'first_response_at' => $row->first_responded_at,
                    'sla_response_due_at' => $row->first_response_due_at,
                ]);
            }
        }

        Schema::table('ticket_sla_policies', function (Blueprint $table): void {
            if (Schema::hasColumn('ticket_sla_policies', 'is_24_7')) {
                $table->dropColumn('is_24_7');
            }
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $drop = array_values(array_filter(
                ['sla_paused_at', 'sla_paused_seconds', 'sla_warning_at', 'sla_warning_alerted_at'],
                fn (string $col): bool => Schema::hasColumn('tickets', $col)
            ));

            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
