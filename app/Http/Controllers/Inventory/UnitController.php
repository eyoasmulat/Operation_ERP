<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\InventoryUnit;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class UnitController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('inventory/units/index');
    }

    public function data(Request $request): JsonResponse
    {
        $query = InventoryUnit::with('baseUnit')
            ->select('inventory_units.*');

        return DataTables::eloquent($query)
            ->addColumn('base_unit_name', function (InventoryUnit $unit) {
                return $unit->baseUnit?->name ?? '-';
            })
            ->addColumn('status_badge', function (InventoryUnit $unit) {
                return $unit->is_active
                    ? DataTableHtml::badge('Active', 'emerald')
                    : DataTableHtml::badge('Inactive', 'zinc');
            })
            ->addColumn('conversion_display', function (InventoryUnit $unit) {
                if ($unit->base_unit_id && $unit->conversion_factor != 1) {
                    return "1 {$unit->symbol} = {$unit->conversion_factor} {$unit->baseUnit->symbol}";
                }

                return '-';
            })
            ->addColumn('actions', function (InventoryUnit $unit) {
                return DataTableHtml::actions([
                    '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="edit" data-id="'.$unit->id.'" data-name="'.e($unit->name).'" data-symbol="'.e($unit->symbol).'" data-base-unit-id="'.($unit->base_unit_id ?? '').'" data-conversion-factor="'.e($unit->conversion_factor).'" data-active="'.($unit->is_active ? '1' : '0').'">Edit</button>',
                    '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-destructive/40 text-destructive hover:bg-destructive/10" data-action="delete" data-id="'.$unit->id.'" data-name="'.e($unit->name).'">Delete</button>',
                ]);
            })
            ->filterColumn('base_unit_name', function ($query, $keyword) {
                $query->whereHas('baseUnit', function ($q) use ($keyword) {
                    $q->where('name', 'like', "%{$keyword}%");
                });
            })
            ->rawColumns(['status_badge', 'actions'])
            ->make(true);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'symbol' => 'required|string|max:20|unique:inventory_units,symbol',
            'base_unit_id' => 'nullable|exists:inventory_units,id',
            'conversion_factor' => 'required|numeric|min:0.000001|max:999999.999999',
            'is_active' => 'boolean',
        ]);

        $unit = InventoryUnit::create($validated);

        return response()->json([
            'message' => 'Unit of measure created successfully.',
            'unit' => $unit->load('baseUnit'),
        ], 201);
    }

    public function show(InventoryUnit $unit): JsonResponse
    {
        return response()->json([
            'unit' => $unit->load('baseUnit', 'derivedUnits'),
        ]);
    }

    public function update(Request $request, InventoryUnit $unit): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'symbol' => 'required|string|max:20|unique:inventory_units,symbol,'.$unit->id,
            'base_unit_id' => 'nullable|exists:inventory_units,id',
            'conversion_factor' => 'required|numeric|min:0.000001|max:999999.999999',
            'is_active' => 'boolean',
        ]);

        // Prevent setting itself as base unit
        if (isset($validated['base_unit_id']) && $validated['base_unit_id'] == $unit->id) {
            return response()->json([
                'message' => 'A unit cannot be its own base unit.',
            ], 422);
        }

        $unit->update($validated);

        return response()->json([
            'message' => 'Unit of measure updated successfully.',
            'unit' => $unit->fresh(['baseUnit']),
        ]);
    }

    public function destroy(InventoryUnit $unit): JsonResponse
    {
        // Check if unit is being used by items
        $itemCount = $unit->items()->count();
        if ($itemCount > 0) {
            return response()->json([
                'message' => "Cannot delete unit. It is being used by {$itemCount} item(s).",
            ], 422);
        }

        // Check if unit has derived units
        $derivedCount = $unit->derivedUnits()->count();
        if ($derivedCount > 0) {
            return response()->json([
                'message' => "Cannot delete unit. It has {$derivedCount} derived unit(s).",
            ], 422);
        }

        $unit->delete();

        return response()->json([
            'message' => 'Unit of measure deleted successfully.',
        ]);
    }

    /**
     * Get all active units for dropdown selection
     */
    public function list(Request $request): JsonResponse
    {
        $units = InventoryUnit::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'symbol', 'base_unit_id', 'conversion_factor']);

        return response()->json([
            'units' => $units,
        ]);
    }
}
