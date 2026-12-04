<?php

namespace App\Services\Organization;

use App\Authorization\UnitLeadScope;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitType;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OrgUnitTableQuery
{
    public function __construct(private readonly UnitLeadScope $leadScope) {}

    /**
     * @return Collection<int, object>
     */
    public function getUnitsCollection(User $actor, array $filters = []): Collection
    {
        $members = DB::table('organizational_memberships')
            ->whereNull('ended_at')
            ->selectRaw('organizational_unit_id, count(*) as total')
            ->groupBy('organizational_unit_id')
            ->pluck('total', 'organizational_unit_id');

        $rows = $this->flatTree();
        $typeLabels = OrganizationalUnitType::query()->pluck('label', 'key');

        $leadIds = array_values(array_filter(array_column($rows, 'lead_id')));
        $visibleLeads = $leadIds === []
            ? collect()
            : EmployeeProfile::query()->accessibleBy($actor, 'employees.view')->whereIn('id', $leadIds)->pluck('full_name', 'id');

        $type = (string) ($filters['type'] ?? '');
        $status = (string) ($filters['status'] ?? '');
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));
        $visibleUnitIds = $this->leadScope->viewableUnitIds($actor);

        return collect($rows)
            ->when(
                $visibleUnitIds !== null,
                fn ($list) => $list->whereIn('id', $visibleUnitIds),
            )
            ->when($type !== '', fn ($list) => $list->where('type', $type))
            ->when($status !== '', fn ($list) => $list->where('status', $status))
            ->when($search !== '', fn ($list) => $list->filter(function (array $row) use ($search) {
                return str_contains(mb_strtolower((string) $row['name']), $search)
                    || str_contains(mb_strtolower((string) $row['code']), $search)
                    || str_contains(mb_strtolower((string) $row['parent']), $search);
            }))
            ->map(fn (array $row) => (object) [
                'id' => $row['id'],
                'name' => $row['name'],
                'code' => $row['code'],
                'type' => $row['type'],
                'type_label' => $typeLabels[$row['type']] ?? $row['type'],
                'lead' => $row['lead_id'] === null ? null : ($visibleLeads[$row['lead_id']] ?? 'Not visible to you'),
                'runs' => ($row['starts_on'] || $row['ends_on']) ? (($row['starts_on'] ?? '…').' → '.($row['ends_on'] ?? '…')) : null,
                'parent' => $row['parent_id'] !== null
                    && ($visibleUnitIds === null || in_array($row['parent_id'], $visibleUnitIds, true))
                    ? $row['parent']
                    : null,
                'members_count' => (int) ($members[$row['id']] ?? 0),
                'status' => $row['status'],
                'is_active' => $row['is_active'],
                'depth' => $row['depth'],
            ])
            ->values();
    }

    /**
     * Build the hierarchical list of units with depth and parent.
     *
     * @return list<array{
     *     id: int,
     *     name: string,
     *     code: ?string,
     *     type: string,
     *     parent_id: ?int,
     *     parent: ?string,
     *     is_active: bool,
     *     status: string,
     *     starts_on: ?string,
     *     ends_on: ?string,
     *     lead_id: ?int,
     *     depth: int
     * }>
     */
    public function flatTree(): array
    {
        $units = OrganizationalUnit::query()->orderBy('name')->get();
        $names = $units->pluck('name', 'id');
        $byParent = $units->groupBy(fn ($u) => $u->parent_id ?? 0);
        $rows = [];
        $seen = [];

        $row = fn ($u, int $depth) => [
            'id' => $u->id,
            'name' => $u->name,
            'code' => $u->code,
            'type' => $u->type,
            'parent_id' => $u->parent_id === null ? null : (int) $u->parent_id,
            'parent' => $u->parent_id === null ? null : ($names[$u->parent_id] ?? null),
            'is_active' => $u->is_active,
            'status' => $u->lifecycleStatus(),
            'starts_on' => $u->plainDateValue('starts_on'),
            'ends_on' => $u->plainDateValue('ends_on'),
            'lead_id' => $u->lead_employee_profile_id === null ? null : (int) $u->lead_employee_profile_id,
            'depth' => $depth,
        ];

        $walk = function (int $parentId, int $depth) use (&$walk, &$rows, &$seen, $byParent, $row): void {
            foreach ($byParent->get($parentId, collect()) as $u) {
                if (isset($seen[$u->id])) {
                    continue;
                }

                $seen[$u->id] = true;
                $rows[] = $row($u, $depth);
                $walk($u->id, $depth + 1);
            }
        };

        $walk(0, 0);

        foreach ($units as $u) {
            if (! isset($seen[$u->id])) {
                $rows[] = $row($u, 0);
            }
        }

        return $rows;
    }
}
