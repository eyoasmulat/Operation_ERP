<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreInventoryItemRequest;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryStockLevel;
use App\Models\InventoryUnit;
use App\Models\InventoryWarehouse;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class InventoryItemController extends Controller
{
    /**
     * Display the items and stock catalog page or JSON listing.
     */
    public function index(Request $request): Response|JsonResponse
    {
        if ($request->wantsJson()) {
            $query = InventoryItem::query()
                ->with(['category:id,name,code', 'unit:id,name,symbol'])
                ->withSum('stockLevels as total_on_hand', 'quantity_on_hand')
                ->withSum('stockLevels as total_reserved', 'quantity_reserved')
                ->latest('id');

            if ($request->filled('category_id')) {
                $query->where('category_id', $request->input('category_id'));
            }

            if ($request->filled('tracking_type')) {
                $query->where('tracking_type', $request->input('tracking_type'));
            }

            return response()->json($query->paginate($request->integer('per_page', 25)));
        }

        return Inertia::render('inventory/items/index', [
            'categories' => InventoryCategory::orderBy('name')->get(['id', 'name', 'code']),
            'units' => InventoryUnit::orderBy('name')->get(['id', 'name', 'symbol']),
            'warehouses' => InventoryWarehouse::orderBy('name')->get(['id', 'code', 'name']),
            'can' => [
                'create' => $request->user()?->can('inventory.items_create') ?? true,
                'manage' => $request->user()?->can('inventory.items_edit') ?? true,
            ],
        ]);
    }

    /**
     * Yajra DataTable server-side endpoint for items list.
     */
    public function data(Request $request): JsonResponse
    {
        $items = InventoryItem::query()
            ->with(['category:id,name', 'unit:id,name,symbol'])
            ->withSum('stockLevels as total_on_hand', 'quantity_on_hand')
            ->withSum('stockLevels as total_reserved', 'quantity_reserved')
            ->select('inventory_items.*');

        if ($request->filled('category_id')) {
            $items->where('category_id', $request->input('category_id'));
        }

        if ($request->filled('tracking_type')) {
            $items->where('tracking_type', $request->input('tracking_type'));
        }

        return DataTables::eloquent($items)
            ->filter(function ($query) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                if ($keyword) {
                    $query->where(function ($q) use ($keyword) {
                        $q->where('name', 'like', "%{$keyword}%")
                            ->orWhere('sku', 'like', "%{$keyword}%");
                    });
                }
            }, true)
            ->addColumn('item_details', function (InventoryItem $item) {
                return '<div class="min-w-0">'
                    . '<span class="font-semibold text-foreground block truncate">' . e($item->name) . '</span>'
                    . '<span class="text-xs text-muted-foreground font-mono">' . e($item->sku) . '</span>'
                    . '</div>';
            })
            ->addColumn('category_name', fn (InventoryItem $i) => $i->category?->name ?? '—')
            ->addColumn('unit_symbol', fn (InventoryItem $i) => $i->unit?->symbol ?? 'pcs')
            ->addColumn('stock_status', function (InventoryItem $i) {
                $onHand = (float) ($i->total_on_hand ?? 0);
                $reorder = (float) ($i->reorder_level ?? 0);

                if ($onHand <= 0) {
                    return DataTableHtml::badge('Out of Stock', 'rose');
                }
                if ($reorder > 0 && $onHand <= $reorder) {
                    return DataTableHtml::badge('Low Stock', 'amber');
                }
                return DataTableHtml::badge('In Stock', 'emerald');
            })
            ->editColumn('tracking_type', function (InventoryItem $i) {
                return match ($i->tracking_type->value ?? $i->tracking_type) {
                    'serial' => DataTableHtml::badge('Serial Tracked', 'indigo'),
                    'batch' => DataTableHtml::badge('Batch Tracked', 'blue'),
                    default => '<span class="text-xs text-muted-foreground">Standard</span>',
                };
            })
            ->editColumn('total_on_hand', fn (InventoryItem $i) => number_format((float) ($i->total_on_hand ?? 0), 2))
            ->editColumn('total_reserved', fn (InventoryItem $i) => number_format((float) ($i->total_reserved ?? 0), 2))
            ->addColumn('actions', function (InventoryItem $item) {
                return DataTableHtml::actions([
                    '<button type="button" class="btn-action edit-item-btn text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-id="' . $item->id . '">Edit</button>',
                ]);
            })
            ->rawColumns(['item_details', 'stock_status', 'tracking_type', 'actions'])
            ->make(true);
    }

    /**
     * Store a newly created inventory catalog item.
     */
    public function store(StoreInventoryItemRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $item = InventoryItem::create($validated);

        return response()->json([
            'message' => "Item [{$item->sku}] created successfully.",
            'item' => $item->load(['category', 'unit']),
        ], 201);
    }

    /**
     * Update the specified inventory item.
     */
    public function update(InventoryItem $item, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['required', 'integer', 'exists:inventory_categories,id'],
            'unit_id' => ['required', 'integer', 'exists:inventory_units,id'],
            'tracking_type' => ['required', 'string', 'in:none,serial,batch'],
            'reorder_level' => ['nullable', 'numeric', 'gte:0'],
            'standard_cost' => ['nullable', 'numeric', 'gte:0'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $item->update($validated);

        return response()->json([
            'message' => "Item [{$item->sku}] updated successfully.",
            'item' => $item->fresh(['category', 'unit']),
        ]);
    }
}
