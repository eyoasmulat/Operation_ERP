<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\AssetStatus;
use App\Enums\SerialStatus;
use App\Enums\TrackingType;
use App\Http\Controllers\Controller;
use App\Models\InventoryAsset;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\InventorySerial;
use App\Models\InventoryStockLevel;
use App\Models\InventoryWarehouse;
use App\Services\IdSequenceService;
use App\Services\Inventory\AssetLifecycleService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Yajra\DataTables\Facades\DataTables;

class AssetController extends Controller
{
    public function __construct(
        protected readonly AssetLifecycleService $lifecycleService,
        protected readonly IdSequenceService $idSequenceService
    ) {}

    /**
     * Display the IT asset registry.
     */
    public function index(Request $request): Response|JsonResponse
    {
        if ($request->wantsJson()) {
            $query = InventoryAsset::query()
                ->with(['item:id,sku,name', 'warehouse:id,code,name', 'currentAssignment.employee:id,full_name'])
                ->latest('id');

            if ($request->filled('status')) {
                $status = $request->input('status');
                if ($status === 'available') {
                    $query->whereIn('status', [AssetStatus::Available, AssetStatus::Received])
                        ->whereDoesntHave('assignments', fn ($q) => $q->whereNull('returned_at'));
                } else {
                    $query->where('status', $status);
                }
            }

            if ($request->filled('warehouse_id')) {
                $query->where('warehouse_id', $request->input('warehouse_id'));
            }

            if ($request->filled('search')) {
                $search = $request->input('search');
                $query->where(function ($q) use ($search) {
                    $q->where('asset_tag', 'like', "%{$search}%")
                        ->orWhere('brand', 'like', "%{$search}%")
                        ->orWhere('model', 'like', "%{$search}%");
                });
            }

            return response()->json($query->paginate($request->integer('per_page', 25)));
        }

        $totalAssets = InventoryAsset::count();
        $available = InventoryAsset::where('status', 'available')->count();
        $assigned = InventoryAsset::where('status', 'assigned')->count();
        $underMaintenance = InventoryAsset::where('status', 'under_maintenance')->count();

        return Inertia::render('inventory/assets/index', [
            'items' => InventoryItem::orderBy('name')->get(['id', 'sku', 'name']),
            'warehouses' => InventoryWarehouse::orderBy('name')->get(['id', 'code', 'name']),
            'stats' => [
                ['label' => 'Total Assets', 'value' => $totalAssets],
                ['label' => 'Available', 'value' => $available],
                ['label' => 'Assigned', 'value' => $assigned],
                ['label' => 'Under Maintenance', 'value' => $underMaintenance],
            ],
            'can' => [
                'create' => $request->user()?->can('inventory_assets.create') ?? true,
                'edit' => $request->user()?->can('inventory_assets.edit') ?? true,
                'assign' => $request->user()?->can('inventory_assets.assign') ?? true,
            ],
        ]);
    }

