<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Organization\UnitTypeRequest;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitType;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class OrganizationalUnitTypeController extends AccessController
{
    public function index(Request $request): Response
    {
        return Inertia::render('organization/types/index', [
            'can' => ['update' => $request->user()->can('organizational_units.update')],
        ]);
    }

    /** Server-side rows for the unit types table. */
    public function data(Request $request): JsonResponse
    {
        $canUpdate = $request->user()->can('organizational_units.update');

        $counts = OrganizationalUnit::query()
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $rows = OrganizationalUnitType::query()->orderBy('label')->get()
            ->map(fn (OrganizationalUnitType $type) => (object) [
                'id' => $type->id,
                'label' => $type->label,
                'key' => $type->key,
                'units_count' => (int) ($counts[$type->key] ?? 0),
                'is_active' => (bool) $type->is_active,
            ])->values();

        return DataTables::collection($rows)
            ->editColumn('label', fn ($row) => '<span class="font-semibold text-foreground">'.e($row->label).'</span>')
            ->editColumn('key', fn ($row) => '<span class="font-mono text-xs text-muted-foreground">'.e($row->key).'</span>')
            ->addColumn('status', fn ($row) => DataTableHtml::badge($row->is_active ? 'Active' : 'Off', $row->is_active ? 'green' : 'slate'))
            ->addColumn('actions', fn ($row) => $canUpdate
                ? DataTableHtml::rowMenu(['id' => $row->id, 'label' => $row->label, 'is-active' => $row->is_active ? '1' : '0'])
                : '')
            ->rawColumns(['label', 'key', 'status', 'actions'])
            ->only(['label', 'key', 'units_count', 'status', 'actions'])
            ->toJson();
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
