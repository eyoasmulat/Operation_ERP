<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $now = now();

            DB::table('employee_profiles')
                ->whereNull('deleted_at')
                ->orderBy('id')
                ->chunkById(500, function (Collection $profiles) use ($now): void {
                    $profileIds = $profiles->pluck('id')->map(fn ($id): int => (int) $id)->all();
                    $membershipsByProfile = DB::table('organizational_memberships')
                        ->whereIn('employee_profile_id', $profileIds)
                        ->get()
                        ->groupBy(fn (object $membership): int => (int) $membership->employee_profile_id);

                    $primaryMembershipIds = [];
                    $nonPrimaryMembershipIds = [];
                    $reactivatedMembershipIds = [];
                    $newMemberships = [];

                    foreach ($profiles as $profile) {
                        $profileId = (int) $profile->id;
                        $primaryUnitId = $profile->organizational_unit_id === null
                            ? null
                            : (int) $profile->organizational_unit_id;
                        $profileMemberships = $membershipsByProfile->get($profileId, collect());
                        $primaryMembership = $primaryUnitId === null
                            ? null
                            : $profileMemberships->first(
                                fn (object $membership): bool => (int) $membership->organizational_unit_id === $primaryUnitId,
                            );

                        foreach ($profileMemberships as $membership) {
                            if ($membership->ended_at !== null) {
                                continue;
                            }

                            $shouldBePrimary = $primaryUnitId !== null
                                && (int) $membership->organizational_unit_id === $primaryUnitId;

                            if ($shouldBePrimary && ! (bool) $membership->is_primary) {
                                $primaryMembershipIds[] = (int) $membership->id;
                            } elseif (! $shouldBePrimary && (bool) $membership->is_primary) {
                                $nonPrimaryMembershipIds[] = (int) $membership->id;
                            }
                        }

                        if ($primaryUnitId === null) {
                            continue;
                        }

                        if ($primaryMembership === null) {
                            $newMemberships[] = [
                                'organizational_unit_id' => $primaryUnitId,
                                'employee_profile_id' => $profileId,
                                'is_primary' => true,
                                'started_at' => $now,
                                'ended_at' => null,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        } elseif ($primaryMembership->ended_at !== null) {
                            $reactivatedMembershipIds[] = (int) $primaryMembership->id;
                        }
                    }

                    if ($primaryMembershipIds !== []) {
                        DB::table('organizational_memberships')
                            ->whereIn('id', $primaryMembershipIds)
                            ->update(['is_primary' => true, 'updated_at' => $now]);
                    }

                    if ($nonPrimaryMembershipIds !== []) {
                        DB::table('organizational_memberships')
                            ->whereIn('id', $nonPrimaryMembershipIds)
                            ->update(['is_primary' => false, 'updated_at' => $now]);
                    }

                    if ($reactivatedMembershipIds !== []) {
                        DB::table('organizational_memberships')
                            ->whereIn('id', $reactivatedMembershipIds)
                            ->update([
                                'is_primary' => true,
                                'started_at' => $now,
                                'ended_at' => null,
                                'updated_at' => $now,
                            ]);
                    }

                    if ($newMemberships !== []) {
                        DB::table('organizational_memberships')->insertOrIgnore($newMemberships);
                    }
                });
        });
    }

    /** Keep the backfilled memberships because they may have become operational history. */
    public function down(): void {}
};
