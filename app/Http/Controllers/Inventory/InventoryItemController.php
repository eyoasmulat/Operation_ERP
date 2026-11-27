<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreInventoryItemRequest;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryItemType;
use App\Models\InventoryUnit;
use App\Models\InventoryWarehouse;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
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
                ->with(['category:id,name,code', 'itemType:id,name,code', 'unit:id,name,symbol'])
                ->withSum('stockLevels as total_on_hand', 'quantity_on_hand')
                ->withSum('stockLevels as total_reserved', 'quantity_reserved')
                ->latest('id');

            if ($request->filled('category_id')) {
                $query->where('category_id', $request->input('category_id'));
            }

            if ($request->filled('item_type_id')) {
                $query->where('item_type_id', $request->input('item_type_id'));
            }

            if ($request->filled('tracking_type')) {
                $query->where('tracking_type', $request->input('tracking_type'));
            }

            return response()->json($query->paginate($request->integer('per_page', 25)));
        }

        $totalItems = InventoryItem::count();
        $inStock = InventoryItem::whereHas('stockLevels', fn ($q) => $q->where('quantity_on_hand', '>', 0))->count();
        $outOfStock = InventoryItem::whereDoesntHave('stockLevels', fn ($q) => $q->where('quantity_on_hand', '>', 0))->count();
        $serialTracked = InventoryItem::where('tracking_type', 'serial')->count();

        return Inertia::render('inventory/items/index', [
            'categories' => InventoryCategory::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'item_type_id']),
            'itemTypes' => InventoryItemType::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'units' => InventoryUnit::orderBy('name')->get(['id', 'name', 'symbol']),
            'warehouses' => InventoryWarehouse::orderBy('name')->get(['id', 'code', 'name']),
            'stats' => [
                ['label' => 'Total Items', 'value' => $totalItems],
                ['label' => 'In Stock', 'value' => $inStock],
                ['label' => 'Out of Stock', 'value' => $outOfStock],
                ['label' => 'Serial Tracked', 'value' => $serialTracked],
            ],
            'can' => [
                'create' => $request->user()?->can('inventory.items_create') ?? true,
                'manage' => $request->user()?->can('inventory.items_edit') ?? true,
            ],
        ]);
    }

    /**
     * Show the form for creating a new inventory item.
     */
    public function create(): Response
    {
        return Inertia::render('inventory/items/create', [
            'categories' => InventoryCategory::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'item_type_id']),
            'itemTypes' => InventoryItemType::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'units' => InventoryUnit::orderBy('name')->get(['id', 'name', 'symbol']),
            'warehouses' => InventoryWarehouse::orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    /**
     * Display the specified inventory item details.
     */
    public function show(InventoryItem $item): JsonResponse
    {
        return response()->json([
            'item' => $item->load([
                'category:id,name,code',
                'itemType:id,name,code',
                'unit:id,name,symbol',
                'stockLevels.warehouse:id,code,name',
            ]),
        ]);
    }

    /**
     * Yajra DataTable server-side endpoint for items.
     */
    public function data(Request $request): JsonResponse
    {
        $items = InventoryItem::query()
            ->with(['category:id,name,code', 'itemType:id,name,code', 'unit:id,name,symbol'])
            ->withSum('stockLevels as total_on_hand', 'quantity_on_hand')
            ->withSum('stockLevels as total_reserved', 'quantity_reserved')
            ->select('inventory_items.*');

        if ($request->filled('category_id')) {
            $items->where('category_id', $request->input('category_id'));
        }

        if ($request->filled('item_type_id')) {
            $items->where('item_type_id', $request->input('item_type_id'));
        }

        if ($request->filled('tracking_type')) {
            $items->where('tracking_type', $request->input('tracking_type'));
        }

        if ($request->filled('stock_status')) {
            $status = $request->input('stock_status');
            if ($status === 'in') {
                $items->whereHas('stockLevels', fn ($q) => $q->where('quantity_on_hand', '>', 0));
            } elseif ($status === 'out') {
                $items->whereDoesntHave('stockLevels', fn ($q) => $q->where('quantity_on_hand', '>', 0));
            }
        }

        return DataTables::eloquent($items)
            ->filter(function ($query) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                if ($keyword) {
                    $query->where(function ($q) use ($keyword) {
                        $q->where('name', 'like', "%{$keyword}%")
                            ->orWhere('sku', 'like', "%{$keyword}%")
                            ->orWhere('description', 'like', "%{$keyword}%");
                    });
                }
            }, true)
            ->addColumn('item_details', function (InventoryItem $item) {
                $imgHtml = $item->image_path
                    ? '<img src="'.asset('storage/'.$item->image_path).'" alt="" class="size-10 rounded-lg object-cover border border-border shrink-0 bg-muted" />'
                    : '<div class="size-10 rounded-lg bg-blue-50 dark:bg-blue-950/40 border border-blue-200 dark:border-blue-800 text-[#0057C6] flex items-center justify-center shrink-0"><svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg></div>';

                $typeBadge = $item->itemType
                    ? '<span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-secondary text-secondary-foreground">'.e($item->itemType->name).'</span>'
                    : '';

                return '<div class="flex items-center gap-3 min-w-0">'
                    .$imgHtml
                    .'<div class="min-w-0"><div class="flex items-center gap-1.5 flex-wrap">'
                    .'<span class="font-semibold text-foreground truncate">'.e($item->name).'</span>'.$typeBadge
                    .'</div><span class="text-xs text-muted-foreground font-mono block">'.e($item->sku).'</span></div></div>';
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
                $val = is_object($i->tracking_type) ? $i->tracking_type->value : $i->tracking_type;

                return match ($val) {
                    'serial' => DataTableHtml::badge('Serial Tracked', 'indigo'),
                    'batch' => DataTableHtml::badge('Batch Tracked', 'blue'),
                    default => '<span class="text-xs text-muted-foreground">Standard</span>',
                };
            })
            ->editColumn('total_on_hand', fn (InventoryItem $i) => number_format((float) ($i->total_on_hand ?? 0), 2))
            ->editColumn('total_reserved', fn (InventoryItem $i) => number_format((float) ($i->total_reserved ?? 0), 2))
            ->addColumn('actions', function (InventoryItem $item) {
                return DataTableHtml::actions([
                    '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="view" data-id="'.$item->id.'">View</button>',
                    '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="edit" data-id="'.$item->id.'">Edit</button>',
                    '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-destructive/40 text-destructive hover:bg-destructive/10" data-action="delete" data-id="'.$item->id.'" data-name="'.e($item->name).'">Delete</button>',
                ]);
            })
            ->rawColumns(['item_details', 'stock_status', 'tracking_type', 'actions'])
            ->make(true);
    }

    /**
     * Store a newly created inventory item.
     */
    public function store(StoreInventoryItemRequest $request): JsonResponse
    {
        $validated = $request->validated();

        if ($request->hasFile('image')) {
            $validated['image_path'] = $request->file('image')->store('inventory/items', 'public');
        }
        unset($validated['image']);

        if ($request->hasFile('document')) {
            $doc = $request->file('document');
            $validated['document_name'] = $doc->getClientOriginalName();
            $validated['document_path'] = $doc->store('inventory/items/documents', 'public');
        }
        unset($validated['document']);

        $item = InventoryItem::create($validated);

        return response()->json([
            'message' => "Item [{$item->sku}] created successfully.",
            'item' => $item->load(['category', 'itemType', 'unit']),
        ], HttpResponse::HTTP_CREATED);
    }

    /**
     * Update the specified inventory item.
     */
    public function update(InventoryItem $item, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['required', 'integer', 'exists:inventory_categories,id'],
            'item_type_id' => ['nullable', 'integer', 'exists:inventory_item_types,id'],
            'unit_id' => ['required', 'integer', 'exists:inventory_units,id'],
            'tracking_type' => ['required', 'string', 'in:none,serial,batch'],
            'reorder_level' => ['nullable', 'numeric', 'gte:0'],
            'standard_cost' => ['nullable', 'numeric', 'gte:0'],
            'description' => ['nullable', 'string', 'max:1000'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,gif', 'max:4096'],
            'document' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,txt,csv,zip', 'max:10240'],
            'remove_document' => ['nullable', 'boolean'],
        ]);

        if ($request->hasFile('image')) {
            // Delete old image if exists
            if ($item->image_path && Storage::disk('public')->exists($item->image_path)) {
                Storage::disk('public')->delete($item->image_path);
            }
            $validated['image_path'] = $request->file('image')->store('inventory/items', 'public');
        }
        unset($validated['image']);

        if ($request->hasFile('document')) {
            if ($item->document_path && Storage::disk('public')->exists($item->document_path)) {
                Storage::disk('public')->delete($item->document_path);
            }
            $doc = $request->file('document');
            $validated['document_name'] = $doc->getClientOriginalName();
            $validated['document_path'] = $doc->store('inventory/items/documents', 'public');
        } elseif ($request->boolean('remove_document')) {
            if ($item->document_path && Storage::disk('public')->exists($item->document_path)) {
                Storage::disk('public')->delete($item->document_path);
            }
            $validated['document_path'] = null;
            $validated['document_name'] = null;
        }
        unset($validated['document'], $validated['remove_document']);

        $item->update($validated);

        return response()->json([
            'message' => "Item [{$item->sku}] updated successfully.",
            'item' => $item->fresh(['category', 'itemType', 'unit']),
        ]);
    }

    /**
     * Return simple JSON list of items for dropdowns.
     */
    public function list(Request $request): JsonResponse
    {
        $items = InventoryItem::orderBy('name')->get(['id', 'sku', 'name', 'tracking_type', 'standard_cost']);

        return response()->json(['items' => $items]);
    }

    /**
     * Delete the specified inventory item.
     */
    public function destroy(InventoryItem $item): JsonResponse
    {
        $sku = $item->sku;

        if ($item->image_path && Storage::disk('public')->exists($item->image_path)) {
            Storage::disk('public')->delete($item->image_path);
        }

        if ($item->document_path && Storage::disk('public')->exists($item->document_path)) {
            Storage::disk('public')->delete($item->document_path);
        }

        $item->delete();

        return response()->json(['message' => "Item [{$sku}] deleted successfully."]);
    }
}
