<?php

namespace App\Services\Crm;

use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitRole;
use Illuminate\Database\Eloquent\Builder;

final class CrmUnitResolver
{
    /**
     * Core CRM creation permissions that qualify an organizational unit as a CRM team.
     *
     * @var list<string>
     */
    public const CRM_TEAM_PERMISSIONS = [
        'crm_leads.create',
        'crm_customers.create',
        'crm_contacts.create',
        'crm_opportunities.create',
    ];

    /**
     * Resolve the primary active OrganizationalUnit ID for a single user.
     */
    public function resolveForUser(?int $userId): ?int
    {
        if ($userId === null || $userId <= 0) {
            return null;
        }

        $profile = EmployeeProfile::query()
            ->where('user_id', $userId)
            ->first(['id', 'organizational_unit_id']);

        if ($profile === null) {
            return null;
        }

        $membershipUnitId = OrganizationalMembership::query()
            ->where('employee_profile_id', $profile->id)
            ->whereNull('ended_at')
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->value('organizational_unit_id');

        if ($membershipUnitId !== null) {
            return (int) $membershipUnitId;
        }

        return $profile->organizational_unit_id !== null
            ? (int) $profile->organizational_unit_id
            : null;
    }

    /**
     * Resolve the owning team/unit ID in priority order: assignee -> owner -> actor.
     */
    public function resolve(?int $assigneeId, ?int $ownerId = null, ?int $actorId = null): ?int
    {
        foreach ([$assigneeId, $ownerId, $actorId] as $candidate) {
            $unitId = $this->resolveForUser($candidate);
            if ($unitId !== null) {
                return $unitId;
            }
        }

        return null;
    }

    /**
     * Return IDs of operating organizational units granted an active unit role
     * (`OrganizationalUnitRole`) with any core CRM creation permission
     * (Lead, Customer, Contact, or Opportunity), cascading to descendants when
     * `include_descendants` is enabled.
     *
     * @param  list<int>  $includeUnitIds
     * @return list<int>
     */
    public static function crmAccessibleUnitIds(array $includeUnitIds = []): array
    {
        $permissions = self::CRM_TEAM_PERMISSIONS;

        $unitRoleRows = OrganizationalUnitRole::query()
            ->active()
            ->whereHas('role.permissions', fn (Builder $q) => $q->whereIn('name', $permissions))
            ->get(['organizational_unit_id', 'include_descendants']);

        $directRoleUnitIds = $unitRoleRows
            ->pluck('organizational_unit_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $cascadingRoleUnitIds = $unitRoleRows
            ->where('include_descendants', true)
            ->pluck('organizational_unit_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $expandedRoleUnitIds = $cascadingRoleUnitIds !== []
            ? OrganizationalUnit::expandWithDescendants($cascadingRoleUnitIds)
            : [];

        $candidateIds = array_values(array_unique(array_filter(array_map(
            'intval',
            array_merge($directRoleUnitIds, $expandedRoleUnitIds, $includeUnitIds),
        ))));

        if ($candidateIds === []) {
            return [];
        }

        return OrganizationalUnit::query()
            ->operating()
            ->whereIn('id', $candidateIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Query operating organizational units that have access to CRM.
     *
     * @param  list<int>  $includeUnitIds
     * @return Builder<OrganizationalUnit>
     */
    public static function crmAccessibleUnitsQuery(array $includeUnitIds = []): Builder
    {
        $ids = self::crmAccessibleUnitIds($includeUnitIds);

        if ($ids === []) {
            return OrganizationalUnit::query()->whereRaw('1 = 0');
        }

        return OrganizationalUnit::query()
            ->whereIn('id', $ids)
            ->orderBy('name');
    }
}
