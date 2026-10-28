<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1 of folding CRM tickets into the general ticket module.
 *
 *  - tickets.customer_id            : link a general ticket to a CRM customer
 *  - tickets.legacy_crm_ticket_id   : remembers where a migrated row came from
 *  - ticket type "Customer support" : the type all migrated CRM tickets get
 *  - copies crm_tickets (+ comments) into tickets / ticket_comments
 *
 * The crm_* tables are NOT dropped here. That happens in phase 2.
 */
return new class extends Migration
{
    /** CRM status value => general ticket status key. Unknown values fall back to "new". */
    private const STATUS_MAP = [
        'open' => 'new',
        'new' => 'new',
        'in_progress' => 'in_progress',
        'pending' => 'blocked',
        'waiting' => 'blocked',
        'on_hold' => 'blocked',
        'resolved' => 'resolved',
        'closed' => 'closed',
        'reopened' => 'reopened',
    ];

    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('task_id')
                ->constrained('customers')->nullOnDelete();
            $table->unsignedBigInteger('legacy_crm_ticket_id')->nullable()->unique();
        });

        if (! Schema::hasTable('crm_tickets')) {
            return;
        }

        DB::transaction(function (): void {
            $typeId = DB::table('ticket_types')->where('code', 'customer_support')->value('id');

            if ($typeId === null) {
                $typeId = DB::table('ticket_types')->insertGetId([
                    'name' => 'Customer support',
                    'code' => 'customer_support',
                    'kind' => 'request',
                    'description' => 'Tickets raised by or for a CRM customer.',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $priorities = (array) config('tickets.priorities');

            DB::table('crm_tickets')->whereNull('deleted_at')->orderBy('id')
                ->chunkById(200, function ($rows) use ($typeId, $priorities): void {
                    foreach ($rows as $row) {
                        if (DB::table('tickets')->where('legacy_crm_ticket_id', $row->id)->exists()) {
                            continue;
                        }

                        $created = $row->created_at ? Carbon::parse($row->created_at) : now();
                        $updated = $row->updated_at ? Carbon::parse($row->updated_at) : $created;
                        $status = self::STATUS_MAP[(string) $row->status] ?? 'new';
                        $number = (string) $row->number;

                        if (DB::table('tickets')->where('ticket_number', $number)->exists()) {
                            $number .= '-CRM';
                        }

                        $ticketId = DB::table('tickets')->insertGetId([
                            'ticket_number' => $number,
                            'ticket_type_id' => $typeId,
                            'title' => $row->subject,
                            'description' => $row->body,
                            'status' => $status,
                            'severity' => 'medium',
                            'priority' => in_array($row->priority, $priorities, true) ? $row->priority : 'medium',
                            'customer_id' => $row->customer_id,
                            'reporter_user_id' => $row->created_by,
                            'owner_user_id' => $row->assigned_to_id,
                            'reported_on' => $created->toDateString(),
                            'resolved_at' => in_array($status, ['resolved', 'closed'], true) ? $updated : null,
                            'closed_at' => $status === 'closed' ? $updated : null,
                            'created_by' => $row->created_by,
                            'legacy_crm_ticket_id' => $row->id,
                            'created_at' => $created,
                            'updated_at' => $updated,
                        ]);

                        DB::table('ticket_status_histories')->insert([
                            'ticket_id' => $ticketId,
                            'from_status' => null,
                            'to_status' => $status,
                            'reason' => 'Migrated from CRM ticket '.$row->number,
                            'changed_by' => $row->created_by,
                            'created_at' => $created,
                            'updated_at' => $created,
                        ]);

                        foreach (DB::table('crm_ticket_comments')->where('crm_ticket_id', $row->id)->orderBy('id')->get() as $c) {
                            DB::table('ticket_comments')->insert([
                                'ticket_id' => $ticketId,
                                'user_id' => $c->user_id,
                                'body' => $c->body,
                                'created_at' => $c->created_at,
                                'updated_at' => $c->updated_at,
                            ]);
                        }
                    }
                });
        });
    }

    public function down(): void
    {
        // Comments and status history cascade with the ticket.
        DB::table('tickets')->whereNotNull('legacy_crm_ticket_id')->delete();

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropUnique(['legacy_crm_ticket_id']);
            $table->dropColumn('legacy_crm_ticket_id');
            $table->dropConstrainedForeignId('customer_id');
        });
    }
};