    /**
     * Show the form for creating a new asset.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('inventory/assets/create', [
            'warehouses' => InventoryWarehouse::orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    /**
     * Yajra DataTable endpoint for assets.
     */
    public function data(Request $request): JsonResponse
    {
        $assets = InventoryAsset::query()
            ->with(['item:id,sku,name', 'warehouse:id,code,name', 'currentAssignment.employee:id,full_name'])
            ->select('inventory_assets.*');

        if ($request->filled('status')) {
            $assets->where('status', $request->input('status'));
        }

        if ($request->filled('warehouse_id')) {
            $assets->where('warehouse_id', $request->input('warehouse_id'));
        }

        return DataTables::eloquent($assets)
            ->filter(function ($query) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                if ($keyword) {
                    $query->where(function ($q) use ($keyword) {
                        $q->where('asset_tag', 'like', "%{$keyword}%")
                            ->orWhere('brand', 'like', "%{$keyword}%")
                            ->orWhere('model', 'like', "%{$keyword}%");
                    });
                }
            }, true)
            ->addColumn('asset_info', function (InventoryAsset $asset) {
                $imgHtml = $asset->image_path
                    ? '<img src="'.asset('storage/'.$asset->image_path).'" alt="" class="size-10 rounded-lg object-cover border border-border shrink-0 bg-muted" />'
                    : '<div class="size-10 rounded-lg bg-blue-50 dark:bg-blue-950/40 border border-blue-200 dark:border-blue-800 text-[#0057C6] flex items-center justify-center shrink-0"><svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z"/></svg></div>';

                return '<div class="flex items-center gap-3 min-w-0">'
                    .$imgHtml
                    .'<div class="min-w-0"><span class="font-semibold text-primary font-mono block">'.e($asset->asset_tag).'</span>'
                    .'<span class="text-xs text-muted-foreground">'.e($asset->item?->name ?? '—').'</span>'
                    .($asset->brand || $asset->model ? '<span class="text-xs text-muted-foreground block">'.e(trim(($asset->brand ?? '').' '.($asset->model ?? ''))).'</span>' : '')
                    .'</div></div>';
            })
            ->addColumn('warehouse_name', fn (InventoryAsset $a) => $a->warehouse?->full_name ?? '—')
            ->addColumn('holder', function (InventoryAsset $a) {
                if ($a->currentAssignment) {
                    return '<span class="text-xs font-medium text-foreground">'.e($a->currentAssignment->employee?->name ?? 'Assigned').'</span>';
                }

                return '<span class="text-xs text-muted-foreground">In Warehouse</span>';
            })
            ->addColumn('status_badge', function (InventoryAsset $a) {
                $val = is_object($a->status) ? $a->status->value : $a->status;
                $tone = match ($val) {
                    'available' => 'emerald',
                    'assigned' => 'indigo',
                    'under_maintenance' => 'amber',
                    'damaged', 'lost' => 'rose',
                    'retired', 'disposed' => 'slate',
                    default => 'slate',
                };

                return DataTableHtml::badge(ucfirst(str_replace('_', ' ', $val)), $tone);
            })
            ->addColumn('condition_badge', function (InventoryAsset $a) {
                $val = is_object($a->condition) ? $a->condition->value : $a->condition;
                $tone = match ($val) {
                    'new' => 'emerald',
                    'good' => 'blue',
                    'fair' => 'amber',
                    'damaged', 'unusable' => 'rose',
                    default => 'slate',
                };

                return DataTableHtml::badge(ucfirst($val), $tone);
            })
            ->addColumn('actions', function (InventoryAsset $asset) {
                $buttons = [];
                $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="view" data-id="'.$asset->id.'">View</button>';

                if ($asset->canBeAssigned()) {
                    $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-primary/40 text-primary hover:bg-primary/10" data-action="assign" data-id="'.$asset->id.'">Assign</button>';
                }

                if ($asset->isAssigned()) {
                    $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="return" data-id="'.$asset->id.'">Return</button>';
                }

                $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="edit" data-id="'.$asset->id.'">Edit</button>';

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['asset_info', 'holder', 'status_badge', 'condition_badge', 'actions'])
            ->make(true);
    }

