<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\InventoryWarehouse;
use App\Services\Inventory\BatchExpiryService;
use App\Support\DataTableHtml;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class BatchController extends Controller
{
    public function __construct(
        protected readonly BatchExpiryService $batchExpiryService
    ) {}

    /**
     * Yajra DataTable endpoint for batches list.
     */
    public function data(Request $request): JsonResponse
    {
        $batches = InventoryBatch::query()
            ->with(['item:id,sku,name'])
            ->withSum('stockLevels as total_stock', 'quantity_on_hand')
            ->select('inventory_batches.*');

        return DataTables::eloquent($batches)
            ->filter(function ($query) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                if ($keyword) {
                    $query->where('batch_no', 'like', "%{$keyword}%");
                }
            }, true)
            ->addColumn('batch_info', function (InventoryBatch $b) {
                return '<div class="min-w-0">'
                    .'<span class="font-semibold font-mono text-foreground block">'.e($b->batch_no).'</span>'
                    .'<span class="text-xs text-muted-foreground">'.e($b->item?->name ?? '—').'</span>'
                    .'</div>';
            })
            ->editColumn('expires_at', function (InventoryBatch $b) {
                if (! $b->expires_at) {
                    return '<span class="text-xs text-muted-foreground">No Expiry</span>';
                }
                $exp = Carbon::parse($b->expires_at);
                $isExpired = $exp->isPast();
                $isNear = ! $isExpired && $exp->diffInDays(now()) <= 30;

                $badge = $isExpired
                    ? DataTableHtml::badge('Expired ('.$exp->format('j M Y').')', 'rose')
                    : ($isNear ? DataTableHtml::badge('Expiring Soon ('.$exp->format('j M Y').')', 'amber') : '<span class="text-xs text-foreground">'.$exp->format('j M Y').'</span>');

                return $badge;
            })
            ->editColumn('total_stock', fn (InventoryBatch $b) => number_format((float) ($b->total_stock ?? 0), 2))
            ->addColumn('actions', function (InventoryBatch $b) {
                return DataTableHtml::actions([
                    '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="view-batch" data-id="'.$b->id.'">View</button>',
                ]);
            })
            ->rawColumns(['batch_info', 'expires_at', 'actions'])
            ->make(true);
    }

    /**
     * Display a listing of inventory batches with stock levels.
     */
    public function index(Request $request): JsonResponse
    {
        $query = InventoryBatch::query()
            ->with(['item:id,sku,name', 'stockLevels.warehouse:id,code,name'])
            ->latest('id');

        if ($request->filled('item_id')) {
            $query->where('item_id', $request->input('item_id'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where('batch_no', 'like', "%{$search}%");
        }

        $batches = $query->paginate($request->integer('per_page', 25));

        return response()->json($batches);
    }

    /**
     * Display the specified batch with item and stock details.
     */
    public function show(InventoryBatch $batch): JsonResponse
    {
        $batch->load([
            'item.category',
            'item.unit',
            'stockLevels.warehouse',
            'stockLevels.location',
            'movements',
        ]);

        return response()->json(['batch' => $batch]);
    }

    /**
     * Get batches expiring within a threshold number of days.
     */
    public function expiring(Request $request): JsonResponse
    {
        $days = $request->integer('days', 30);
        $warehouseId = $request->filled('warehouse_id') ? $request->integer('warehouse_id') : null;

        $expiringBatches = $this->batchExpiryService->getExpiringBatches(
            daysThreshold: $days,
            warehouseId: $warehouseId
        );

        return response()->json([
            'days_threshold' => $days,
            'expiring_count' => $expiringBatches->count(),
            'batches' => $expiringBatches,
        ]);
    }

    /**
     * Get all currently expired batches that still hold physical stock.
     */
    public function expired(Request $request): JsonResponse
    {
        $warehouseId = $request->filled('warehouse_id') ? $request->integer('warehouse_id') : null;

        $expiredBatches = $this->batchExpiryService->getExpiredBatches(
            warehouseId: $warehouseId
        );

        return response()->json([
            'expired_count' => $expiredBatches->count(),
            'batches' => $expiredBatches,
        ]);
    }

    /**
     * Get batches sorted by FEFO (First-Expiry-First-Out) for a specific item and warehouse.
     */
    public function fefo(InventoryItem $item, InventoryWarehouse $warehouse): JsonResponse
    {
        $batches = $this->batchExpiryService->getFefoAvailableBatches($item, $warehouse);

        return response()->json([
            'item' => $item->only(['id', 'sku', 'name']),
            'warehouse' => $warehouse->only(['id', 'code', 'name']),
            'batches' => $batches,
        ]);
    }
}
