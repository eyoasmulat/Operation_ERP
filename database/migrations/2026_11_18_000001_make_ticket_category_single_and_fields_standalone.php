<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Categories that earlier migrations seeded. Categories are now created by end users, so any
     * seeded category that nothing refers to is removed; used ones are kept.
     *
     * @var list<string>
     */
    private const SEEDED_CATEGORY_CODES = [
        'OPS_ISSUE', 'PROJ_DEFECT', 'TECH_PROBLEM', 'CHG_REQ', 'RISK', 'BLOCKER', 'SVC_REQ', 'PROC_IMP',
        'CLIENT_ISSUE', 'INCIDENT', 'REFRIG_MAINT', 'CLEANING', 'DRAFT_MAINT', 'CO2_DELIVERY', 'DRAUGHT_INSTALL',
    ];

    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->foreignId('ticket_category_id')->nullable()->after('ticket_type_id')
                ->constrained('ticket_categories')->nullOnDelete();
        });

        // Each ticket keeps the first category it was given.
        $firstPivotIds = DB::table('ticket_category_ticket')
            ->selectRaw('MIN(id) as id')
            ->groupBy('ticket_id')
            ->pluck('id');

        DB::table('ticket_category_ticket')
            ->whereIn('id', $firstPivotIds)
            ->get(['ticket_id', 'ticket_category_id'])
            ->each(fn ($row) => DB::table('tickets')
                ->where('id', $row->ticket_id)
                ->update(['ticket_category_id' => $row->ticket_category_id]));

        Schema::dropIfExists('ticket_category_ticket');
        Schema::dropIfExists('ticket_category_field');

        if (Schema::hasColumn('ticket_field_definitions', 'is_global')) {
            Schema::table('ticket_field_definitions', function (Blueprint $table): void {
                $table->dropColumn('is_global');
            });
        }

        $unused = DB::table('ticket_categories')
            ->whereIn('code', self::SEEDED_CATEGORY_CODES)
            ->whereNotIn('id', DB::table('tickets')->whereNotNull('ticket_category_id')->select('ticket_category_id'))
            ->whereNotIn('id', DB::table('ticket_sla_policies')->whereNotNull('ticket_category_id')->select('ticket_category_id'))
            ->whereNotIn('id', DB::table('ticket_escalation_rules')->whereNotNull('ticket_category_id')->select('ticket_category_id'))
            ->pluck('id');

        DB::table('ticket_categories')->whereIn('id', $unused)->delete();
    }

    public function down(): void
    {
        Schema::table('ticket_field_definitions', function (Blueprint $table): void {
            $table->boolean('is_global')->default(false)->after('show_in_table');
        });

        Schema::create('ticket_category_field', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_category_id')->constrained('ticket_categories')->cascadeOnDelete();
            $table->foreignId('ticket_field_definition_id')->constrained('ticket_field_definitions')->cascadeOnDelete();
            $table->boolean('is_required_override')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['ticket_category_id', 'ticket_field_definition_id'], 'ticket_cat_field_unique');
        });

        Schema::create('ticket_category_ticket', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('ticket_category_id')->constrained('ticket_categories')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['ticket_id', 'ticket_category_id'], 'ticket_cat_ticket_unique');
        });

        DB::table('tickets')->whereNotNull('ticket_category_id')->get(['id', 'ticket_category_id'])
            ->each(fn ($t) => DB::table('ticket_category_ticket')->insert([
                'ticket_id' => $t->id,
                'ticket_category_id' => $t->ticket_category_id,
                'created_at' => now(),
                'updated_at' => now(),
            ]));

        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('ticket_category_id');
        });
    }
};
