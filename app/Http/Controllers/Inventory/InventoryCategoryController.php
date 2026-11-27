<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreInventoryCategoryRequest;
use App\Models\InventoryCategory;
use App\Models\InventoryItemType;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Yajra\DataTables\Facades\DataTables;

class InventoryCategoryController extends Controller
{
    /**
     * Display categories page or JSON listing.
     */
    public function index(Request $request): Response|JsonResponse
    {
        if ($request->wantsJson()) {
            return response()->json(
                InventoryCategory::with(['parent:id,name,code', 'itemType:id,name,code'])
                    ->withCount('items')
                    ->orderBy('name')
                    ->get()
            );
        }

        $totalCategories = InventoryCategory::count();
        $topLevel = InventoryCategory::whereNull('parent_id')->count();

        return Inertia::render('inventory/categories/index', [
            'categories' => InventoryCategory::orderBy('name')->get(['id', 'name', 'code', 'parent_id', 'item_type_id']),
            'itemTypes' => InventoryItemType::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'stats' => [
                ['label' => 'Total Categories', 'value' => $totalCategories],
                ['label' => 'Top-Level', 'value' => $topLevel],
                ['label' => 'Sub-Categories', 'value' => $totalCategories - $topLevel],
            ],
            'can' => [
                'manage' => $request->user()?->can('inventory.categories_manage') ?? true,
            ],
        ]);
    }

    /**
     * Yajra DataTable server-side endpoint for categories.
     */
    public function data(Request $request): JsonResponse
    {
        $categories = InventoryCategory::query()
            ->with(['parent:id,name,code', 'itemType:id,name,code'])
            ->withCount('items')
            ->select('inventory_categories.*');

        return DataTables::eloquent($categories)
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
            ->addColumn('category_info', function (InventoryCategory $cat) {
                return '<div class="min-w-0">'
                    .'<span class="font-semibold text-foreground block truncate">'.e($cat->name).'</span>'
                    .'<span class="text-xs text-muted-foreground font-mono">'.e($cat->code).'</span>'
                    .'</div>';
            })
            ->addColumn('item_type_name', function (InventoryCategory $c) {
                return $c->itemType
                    ? '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-secondary text-secondary-foreground">'.e($c->itemType->name).'</span>'
                    : '<span class="text-xs text-muted-foreground">—</span>';
            })
            ->addColumn('parent_name', fn (InventoryCategory $c) => $c->parent ? e($c->parent->name).' ('.e($c->parent->code).')' : '<span class="text-xs text-muted-foreground">Top-Level</span>')
            ->addColumn('items_count_badge', function (InventoryCategory $c) {
                return '<span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-blue-50 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300 border border-blue-200 dark:border-blue-800">'
                    .$c->items_count.' items</span>';
            })
            ->editColumn('is_active', function (InventoryCategory $c) {
                return $c->is_active
                    ? DataTableHtml::badge('Active', 'emerald')
                    : DataTableHtml::badge('Inactive', 'zinc');
            })
            ->addColumn('actions', function (InventoryCategory $c) {
                return DataTableHtml::actions([
                    '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="edit" data-id="'.$c->id.'" data-name="'.e($c->name).'" data-code="'.e($c->code).'" data-parent-id="'.($c->parent_id ?? '').'" data-item-type-id="'.($c->item_type_id ?? '').'" data-description="'.e($c->description ?? '').'" data-active="'.($c->is_active ? '1' : '0').'">Edit</button>',
                    '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-destructive/40 text-destructive hover:bg-destructive/10" data-action="delete" data-id="'.$c->id.'" data-name="'.e($c->name).'">Delete</button>',
                ]);
            })
            ->rawColumns(['category_info', 'item_type_name', 'parent_name', 'items_count_badge', 'is_active', 'actions'])
            ->make(true);
    }

    /**
     * Store a newly created category.
     */
    public function store(StoreInventoryCategoryRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $validated['is_active'] = $request->boolean('is_active', true);

        $category = InventoryCategory::create($validated);

        return response()->json([
            'message' => "Category [{$category->name}] created successfully.",
            'category' => $category->load(['parent:id,name,code', 'itemType:id,name,code']),
        ], HttpResponse::HTTP_CREATED);
    }

    /**
     * Update an existing category.
     */
    public function update(InventoryCategory $category, StoreInventoryCategoryRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $validated['is_active'] = $request->boolean('is_active', true);

        // Prevent setting self as parent
        if (isset($validated['parent_id']) && (int) $validated['parent_id'] === $category->id) {
            $validated['parent_id'] = null;
        }

        $category->update($validated);

        return response()->json([
            'message' => "Category [{$category->name}] updated successfully.",
            'category' => $category->fresh(['parent:id,name,code', 'itemType:id,name,code']),
        ]);
    }

    /**
     * Delete the specified category (only if no items linked).
     */
    public function destroy(InventoryCategory $category): JsonResponse
    {
        if ($category->items()->count() > 0) {
            return response()->json([
                'message' => "Cannot delete: [{$category->name}] has linked inventory items. Reassign them first.",
            ], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $name = $category->name;
        $category->delete();

        return response()->json(['message' => "Category [{$name}] deleted."]);
    }
}
