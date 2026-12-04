<?php

namespace Tests\Feature\Organization;

use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeePrimaryMembershipBackfillTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_12_04_150447_backfill_employee_primary_unit_memberships.php';

    public function test_migration_backfills_primary_memberships_idempotently_and_preserves_active_history(): void
    {
        $primaryUnit = OrganizationalUnit::factory()->create();
        $oldUnit = OrganizationalUnit::factory()->create();
        $withoutMembership = EmployeeProfile::factory()->create([
            'organizational_unit_id' => $primaryUnit->id,
        ]);

        $existingMembershipProfile = EmployeeProfile::factory()->create([
            'organizational_unit_id' => $primaryUnit->id,
        ]);
        $existingMembership = OrganizationalMembership::query()->create([
            'organizational_unit_id' => $primaryUnit->id,
            'employee_profile_id' => $existingMembershipProfile->id,
            'is_primary' => false,
            'started_at' => now()->subDays(10),
        ]);

        $otherPrimaryMembershipProfile = EmployeeProfile::factory()->create([
            'organizational_unit_id' => $primaryUnit->id,
        ]);
        $otherPrimaryMembership = OrganizationalMembership::query()->create([
            'organizational_unit_id' => $oldUnit->id,
            'employee_profile_id' => $otherPrimaryMembershipProfile->id,
            'is_primary' => true,
            'started_at' => now()->subDays(20),
        ]);

        $returningMember = EmployeeProfile::factory()->create([
            'organizational_unit_id' => $primaryUnit->id,
        ]);
        $endedMembership = OrganizationalMembership::query()->create([
            'organizational_unit_id' => $primaryUnit->id,
            'employee_profile_id' => $returningMember->id,
            'is_primary' => false,
            'started_at' => now()->subDays(20),
            'ended_at' => now()->subDays(5),
        ]);

        $unassignedMember = EmployeeProfile::factory()->create([
            'organizational_unit_id' => null,
        ]);
        OrganizationalMembership::query()->create([
            'organizational_unit_id' => $oldUnit->id,
            'employee_profile_id' => $unassignedMember->id,
            'is_primary' => true,
            'started_at' => now()->subDays(10),
        ]);

        $deletedProfile = EmployeeProfile::factory()->create([
            'organizational_unit_id' => $primaryUnit->id,
        ]);
        $deletedProfile->delete();

        $migration = require base_path(self::MIGRATION);
        $migration->up();
        $migration->up();

        $this->assertDatabaseHas('organizational_memberships', [
            'organizational_unit_id' => $primaryUnit->id,
            'employee_profile_id' => $withoutMembership->id,
            'is_primary' => true,
            'ended_at' => null,
        ]);
        $this->assertSame(
            1,
            OrganizationalMembership::query()
                ->where('organizational_unit_id', $primaryUnit->id)
                ->where('employee_profile_id', $withoutMembership->id)
                ->whereNull('ended_at')
                ->count(),
        );
        $this->assertSame(
            $existingMembership->started_at->toDateTimeString(),
            $existingMembership->fresh()->started_at->toDateTimeString(),
        );
        $this->assertTrue($existingMembership->fresh()->is_primary);
        $this->assertFalse($otherPrimaryMembership->fresh()->is_primary);
        $this->assertNull($endedMembership->fresh()->ended_at);
        $this->assertTrue($endedMembership->fresh()->is_primary);
        $this->assertDatabaseHas('organizational_memberships', [
            'employee_profile_id' => $unassignedMember->id,
            'is_primary' => false,
            'ended_at' => null,
        ]);
        $this->assertDatabaseMissing('organizational_memberships', [
            'employee_profile_id' => $deletedProfile->id,
            'organizational_unit_id' => $primaryUnit->id,
        ]);
    }
}
