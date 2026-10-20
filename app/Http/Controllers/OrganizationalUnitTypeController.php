<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Organization\UnitTypeRequest;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The administrator-managed list of unit types (department, branch, project...).
 * A type's key never changes, so renaming is safe; types are switched off, not deleted.
 */
class OrganizationalUnitTypeController extends AccessController
{
    public function index(Request $request): Response
    {
        $counts = OrganizationalUnit::query()
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        return Inertia::render('organization/types/index', [
            'types' => OrganizationalUnitType::query()->orderBy('label')->get()
                ->map(fn (OrganizationalUnitType $type) => [
                    'id' => $type->id,
                    'key' => $type->key,
                    'label' => $type->label,
                    'is_active' => $type->is_active,
                    'units_count' => (int) ($counts[$type->key] ?? 0),
                ])->all(),
            'can' => ['update' => $request->user()->can('organizational_units.update')],
        ]);
    }

    public function store(UnitTypeRequest $request): RedirectResponse
    {
        OrganizationalUnitType::create([
            'key' => $request->validated('key'),
            'label' => $request->validated('label'),
            'is_active' => true,
        ]);

        return back()->with('status', 'Unit type added.');
    }

    public function update(UnitTypeRequest $request, OrganizationalUnitType $type): RedirectResponse
    {
        $type->forceFill(['label' => $request->validated('label')])->save();

        return back()->with('status', 'Unit type renamed.');
    }

    public function deactivate(OrganizationalUnitType $type): RedirectResponse
    {
        $type->forceFill(['is_active' => false])->save();

        return back()->with('status', 'Unit type switched off. Units that already use it keep it; new units cannot.');
    }

    public function activate(OrganizationalUnitType $type): RedirectResponse
    {
        $type->forceFill(['is_active' => true])->save();

        return back()->with('status', 'Unit type switched on.');
    }
}
