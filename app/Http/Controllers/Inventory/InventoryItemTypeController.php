<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\InventoryItemType;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Yajra\DataTables\Facades\DataTables;

class InventoryItemTypeController extends Controller
{
    /**
     * Render the Item Types management page.
     */
    public function index(Request $request): Response|JsonResponse
    {
        if ($request->wantsJson()) {
            return response()->json([
                'types' => InventoryItemType::withCount('items')->orderBy('name')->get(),
            ]);
        }

        return Inertia::render('inventory/item-types/index', [
            'stats' => [
                ['label' => 'Total Types',    'value' => InventoryItemType::count()],
                ['label' => 'Active Types',   'value' => InventoryItemType::where('is_active', true)->count()],
                ['label' => 'Items Linked',   'value' => InventoryItem::whereNotNull('item_type_id')->count()],
            ],
            'can' => [
                'manage' => $request->user()?->can('inventory.categories_manage') ?? true,
            ],
        ]);
    }

    /**
     * Yajra DataTable server-side endpoint for item types.
     */
    public function data(Request $request): JsonResponse
    {
        $types = InventoryItemType::withCount('items')->select('inventory_item_types.*');

        return DataTables::eloquent($types)
            ->filter(function ($query) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                if ($keyword) {
                    $query->where(function ($q) use ($keyword) {
                        $q->where('name', 'like', "%{$keyword}%")
                            ->orWhere('code', 'like', "%{$keyword}%")
                            ->orWhere('description', 'like', "%{$keyword}%");
                    });
                }
            }, true)
            ->addColumn('type_info', function (InventoryItemType $t) {
                return '<div class="flex items-center gap-3 min-w-0">'
                    .'<div class="size-9 rounded-lg bg-blue-50 dark:bg-blue-950/40 border border-blue-200 dark:border-blue-800 text-[#0057C6] flex items-center justify-center font-bold text-xs shrink-0">'
                    .e(mb_strtoupper(mb_substr($t->code, 0, 3)))
                    .'</div>'
                    .'<div class="min-w-0">'
                    .'<span class="font-semibold text-foreground block truncate">'.e($t->name).'</span>'
                    .'<span class="text-xs text-muted-foreground font-mono">'.e($t->code).'</span>'
                    .'</div></div>';
            })
            ->addColumn('items_count_badge', function (InventoryItemType $t) {
                return '<span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-blue-50 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300 border border-blue-200 dark:border-blue-800">'
                    .$t->items_count.' items</span>';
            })
            ->editColumn('is_active', function (InventoryItemType $t) {
                return $t->is_active
                    ? DataTableHtml::badge('Active', 'emerald')
                    : DataTableHtml::badge('Inactive', 'zinc');
            })
            ->addColumn('description_col', fn (InventoryItemType $t) => $t->description
                    ? e($t->description)
                    : '<span class="text-xs text-muted-foreground">—</span>'
            )
            ->addColumn('actions', function (InventoryItemType $t) {
                return DataTableHtml::actions([
                    '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="edit" data-id="'.$t->id.'" data-name="'.e($t->name).'" data-code="'.e($t->code).'" data-description="'.e($t->description ?? '').'" data-active="'.($t->is_active ? '1' : '0').'">Edit</button>',
                    '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-destructive/40 text-destructive hover:bg-destructive/10" data-action="delete" data-id="'.$t->id.'" data-name="'.e($t->name).'">Delete</button>',
                ]);
            })
            ->rawColumns(['type_info', 'items_count_badge', 'is_active', 'description_col', 'actions'])
            ->make(true);
    }

    /**
     * Store a newly created item type.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', 'unique:inventory_item_types,code'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['is_active'] = $request->boolean('is_active', true);

        $type = InventoryItemType::create($validated);

        return response()->json([
            'message' => "Item type [{$type->name}] created successfully.",
            'type' => $type,
        ], HttpResponse::HTTP_CREATED);
    }

    /**
     * Update the specified item type.
     */
    public function update(InventoryItemType $itemType, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', "unique:inventory_item_types,code,{$itemType->id}"],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['is_active'] = $request->boolean('is_active', true);
        $itemType->update($validated);

        return response()->json([
            'message' => "Item type [{$itemType->name}] updated successfully.",
            'type' => $itemType->fresh(),
        ]);
    }

    /**
     * Delete the specified item type (only if no items linked).
     */
    public function destroy(InventoryItemType $itemType): JsonResponse
    {
        if ($itemType->items()->count() > 0) {
            return response()->json([
                'message' => "Cannot delete: [{$itemType->name}] has linked inventory items. Reassign them first.",
            ], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $name = $itemType->name;
        $itemType->delete();

        return response()->json(['message' => "Item type [{$name}] deleted."]);
    }
}
