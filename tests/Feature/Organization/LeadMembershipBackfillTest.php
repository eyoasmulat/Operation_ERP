<?php

namespace Tests\Feature\Organization;

use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadMembershipBackfillTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_12_04_120907_backfill_organizational_unit_lead_memberships.php';

    public function test_migration_backfills_missing_memberships_idempotently_without_changing_primary_units(): void
    {
        $unassignedLead = EmployeeProfile::factory()->create();
        $unitWithoutMembership = OrganizationalUnit::factory()->create([
            'lead_employee_profile_id' => $unassignedLead->id,
        ]);

        $alreadyMember = EmployeeProfile::factory()->create();
        $unitWithMembership = OrganizationalUnit::factory()->create([
            'lead_employee_profile_id' => $alreadyMember->id,
        ]);
        $activeMembership = OrganizationalMembership::query()->create([
            'organizational_unit_id' => $unitWithMembership->id,
            'employee_profile_id' => $alreadyMember->id,
            'is_primary' => false,
            'started_at' => now()->subDays(10),
        ]);

        $returningLead = EmployeeProfile::factory()->create();
        $unitWithEndedMembership = OrganizationalUnit::factory()->create([
            'lead_employee_profile_id' => $returningLead->id,
        ]);
        $endedMembership = OrganizationalMembership::query()->create([
            'organizational_unit_id' => $unitWithEndedMembership->id,
            'employee_profile_id' => $returningLead->id,
            'is_primary' => false,
            'started_at' => now()->subDays(20),
            'ended_at' => now()->subDays(5),
        ]);

        $primaryUnit = OrganizationalUnit::factory()->create();
        $leadWithOtherPrimaryUnit = EmployeeProfile::factory()->create([
            'organizational_unit_id' => $primaryUnit->id,
        ]);
        OrganizationalMembership::query()->create([
            'organizational_unit_id' => $primaryUnit->id,
            'employee_profile_id' => $leadWithOtherPrimaryUnit->id,
            'is_primary' => true,
            'started_at' => now()->subDays(10),
        ]);
        $additionalUnit = OrganizationalUnit::factory()->create([
            'lead_employee_profile_id' => $leadWithOtherPrimaryUnit->id,
        ]);

        $parent = OrganizationalUnit::factory()->create();
        $parentMember = EmployeeProfile::factory()->create([
            'organizational_unit_id' => $parent->id,
        ]);
        OrganizationalMembership::query()->create([
            'organizational_unit_id' => $parent->id,
            'employee_profile_id' => $parentMember->id,
            'is_primary' => true,
            'started_at' => now()->subDays(10),
        ]);
        $child = OrganizationalUnit::factory()->create([
            'parent_id' => $parent->id,
            'lead_employee_profile_id' => $parentMember->id,
        ]);

        $deletedLead = EmployeeProfile::factory()->create();
        $deletedUnit = OrganizationalUnit::factory()->create([
            'lead_employee_profile_id' => $deletedLead->id,
        ]);
        $deletedLead->delete();
        $deletedUnit->delete();

        $migration = require base_path(self::MIGRATION);
        $migration->up();
        $migration->up();

        $this->assertDatabaseHas('organizational_memberships', [
            'organizational_unit_id' => $unitWithoutMembership->id,
            'employee_profile_id' => $unassignedLead->id,
            'is_primary' => false,
            'ended_at' => null,
        ]);
        $this->assertSame(
            1,
            OrganizationalMembership::query()
                ->where('organizational_unit_id', $unitWithMembership->id)
                ->where('employee_profile_id', $alreadyMember->id)
                ->whereNull('ended_at')
                ->count(),
        );
        $this->assertSame($activeMembership->started_at->toDateTimeString(), $activeMembership->fresh()->started_at->toDateTimeString());

        $this->assertNull($endedMembership->fresh()->ended_at);
        $this->assertNotSame(
            $endedMembership->started_at->toDateTimeString(),
            $endedMembership->fresh()->started_at->toDateTimeString(),
        );

        $this->assertDatabaseHas('organizational_memberships', [
            'organizational_unit_id' => $additionalUnit->id,
            'employee_profile_id' => $leadWithOtherPrimaryUnit->id,
            'is_primary' => false,
            'ended_at' => null,
        ]);
        $this->assertSame($primaryUnit->id, $leadWithOtherPrimaryUnit->fresh()->organizational_unit_id);

        $this->assertDatabaseHas('organizational_memberships', [
            'organizational_unit_id' => $parent->id,
            'employee_profile_id' => $parentMember->id,
            'is_primary' => true,
            'ended_at' => null,
        ]);
        $this->assertDatabaseHas('organizational_memberships', [
            'organizational_unit_id' => $child->id,
            'employee_profile_id' => $parentMember->id,
            'is_primary' => false,
            'ended_at' => null,
        ]);
        $this->assertDatabaseMissing('organizational_memberships', [
            'organizational_unit_id' => $deletedUnit->id,
            'employee_profile_id' => $deletedLead->id,
        ]);
    }
}
