<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryMaterialType;
use App\Models\InventoryStockReason;
use App\Models\InventoryUnit;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Yajra\DataTables\Facades\DataTables;

class InventoryConfigController extends Controller
{
    public function materialTypesIndex(Request $request): Response
    {
        Gate::any(['inventory.categories_view', 'inventory.items_view']);

        return Inertia::render('inventory/material-types/index', [
            'summary' => [
                'total' => InventoryMaterialType::query()->count(),
                'active' => InventoryMaterialType::query()->where('is_active', true)->count(),
            ],
            'can' => [
                'manage' => $this->canManage($request),
            ],
        ]);
    }

    public function materialTypesData(Request $request): JsonResponse
    {
        Gate::any(['inventory.categories_view', 'inventory.items_view']);

        $canManage = $this->canManage($request);

        $query = InventoryMaterialType::query()
            ->withCount('items')
            ->orderBy('name');

        return DataTables::eloquent($query)
            ->editColumn('name', fn (InventoryMaterialType $t): string => '<span class="font-medium text-foreground">'.e($t->name).'</span>')
            ->editColumn('description', fn (InventoryMaterialType $t): string => $t->description
                ? '<span class="text-xs text-muted-foreground">'.e($t->description).'</span>'
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->editColumn('items_count', fn (InventoryMaterialType $t): string => '<span class="font-mono text-xs font-semibold">'.e((string) $t->items_count).'</span>')
            ->addColumn('status_badge', fn (InventoryMaterialType $t): string => DataTableHtml::badge($t->is_active ? 'Active' : 'Inactive', $t->is_active ? 'green' : 'neutral'))
            ->addColumn('actions', function (InventoryMaterialType $t) use ($canManage): string {
                if (! $canManage) {
                    return '—';
                }

                return '<div class="flex justify-end gap-1.5">'
                    .DataTableHtml::editLink("/inventory/material-types/{$t->id}/edit", 'Edit material type')
                    .'<button type="button" data-delete-id="'.$t->id.'" class="rounded border border-border px-2 py-1 text-xs font-medium text-destructive hover:bg-destructive/10">Delete</button>'
                    .'</div>';
            })
            ->rawColumns(['name', 'description', 'items_count', 'status_badge', 'actions'])
            ->only(['id', 'name', 'description', 'items_count', 'status_badge', 'actions'])
            ->toJson();
    }

    public function materialTypesCreate(Request $request): Response
    {
        abort_unless($this->canManage($request), HttpResponse::HTTP_FORBIDDEN);

        return Inertia::render('inventory/material-types/form', [
            'material_type' => null,
        ]);
    }

    public function materialTypesEdit(Request $request, InventoryMaterialType $materialType): Response
    {
        abort_unless($this->canManage($request), HttpResponse::HTTP_FORBIDDEN);

        return Inertia::render('inventory/material-types/form', [
            'material_type' => [
                'id' => $materialType->id,
                'name' => $materialType->name,
                'description' => $materialType->description ?? '',
                'is_active' => $materialType->is_active,
            ],
        ]);
    }

    public function materialTypesStore(Request $request): JsonResponse|RedirectResponse
    {
        abort_unless($this->canManage($request), HttpResponse::HTTP_FORBIDDEN);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('inventory_material_types', 'name')->whereNull('deleted_at')],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $type = InventoryMaterialType::create([
            'name' => trim((string) $validated['name']),
            'description' => isset($validated['description']) ? trim((string) $validated['description']) ?: null : null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        $message = "Material type [{$type->name}] created.";

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'material_type' => $type], HttpResponse::HTTP_CREATED);
        }

