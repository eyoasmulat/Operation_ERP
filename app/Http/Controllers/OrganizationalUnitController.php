<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Organization\UnitRequest;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitRole;
use App\Models\OrganizationalUnitType;
use App\Models\Role;
use App\Models\User;
use App\Services\Organization\OrganizationalUnitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class OrganizationalUnitController extends AccessController
{
    public function __construct(private readonly OrganizationalUnitService $units) {}

    public function index(Request $request): Response
    {
        $members = DB::table('organizational_memberships')
            ->whereNull('ended_at')
            ->selectRaw('organizational_unit_id, count(*) as total')
            ->groupBy('organizational_unit_id')
            ->pluck('total', 'organizational_unit_id');

        $actor = $request->user();
        $rows = $this->flatTree();
        $typeLabels = OrganizationalUnitType::query()->pluck('label', 'key');

        // Lead names follow the same visibility rule as everything else about people.
        $leadIds = array_values(array_filter(array_column($rows, 'lead_id')));
        $visibleLeads = $leadIds === []
            ? collect()
            : EmployeeProfile::query()->accessibleBy($actor, 'employees.view')->whereIn('id', $leadIds)->pluck('full_name', 'id');

        return Inertia::render('organization/units/index', [
            'units' => array_map(fn (array $row) => [
                ...$row,
                'type_label' => $typeLabels[$row['type']] ?? $row['type'],
                'lead' => $row['lead_id'] === null ? null : ($visibleLeads[$row['lead_id']] ?? 'Not visible to you'),
                'members_count' => (int) ($members[$row['id']] ?? 0),
            ], $rows),
            'can' => [
                'create' => $actor->can('create', OrganizationalUnit::class),
                'update' => $actor->can('organizational_units.update'),
                'deactivate' => $actor->can('organizational_units.deactivate'),
                'manageTypes' => $actor->can('organizational_units.update'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function edit(Request $request, OrganizationalUnit $unit): Response
    {
        return $this->form($request, $unit);
    }

    public function store(UnitRequest $request): RedirectResponse
    {
        try {
            $unit = $this->units->create($request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('organization.units.edit', $unit)->with('status', 'Unit created.');
    }

    public function update(UnitRequest $request, OrganizationalUnit $unit): RedirectResponse
    {
        try {
            $this->units->update($unit, $request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Unit saved.');
    }

    public function deactivate(Request $request, OrganizationalUnit $unit): RedirectResponse
    {
        try {
            $this->units->deactivate($unit, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', "\"{$unit->name}\" was deactivated. It no longer gives its members access to anything.");
    }

    public function activate(Request $request, OrganizationalUnit $unit): RedirectResponse
    {
        try {
            $this->units->activate($unit, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', "\"{$unit->name}\" is active again.");
    }

    public function addMember(Request $request, OrganizationalUnit $unit): RedirectResponse
    {
        $data = $request->validate([
            'employee_profile_id' => ['required', 'integer', 'exists:employee_profiles,id'],
            'primary' => ['sometimes', 'boolean'],
        ]);

        $employee = EmployeeProfile::query()->findOrFail($data['employee_profile_id']);

        // You can only manage people you are allowed to see.
        abort_unless($request->user()->can('employees.view', $employee), 403);

        try {
            $this->units->addMember($unit, $employee, (bool) ($data['primary'] ?? false), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', "{$employee->full_name} was added to \"{$unit->name}\".");
    }

    public function endMember(Request $request, OrganizationalUnit $unit, OrganizationalMembership $membership): RedirectResponse
    {
        abort_unless($membership->ended_at === null, 404);

        // Archived employees can still have an open membership that needs ending.
        $employee = $membership->employeeProfile()->withTrashed()->firstOrFail();
        abort_unless($request->user()->can('employees.view', $employee), 403);

        $this->units->endMembership($membership, $request->user());

        return back()->with('status', 'Membership ended. The history is kept.');
    }

    private function form(Request $request, ?OrganizationalUnit $unit): Response
    {
        $actor = $request->user();
        $excluded = $unit === null ? [] : OrganizationalUnit::expandWithDescendants([$unit->getKey()]);

        $props = [
            'unit' => $unit === null ? null : [
                'id' => $unit->id,
                'name' => $unit->name,
                'code' => $unit->code,
                'type' => $unit->type,
                'parent_id' => $unit->parent_id,
                'is_active' => $unit->is_active,
                'status' => $unit->lifecycleStatus(),
                'starts_on' => $unit->plainDateValue('starts_on'),
                'ends_on' => $unit->plainDateValue('ends_on'),
                'lead_employee_profile_id' => $unit->lead_employee_profile_id,
            ],
            // A unit can never be placed under itself or one of its own sub-units.
            'parents' => collect($this->flatTree())
                ->reject(fn (array $row) => in_array($row['id'], $excluded, true) || (! $row['is_active'] && $row['id'] !== $unit?->parent_id))
                ->map(fn (array $row) => ['id' => $row['id'], 'label' => str_repeat('— ', $row['depth']).$row['name']])
                ->values()->all(),
            // Active types, plus the unit's own type even if it was switched off since.
            'types' => OrganizationalUnitType::query()
                ->where(fn ($q) => $q->where('is_active', true)->when($unit !== null, fn ($w) => $w->orWhere('key', $unit->type)))
                ->orderBy('label')
                ->get()
                ->map(fn (OrganizationalUnitType $type) => ['key' => $type->key, 'label' => $type->label])
                ->all(),
            'lead_options' => $this->leadOptions($actor, $unit),
            'unit_roles' => [],
            'role_options' => [],
            'members' => [],
            'hidden_members_count' => 0,
            'candidates' => [],
            'can' => [
                'update' => $unit === null ? $actor->can('create', OrganizationalUnit::class) : $actor->can('update', $unit),
                'deactivate' => $unit !== null && $actor->can('deactivate', $unit),
                'viewRoles' => $unit !== null && ($actor->can('roles.view') || $actor->can('roles.assign')),
                'assignRoles' => $unit !== null && $actor->can('roles.assign'),
            ],
        ];

        if ($unit !== null) {
            $memberships = $unit->memberships()->whereNull('ended_at')->with('employeeProfile')->get();
            $visibleIds = EmployeeProfile::query()
                ->accessibleBy($actor, 'employees.view')
                ->whereIn('id', $memberships->pluck('employee_profile_id'))
                ->pluck('id')->all();

            $visible = $memberships->filter(fn (OrganizationalMembership $m) => in_array($m->employee_profile_id, $visibleIds, true));

            $props['members'] = $visible->map(fn (OrganizationalMembership $m) => [
                'id' => $m->id,
                'employee_number' => $m->employeeProfile->employee_number,
                'full_name' => $m->employeeProfile->full_name,
                'is_primary' => $m->is_primary,
            ])->values()->all();
            $props['hidden_members_count'] = $memberships->count() - $visible->count();

            if ($props['can']['viewRoles']) {
                $props['unit_roles'] = OrganizationalUnitRole::query()
                    ->where('organizational_unit_id', $unit->getKey())
                    ->with('role:id,name')
                    ->latest('id')
                    ->limit(100)
                    ->get()
                    ->map(fn (OrganizationalUnitRole $grant) => [
                        'id' => $grant->id,
                        'role' => $grant->role?->name,
                        'include_descendants' => $grant->include_descendants,
                        'reason' => $grant->reason,
                        'starts_at' => $grant->starts_at?->toIso8601String(),
                        'expires_at' => $grant->expires_at?->toIso8601String(),
                        'status' => $grant->activityStatus(),
                    ])->all();
            }

            if ($props['can']['assignRoles'] && $unit->isOperating()) {
                $props['role_options'] = Role::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'description'])
                    ->map(fn (Role $role) => ['id' => $role->id, 'name' => $role->name, 'description' => $role->description])->all();
            }

            if ($props['can']['update'] && $unit->is_active) {
                $props['candidates'] = EmployeeProfile::query()
                    ->accessibleBy($actor, 'employees.view')
                    ->whereNotIn('id', $memberships->pluck('employee_profile_id'))
                    ->orderBy('full_name')->limit(500)
                    ->get(['id', 'employee_number', 'full_name'])
                    ->map(fn ($e) => ['id' => $e->id, 'label' => "{$e->full_name} ({$e->employee_number})"])->all();
            }
        }

        return Inertia::render('organization/units/form', $props);
    }

    /**
     * People the actor may pick as lead. The current lead is always included so that
     * saving the form never clears a lead the actor simply cannot see.
     *
     * @return list<array{id: int, label: string}>
     */
    private function leadOptions(User $actor, ?OrganizationalUnit $unit): array
    {
        $options = EmployeeProfile::query()
            ->accessibleBy($actor, 'employees.view')
            ->orderBy('full_name')->limit(500)
            ->get(['id', 'employee_number', 'full_name'])
            ->map(fn (EmployeeProfile $e) => ['id' => $e->id, 'label' => "{$e->full_name} ({$e->employee_number})"])
            ->all();

        $currentId = $unit?->lead_employee_profile_id;

        if ($currentId !== null && ! in_array((int) $currentId, array_column($options, 'id'), true)) {
            $options[] = ['id' => (int) $currentId, 'label' => 'Current lead (not visible to you)'];
        }

        return $options;
    }

    /**
     * Every unit as a depth-annotated, alphabetically ordered tree (cycle-safe).
     *
     * @return list<array{id: int, name: string, code: ?string, type: string, parent: ?string, is_active: bool, status: string, starts_on: ?string, ends_on: ?string, lead_id: ?int, depth: int}>
     */
    private function flatTree(): array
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

        // Anything whose parent is archived would otherwise vanish from the list.
        foreach ($units as $u) {
            if (! isset($seen[$u->id])) {
                $seen[$u->id] = true;
                $rows[] = $row($u, 0);
                $walk($u->id, 1);
            }
        }

        return $rows;
    }
}
