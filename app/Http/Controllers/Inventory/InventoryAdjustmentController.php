<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\InventoryAdjustment;
use App\Models\InventoryItem;
use App\Models\InventoryWarehouse;
use App\Services\IdSequenceService;
use App\Services\Inventory\Exceptions\InsufficientStockException;
use App\Services\Inventory\StockMovementService;
use App\Support\DataTableHtml;
use App\Support\InventoryCatalog;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Yajra\DataTables\Facades\DataTables;

class InventoryAdjustmentController extends Controller
{
    public function __construct(
        private readonly StockMovementService $stockMovementService,
        private readonly IdSequenceService $idSequenceService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('inventory.items_view');

        return Inertia::render('inventory/adjustments/index', [
            'summary' => [
                'total' => InventoryAdjustment::query()->count(),
                'positive' => InventoryAdjustment::query()->where('difference', '>', 0)->count(),
                'negative' => InventoryAdjustment::query()->where('difference', '<', 0)->count(),
            ],
            'warehouses' => InventoryWarehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name'])->all(),
            'can' => [
                'create' => $request->user()?->can('inventory.items_edit') ?? false,
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize('inventory.items_view');

        $warehouseId = $request->integer('warehouse_id') ?: null;

        $query = InventoryAdjustment::query()
            ->with(['item:id,code,name,unit', 'warehouse:id,code,name', 'adjuster:id,name'])
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->orderByDesc('adjusted_at')
            ->orderByDesc('id');

        return DataTables::eloquent($query)
            ->editColumn('adjustment_no', fn (InventoryAdjustment $adj): string => '<span class="font-mono text-xs font-semibold text-foreground">'.e($adj->adjustment_no).'</span>')
            ->editColumn('adjusted_at', fn (InventoryAdjustment $adj): string => '<span class="font-mono text-xs text-muted-foreground">'.e($adj->adjusted_at?->toDateString() ?? '—').'</span>')
            ->addColumn('item_label', fn (InventoryAdjustment $adj): string => $adj->item
                ? '<span class="font-medium text-foreground">'.e($adj->item->name).'</span><div class="font-mono text-[11px] text-muted-foreground">'.e($adj->item->code).'</div>'
                : '—')
            ->addColumn('warehouse_name', fn (InventoryAdjustment $adj): string => '<span class="text-xs text-foreground">'.e($adj->warehouse?->name ?? '—').'</span>')
            ->editColumn('system_quantity', fn (InventoryAdjustment $adj): string => '<span class="font-mono text-xs text-muted-foreground">'.e($this->fmtQty($adj->system_quantity)).'</span>')
            ->editColumn('counted_quantity', fn (InventoryAdjustment $adj): string => '<span class="font-mono text-xs font-semibold text-foreground">'.e($this->fmtQty($adj->counted_quantity)).'</span>')
            ->editColumn('difference', function (InventoryAdjustment $adj): string {
                $diff = (float) $adj->difference;
                $label = ($diff > 0 ? '+' : '').$this->fmtQty($diff);

                return DataTableHtml::badge($label, $diff > 0 ? 'green' : 'red');
            })
            ->editColumn('reason', fn (InventoryAdjustment $adj): string => '<span class="text-xs font-medium text-foreground">'.e($adj->reason).'</span>'
                .'<div class="text-[11px] text-muted-foreground">'.e($adj->notes).'</div>')
            ->addColumn('adjuster_name', fn (InventoryAdjustment $adj): string => '<span class="text-xs text-foreground">'.e($adj->adjuster?->name ?? '—').'</span>')
            ->rawColumns(['adjustment_no', 'adjusted_at', 'item_label', 'warehouse_name', 'system_quantity', 'counted_quantity', 'difference', 'reason', 'adjuster_name'])
            ->only(['adjustment_no', 'adjusted_at', 'item_label', 'warehouse_name', 'system_quantity', 'counted_quantity', 'difference', 'reason', 'adjuster_name'])
            ->toJson();
    }

    public function create(): Response
    {
        Gate::authorize('inventory.items_edit');

        return Inertia::render('inventory/adjustments/create', [
            'items' => InventoryCatalog::options(),
            'warehouses' => InventoryWarehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name'])->all(),
            'reasons' => [
                'Physical Count Difference',
                'Damaged',
                'Lost',
                'Found',
                'Data Entry Correction',
                'Other',
            ],
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('inventory.items_edit');

        $validated = $request->validate([
            'item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'warehouse_id' => ['required', 'integer', 'exists:inventory_warehouses,id'],
            'counted_quantity' => ['required', 'numeric', 'gte:0'],
            'reason' => ['required', 'string', 'max:120'],
            'notes' => ['required', 'string', 'max:2000'],
            'adjusted_at' => ['nullable', 'date'],
        ]);

        $source = InventoryItem::query()->findOrFail((int) $validated['item_id']);
        $target = InventoryCatalog::resolveForWarehouse($source, (int) $validated['warehouse_id']);

        $counted = number_format((float) $validated['counted_quantity'], StockMovementService::SCALE, '.', '');
        $systemQty = number_format((float) $target->quantity, StockMovementService::SCALE, '.', '');
        $difference = bcsub($counted, $systemQty, StockMovementService::SCALE);

        if (bccomp($difference, '0', StockMovementService::SCALE) === 0) {
            $msg = 'No adjustment is required because physical count equals system quantity.';

            if ($request->wantsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $msg, 'errors' => ['counted_quantity' => [$msg]]], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
            }

            return back()->withErrors(['counted_quantity' => $msg])->withInput();
        }

        $user = $request->user();
        abort_unless($user !== null, HttpResponse::HTTP_FORBIDDEN);

        $adjustedDate = ! empty($validated['adjusted_at']) ? Carbon::parse($validated['adjusted_at']) : now();

        try {
            $adjustment = DB::transaction(function () use ($target, $systemQty, $counted, $difference, $validated, $user, $adjustedDate): InventoryAdjustment {
                $adjustmentNo = $this->idSequenceService->next('inventory_adjustment', $adjustedDate);
                $movement = $this->stockMovementService->adjust(
                    $target,
                    $difference,
                    $user,
                    $adjustmentNo,
                    trim("{$validated['reason']}: {$validated['notes']}"),
                    $adjustedDate,
                );

                return InventoryAdjustment::create([
                    'adjustment_no' => $adjustmentNo,
                    'item_id' => $target->id,
                    'warehouse_id' => $target->warehouse_id,
                    'system_quantity' => $systemQty,
                    'counted_quantity' => $counted,
                    'difference' => $difference,
                    'reason' => trim((string) $validated['reason']),
                    'notes' => trim((string) $validated['notes']),
                    'adjusted_by' => $user->getKey(),
                    'adjusted_at' => $adjustedDate->toDateString(),
                    'movement_id' => $movement->id,
                ]);
            });
        } catch (InsufficientStockException $exception) {
            if ($request->wantsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $exception->getMessage(), 'errors' => ['counted_quantity' => [$exception->getMessage()]]], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
            }

            return back()->withErrors(['counted_quantity' => $exception->getMessage()])->withInput();
        }

        $message = "Stock adjustment [{$adjustment->adjustment_no}] posted.";

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'adjustment' => $adjustment], HttpResponse::HTTP_CREATED);
        }

        return redirect()->route('inventory.adjustments.index')->with('success', $message);
    }

    private function fmtQty(string|float|int $value): string
    {
        $formatted = number_format((float) $value, 4, '.', '');
        $trimmed = rtrim(rtrim($formatted, '0'), '.');

        return $trimmed === '' ? '0' : $trimmed;
    }
}
