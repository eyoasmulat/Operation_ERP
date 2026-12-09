<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $now = now();
            $memberships = DB::table('organizational_units as units')
                ->join('employee_profiles as profiles', 'profiles.id', '=', 'units.lead_employee_profile_id')
                ->leftJoin('organizational_memberships as memberships', function (JoinClause $join): void {
                    $join->on('memberships.organizational_unit_id', '=', 'units.id')
                        ->on('memberships.employee_profile_id', '=', 'profiles.id')
                        ->whereNull('memberships.ended_at');
                })
                ->whereNull('units.deleted_at')
                ->whereNull('profiles.deleted_at')
                ->whereNull('memberships.id')
                ->select([
                    'units.id as organizational_unit_id',
                    'profiles.id as employee_profile_id',
                ])
                ->get()
                ->map(fn (object $lead): array => [
                    'organizational_unit_id' => $lead->organizational_unit_id,
                    'employee_profile_id' => $lead->employee_profile_id,
                    'is_primary' => false,
                    'started_at' => $now,
                    'ended_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])
                ->all();

            if ($memberships !== []) {
                DB::table('organizational_memberships')->upsert(
                    $memberships,
                    ['organizational_unit_id', 'employee_profile_id'],
                    ['is_primary', 'started_at', 'ended_at', 'updated_at'],
                );
            }
        });
    }

    /** Keep memberships that may have been used or modified after the backfill. */
    public function down(): void {}
};
