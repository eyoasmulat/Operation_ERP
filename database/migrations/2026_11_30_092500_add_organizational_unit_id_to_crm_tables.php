<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private const TABLES = [
        'leads',
        'opportunities',
        'customers',
        'organizations',
        'contacts',
        'activities',
        'campaigns',
        'crm_segments',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'organizational_unit_id')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->foreignId('organizational_unit_id')
                    ->nullable()
                    ->constrained('organizational_units')
                    ->nullOnDelete();

                $table->index('organizational_unit_id', "{$tableName}_org_unit_idx");
            });
        }

        $this->backfillExistingRecords();
    }

    public function down(): void
    {
        foreach (self::TABLES as $tableName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'organizational_unit_id')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('organizational_unit_id');
                // Index is dropped with the column/constraint where supported; guard silently if absent.
                $sm = Schema::getConnection();
                if ($sm->getDriverName() === 'sqlite') {
                    // SQLite drops column indexes automatically on dropColumn.
                }
            });
        }
    }

    /**
     * Safely backfill organizational_unit_id from assigned_to_id -> owner_id -> created_by_user_id.
     */
    private function backfillExistingRecords(): void
    {
        if (! Schema::hasTable('employee_profiles')) {
            return;
        }

        // Build user_id => primary organizational_unit_id lookup map.
        $userUnitMap = [];

        if (Schema::hasTable('organizational_memberships')) {
            $memberships = DB::table('organizational_memberships as om')
                ->join('employee_profiles as ep', 'ep.id', '=', 'om.employee_profile_id')
                ->whereNull('om.ended_at')
                ->whereNotNull('ep.user_id')
                ->orderByDesc('om.is_primary')
                ->orderBy('om.id')
                ->get(['ep.user_id', 'om.organizational_unit_id']);

            foreach ($memberships as $m) {
                $uid = (int) $m->user_id;
                if (! isset($userUnitMap[$uid])) {
                    $userUnitMap[$uid] = (int) $m->organizational_unit_id;
                }
            }
        }

        $profiles = DB::table('employee_profiles')
            ->whereNotNull('user_id')
            ->whereNotNull('organizational_unit_id')
            ->get(['user_id', 'organizational_unit_id']);

        foreach ($profiles as $p) {
            $uid = (int) $p->user_id;
            if (! isset($userUnitMap[$uid])) {
                $userUnitMap[$uid] = (int) $p->organizational_unit_id;
            }
        }

        if ($userUnitMap === []) {
            return;
        }

        foreach (self::TABLES as $tableName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'organizational_unit_id')) {
                continue;
            }

            $hasAssignee = Schema::hasColumn($tableName, 'assigned_to_id');
            $hasOwner = Schema::hasColumn($tableName, 'owner_id');
            $hasCreator = Schema::hasColumn($tableName, 'created_by_user_id');

            $select = ['id'];
            if ($hasAssignee) {
                $select[] = 'assigned_to_id';
            }
            if ($hasOwner) {
                $select[] = 'owner_id';
            }
            if ($hasCreator) {
                $select[] = 'created_by_user_id';
            }

            DB::table($tableName)
                ->whereNull('organizational_unit_id')
                ->orderBy('id')
                ->select($select)
                ->chunk(200, function ($rows) use ($tableName, $hasAssignee, $hasOwner, $hasCreator, $userUnitMap): void {
                    foreach ($rows as $row) {
                        $unitId = null;

                        if ($hasAssignee && $row->assigned_to_id !== null && isset($userUnitMap[(int) $row->assigned_to_id])) {
                            $unitId = $userUnitMap[(int) $row->assigned_to_id];
                        } elseif ($hasOwner && $row->owner_id !== null && isset($userUnitMap[(int) $row->owner_id])) {
                            $unitId = $userUnitMap[(int) $row->owner_id];
                        } elseif ($hasCreator && $row->created_by_user_id !== null && isset($userUnitMap[(int) $row->created_by_user_id])) {
                            $unitId = $userUnitMap[(int) $row->created_by_user_id];
                        }

                        if ($unitId !== null) {
                            DB::table($tableName)
                                ->where('id', $row->id)
                                ->update(['organizational_unit_id' => $unitId]);
                        }
                    }
                });
        }
    }
};
