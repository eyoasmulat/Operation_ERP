<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryMaterialType;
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
        abort_unless(
            Gate::any(['inventory.categories_view', 'inventory.items_view']),
            HttpResponse::HTTP_FORBIDDEN,
        );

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
        abort_unless(
            Gate::any(['inventory.categories_view', 'inventory.items_view']),
            HttpResponse::HTTP_FORBIDDEN,
        );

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

                $icons = '';
                // Edit icon (Pencil)
                $icons .= '<a href="'.e(route('inventory.material-types.edit', $t)).'" title="Edit material type" class="inline-flex items-center justify-center rounded p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"><svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg></a>';
                // Delete icon (Trash)
                $icons .= '<button type="button" data-delete-id="'.$t->id.'" title="Delete material type" class="inline-flex items-center justify-center rounded p-1.5 text-destructive hover:bg-destructive/10"><svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg></button>';

                return '<div class="flex items-center justify-end gap-0.5">'.$icons.'</div>';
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

    public function materialTypesEdit(Request $request, InventoryMaterialType $materialType): Response|JsonResponse
    {
        abort_unless($this->canManage($request), HttpResponse::HTTP_FORBIDDEN);

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'material_type' => [
                    'id' => $materialType->id,
                    'name' => $materialType->name,
                    'description' => $materialType->description ?? '',
                    'is_active' => $materialType->is_active,
                ],
            ]);
        }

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
        abort_unless(
            Gate::any(['inventory.categories_view', 'inventory.items_view']),
            HttpResponse::HTTP_FORBIDDEN,
        );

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
            'category_stats' => [
                ['label' => 'Total Categories', 'value' => InventoryCategory::query()->count()],
                ['label' => 'Active', 'value' => InventoryCategory::query()->where('is_active', true)->count()],
                ['label' => 'Individual Tracking', 'value' => InventoryCategory::query()->where('track_individually', true)->count()],
                ['label' => 'Quantity Tracking', 'value' => InventoryCategory::query()->where('track_individually', false)->count()],
            ],
            'material_types_summary' => [
                'total' => InventoryMaterialType::query()->count(),
                'active' => InventoryMaterialType::query()->where('is_active', true)->count(),
            ],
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

    private function canManage(Request $request): bool
    {
        $user = $request->user();

        return $user !== null && ($user->can('inventory.categories_manage') || $user->can('inventory.warehouses_manage'));
    }
}