    /**
     * Store a newly created asset.
     */
    public function store(Request $request): JsonResponse
    {
        // Get item to check tracking type
        $item = InventoryItem::findOrFail($request->input('item_id'));

        // Build validation rules based on tracking type
        $rules = [
            'item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'brand' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'condition' => ['required', 'string', 'in:new,good,fair,damaged,unusable'],
            'warehouse_id' => ['nullable', 'integer', 'exists:inventory_warehouses,id'],
            'location_id' => ['nullable', 'integer', 'exists:inventory_locations,id'],
            'specifications' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,gif', 'max:4096'],
            'document' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,txt,csv,zip', 'max:10240'],
        ];

        // Add tracking-specific validation
        if ($item->tracking_type === TrackingType::Serial) {
            $rules['serial_no'] = ['nullable', 'string', 'max:100'];
            $rules['serial_id'] = ['nullable', 'integer', 'exists:inventory_serials,id'];
        } elseif ($item->tracking_type === TrackingType::Batch) {
            $rules['batch_id'] = ['required', 'integer', 'exists:inventory_batches,id'];
        } else {
            $rules['quantity'] = ['nullable', 'integer', 'min:1'];
        }

        $validated = $request->validate($rules);

        // Validate that the item has available stock in the selected warehouse
        if ($request->filled('warehouse_id')) {
            $availableStock = InventoryStockLevel::where('item_id', $item->id)
                ->where('warehouse_id', $request->input('warehouse_id'))
                ->whereRaw('(quantity_on_hand - quantity_reserved) > 0')
                ->exists();

            if (! $availableStock) {
                return response()->json([
                    'message' => 'The selected item is not available in the selected warehouse or has insufficient stock.',
                    'errors' => [
                        'item_id' => ['This item is not available in the selected warehouse.'],
                    ],
                ], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        // Generate asset tag
        $validated['asset_tag'] = $this->generateAssetTag($item);

        // Handle serial tracking: create new serial if serial_no provided
        if ($item->tracking_type === TrackingType::Serial && $request->filled('serial_no')) {
            $serial = InventorySerial::create([
                'item_id' => $item->id,
                'serial_no' => $request->input('serial_no'),
                'warehouse_id' => $validated['warehouse_id'] ?? null,
                'status' => SerialStatus::InStock,
            ]);
            $validated['serial_id'] = $serial->id;
        }

        if ($request->hasFile('image')) {
            $validated['image_path'] = $request->file('image')->store('inventory/assets', 'public');
        }
        unset($validated['image']);

        if ($request->hasFile('document')) {
            $doc = $request->file('document');
            $validated['document_name'] = $doc->getClientOriginalName();
            $validated['document_path'] = $doc->store('inventory/assets/documents', 'public');
        }
        unset($validated['document']);

        $validated['status'] = $validated['status'] ?? AssetStatus::Available;

        // Remove serial_no from final data
        unset($validated['serial_no']);

        $asset = InventoryAsset::create($validated);

        return response()->json([
            'message' => "Asset [{$asset->asset_tag}] created successfully.",
            'asset' => $asset->load(['item', 'warehouse', 'serial', 'batch']),
        ], HttpResponse::HTTP_CREATED);
    }

    /**
     * Display the specified asset with full details.
     */
    public function show(InventoryAsset $asset): JsonResponse
    {
        $asset->load([
            'item.category',
            'item.itemType',
            'serial',
            'batch',
            'warehouse',
            'location',
            'assignments.employee',
            'currentAssignment.employee',
            'statusHistory.changer',
            'maintenance.technician',
            'warranties',
        ]);

        // Get allowed next states
        $allowedNextStates = $this->lifecycleService->getAllowedNextStates($asset);

        return response()->json([
            'asset' => $asset,
            'allowed_next_states' => array_map(fn ($status) => $status->value, $allowedNextStates),
        ]);
    }

    /**
     * Update the specified asset.
     */
    public function update(InventoryAsset $asset, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'brand' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'condition' => ['required', 'string', 'in:new,good,fair,damaged,unusable'],
            'warehouse_id' => ['nullable', 'integer', 'exists:inventory_warehouses,id'],
            'location_id' => ['nullable', 'integer', 'exists:inventory_locations,id'],
            'specifications' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,gif', 'max:4096'],
            'document' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,txt,csv,zip', 'max:10240'],
            'remove_document' => ['nullable', 'boolean'],
            'batch_id' => ['nullable', 'integer', 'exists:inventory_batches,id'],
            'quantity' => ['nullable', 'integer', 'min:1'],
        ]);

        if ($request->hasFile('image')) {
            if ($asset->image_path && Storage::disk('public')->exists($asset->image_path)) {
                Storage::disk('public')->delete($asset->image_path);
            }
            $validated['image_path'] = $request->file('image')->store('inventory/assets', 'public');
        }
        unset($validated['image']);

        if ($request->hasFile('document')) {
            if ($asset->document_path && Storage::disk('public')->exists($asset->document_path)) {
                Storage::disk('public')->delete($asset->document_path);
            }
            $doc = $request->file('document');
            $validated['document_name'] = $doc->getClientOriginalName();
            $validated['document_path'] = $doc->store('inventory/assets/documents', 'public');
        } elseif ($request->boolean('remove_document')) {
            if ($asset->document_path && Storage::disk('public')->exists($asset->document_path)) {
                Storage::disk('public')->delete($asset->document_path);
            }
            $validated['document_path'] = null;
            $validated['document_name'] = null;
        }
        unset($validated['document'], $validated['remove_document']);

        $asset->update($validated);

        return response()->json([
            'message' => "Asset [{$asset->asset_tag}] updated successfully.",
            'asset' => $asset->fresh(['item', 'warehouse', 'location', 'serial', 'batch']),
        ]);
    }

    /**
     * Delete the specified asset.
     */
    public function destroy(InventoryAsset $asset): JsonResponse
    {
        $assetTag = $asset->asset_tag;

        // Only allow deletion if asset is not assigned or disposed
        if ($asset->isAssigned()) {
            return response()->json([
                'message' => 'Cannot delete an assigned asset. Return it first.',
            ], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($asset->image_path && Storage::disk('public')->exists($asset->image_path)) {
            Storage::disk('public')->delete($asset->image_path);
        }

        if ($asset->document_path && Storage::disk('public')->exists($asset->document_path)) {
            Storage::disk('public')->delete($asset->document_path);
        }

        $asset->delete();

        return response()->json(['message' => "Asset [{$assetTag}] deleted successfully."]);
    }

    /**
     * Get available items for a specific warehouse with stock.
     */
    public function availableItems(Request $request): JsonResponse
    {
        $warehouseId = $request->input('warehouse_id');

        if (! $warehouseId) {
            return response()->json(['items' => []]);
        }

        // Get items that have available stock in the selected warehouse
        $items = InventoryItem::query()
            ->select('inventory_items.id', 'inventory_items.sku', 'inventory_items.name', 'inventory_items.tracking_type')
            ->join('inventory_stock_levels', 'inventory_items.id', '=', 'inventory_stock_levels.item_id')
            ->where('inventory_stock_levels.warehouse_id', $warehouseId)
            ->whereRaw('(inventory_stock_levels.quantity_on_hand - inventory_stock_levels.quantity_reserved) > 0')
            ->groupBy('inventory_items.id', 'inventory_items.sku', 'inventory_items.name', 'inventory_items.tracking_type')
            ->orderBy('inventory_items.name')
            ->get();

        return response()->json(['items' => $items]);
    }

    /**
     * Get item details including tracking type and available serials/batches.
     */
    public function itemDetails(Request $request): JsonResponse
    {
        $itemId = $request->input('item_id');
        $warehouseId = $request->input('warehouse_id');

        $item = InventoryItem::with(['unit'])->findOrFail($itemId);

        $response = [
            'item' => $item,
            'tracking_type' => $item->tracking_type->value ?? 'none',
        ];

        // If serial tracking, get available serials for the warehouse
        if ($item->tracking_type === TrackingType::Serial) {
            $serialsQuery = InventorySerial::where('item_id', $itemId)
                ->where('status', SerialStatus::InStock)
                ->whereNull('current_holder_id');

            if ($warehouseId) {
                $serialsQuery->where('warehouse_id', $warehouseId);
            }

            $response['available_serials'] = $serialsQuery->get(['id', 'serial_no', 'warehouse_id']);
        }

        // If batch tracking, get available batches for the warehouse
        if ($item->tracking_type === TrackingType::Batch) {
            $batchesQuery = InventoryBatch::where('item_id', $itemId);

            // Only show batches that have stock in this warehouse
            if ($warehouseId) {
                $batchesQuery->whereExists(function ($query) use ($warehouseId) {
                    $query->select(\DB::raw(1))
                        ->from('inventory_stock_levels')
                        ->whereColumn('inventory_stock_levels.batch_id', 'inventory_batches.id')
                        ->where('inventory_stock_levels.warehouse_id', $warehouseId)
                        ->whereRaw('(inventory_stock_levels.quantity_on_hand - inventory_stock_levels.quantity_reserved) > 0');
                });
            }

            $response['available_batches'] = $batchesQuery->get(['id', 'batch_no', 'manufactured_at', 'expires_at']);
        }

        return response()->json($response);
    }

    /**
     * Generate a unique asset tag.
     */
    protected function generateAssetTag(InventoryItem $item): string
    {
        try {
            return $this->idSequenceService->next('inventory_asset');
        } catch (\Throwable) {
            $prefix = 'AIT-';
            if ($item->itemType) {
                $prefix .= strtoupper(substr($item->itemType->code, 0, 3)).'-';
            }

            return $prefix.now()->format('Y').'-'.str_pad((string) mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
        }
    }
}
