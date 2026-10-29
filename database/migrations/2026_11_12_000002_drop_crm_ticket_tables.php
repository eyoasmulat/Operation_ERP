<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Removes the old CRM ticket tables and their permissions once the data lives in
 * `tickets`. Refuses to run if any live CRM ticket has not been copied.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_tickets')) {
            return;
        }

        $live = DB::table('crm_tickets')->whereNull('deleted_at')->count();
        $copied = Schema::hasColumn('tickets', 'legacy_crm_ticket_id')
            ? DB::table('tickets')->whereNotNull('legacy_crm_ticket_id')->count()
            : 0;

        if ($copied < $live) {
            throw new RuntimeException("Only {$copied} of {$live} CRM tickets were copied into tickets; not dropping crm_tickets.");
        }

        // Child tables first (the comments table points at crm_tickets with restrictOnDelete).
        foreach (Schema::getTables() as $table) {
            $name = $table['name'];
            if ($name !== 'crm_tickets' && Schema::hasColumn($name, 'crm_ticket_id')) {
                Schema::dropIfExists($name);
            }
        }

        Schema::dropIfExists('crm_tickets');

        // Old permissions (cascades to role/user rows; the tickets.* copies from the previous migration remain).
        DB::table('permissions')->whereIn('name', [
            'crm_tickets.view', 'crm_tickets.create', 'crm_tickets.update', 'crm_tickets.delete', 'crm_tickets.assign',
        ])->delete();
    }

    public function down(): void
    {
        // Irreversible: restore from a backup if the old tables are needed again.
    }
};