        return redirect()->route('inventory.material-types.index')->with('success', $message);
    }

    public function materialTypesUpdate(Request $request, InventoryMaterialType $materialType): JsonResponse|RedirectResponse
    {
        abort_unless($this->canManage($request), HttpResponse::HTTP_FORBIDDEN);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('inventory_material_types', 'name')->ignore($materialType->id)->whereNull('deleted_at')],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $materialType->update([
            'name' => trim((string) $validated['name']),
            'description' => isset($validated['description']) ? trim((string) $validated['description']) ?: null : null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        $message = "Material type [{$materialType->name}] updated.";

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'material_type' => $materialType]);
        }

        return redirect()->route('inventory.material-types.index')->with('success', $message);
    }

    public function materialTypesDestroy(Request $request, InventoryMaterialType $materialType): JsonResponse|RedirectResponse
    {
        abort_unless($this->canManage($request), HttpResponse::HTTP_FORBIDDEN);

        if ($materialType->items()->exists()) {
            $msg = "Cannot delete [{$materialType->name}] because it is assigned to one or more items.";
            if ($request->wantsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $msg], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
            }

            return back()->withErrors(['material_type' => $msg]);
        }

        $name = $materialType->name;
        $materialType->delete();
        $message = "Material type [{$name}] deleted.";

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message]);
        }

        return redirect()->route('inventory.material-types.index')->with('success', $message);
    }

    public function configIndex(Request $request): Response
    {
        Gate::any(['inventory.categories_view', 'inventory.items_view']);

        $unitUsage = InventoryItem::query()
            ->selectRaw('unit, COUNT(*) as items_count')
            ->groupBy('unit')
            ->pluck('items_count', 'unit');

        return Inertia::render('inventory/configuration/index', [
            'units' => InventoryUnit::query()->orderBy('name')->get()->map(fn (InventoryUnit $u): array => [
                'id' => $u->id,
                'name' => $u->name,
                'symbol' => $u->symbol ?? $u->name,
                'unit_type' => $u->unit_type,
                'items_count' => (int) ($unitUsage[$u->name] ?? 0),
                'is_active' => $u->is_active,
            ])->all(),
            'unit_types' => ['Count', 'Weight', 'Volume', 'Length', 'Area', 'Time', 'Packaging'],
            'categories' => InventoryCategory::query()->withCount('items')->orderBy('name')->get(['id', 'code', 'name', 'track_individually'])->all(),
            'reasons_in' => InventoryStockReason::query()->where('direction', 'in')->orderBy('name')->get(['id', 'name', 'is_system'])->all(),
            'reasons_out' => InventoryStockReason::query()->where('direction', 'out')->orderBy('name')->get(['id', 'name', 'is_system'])->all(),
            'can' => [
                'manage' => $this->canManage($request),
            ],
        ]);
    }

    public function storeUnit(Request $request): RedirectResponse
    {
        abort_unless($this->canManage($request), HttpResponse::HTTP_FORBIDDEN);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:40', 'unique:inventory_units,name'],
            'symbol' => ['nullable', 'string', 'max:20'],
            'unit_type' => ['required', 'string', 'max:40'],
        ]);

        InventoryUnit::create([
            'name' => trim((string) $validated['name']),
            'symbol' => isset($validated['symbol']) && trim((string) $validated['symbol']) !== '' ? trim((string) $validated['symbol']) : trim((string) $validated['name']),
            'unit_type' => trim((string) $validated['unit_type']),
            'is_active' => true,
        ]);

        return back()->with('success', "Unit [{$validated['name']}] added.");
    }

    public function destroyUnit(Request $request, InventoryUnit $unit): RedirectResponse
    {
        abort_unless($this->canManage($request), HttpResponse::HTTP_FORBIDDEN);

        if (InventoryItem::query()->where('unit', $unit->name)->exists()) {
            return back()->withErrors(['unit' => "Cannot delete unit [{$unit->name}] because it is used by existing items."]);
        }

        $unit->delete();

        return back()->with('success', "Unit [{$unit->name}] deleted.");
    }

    public function storeReason(Request $request): RedirectResponse
    {
        abort_unless($this->canManage($request), HttpResponse::HTTP_FORBIDDEN);

        $validated = $request->validate([
            'direction' => ['required', Rule::in(['in', 'out'])],
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('inventory_stock_reasons', 'name')->where('direction', $request->input('direction')),
            ],
        ]);

        InventoryStockReason::create([
            'direction' => $validated['direction'],
            'name' => trim((string) $validated['name']),
            'is_system' => false,
            'is_active' => true,
        ]);

        return back()->with('success', "Reason [{$validated['name']}] added.");
    }

    public function destroyReason(Request $request, InventoryStockReason $reason): RedirectResponse
    {
        abort_unless($this->canManage($request), HttpResponse::HTTP_FORBIDDEN);

        if ($reason->is_system) {
            return back()->withErrors(['reason' => 'System stock movement reasons cannot be deleted.']);
        }

        if (InventoryStockReason::query()->where('direction', $reason->direction)->count() <= 1) {
            return back()->withErrors(['reason' => 'At least one reason must remain for each direction.']);
        }

        $reason->delete();

        return back()->with('success', "Reason [{$reason->name}] removed.");
    }

    private function canManage(Request $request): bool
    {
        $user = $request->user();

        return $user !== null && ($user->can('inventory.categories_manage') || $user->can('inventory.warehouses_manage'));
    }
}
