<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\ItemStatus;
use App\Enums\MovementType;
use App\Http\Controllers\Controller;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventorySerial;
use App\Models\InventoryStockMovement;
use App\Models\InventoryWarehouse;
use App\Models\ProcurementReceipt;
use App\Services\Inventory\Exceptions\InsufficientStockException;
use App\Services\Inventory\StockMovementService;
use App\Services\Procurement\ProcurementOrderService;
use App\Support\DataTableHtml;
use App\Support\InventoryCatalog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Yajra\DataTables\Facades\DataTables;

class InventoryLedgerController extends Controller
{
    public function __construct(
        private readonly StockMovementService $stockMovementService,
        private readonly ProcurementOrderService $procurementOrders,
    ) {}

    public function stockInIndex(Request $request): Response
    {
        Gate::authorize('inventory.items_view');

        $monthStart = now()->startOfMonth();
        $inboundTypes = [
            MovementType::Receipt->value,
            MovementType::AdjustmentIn->value,
            MovementType::Return->value,
        ];

        $baseQuery = InventoryStockMovement::query()->whereIn('type', $inboundTypes);

        return Inertia::render('inventory/stock-in/index', [
            'summary' => [
                'total_documents' => (clone $baseQuery)->count(),
                'this_month_documents' => (clone $baseQuery)->where('moved_at', '>=', $monthStart)->count(),
                'total_units' => round((float) (clone $baseQuery)->sum('quantity'), 2),
            ],
            'warehouses' => $this->warehouseOptions(),
            'can' => [
                'create' => $request->user()?->can('inventory.items_edit') ?? false,
            ],
        ]);
    }

    public function stockInData(Request $request): JsonResponse
    {
        Gate::authorize('inventory.items_view');

        $query = $this->filteredMovementsQuery($request, [
            MovementType::Receipt->value,
            MovementType::AdjustmentIn->value,
            MovementType::Return->value,
        ]);

        return $this->movementDataTable($query);
    }

    public function stockInCreate(): Response
    {
        Gate::authorize('inventory.items_edit');

        return Inertia::render('inventory/stock-in/create', [
            'items' => InventoryCatalog::options(),
            'warehouses' => $this->warehouseOptions(),
            'reasons' => $this->reasonOptions('in', ['Opening Balance', 'Return from Department', 'Donation', 'PO Receipt (GRN)', 'Positive Adjustment']),
            'grn_options' => $this->postedGrnOptions(),
        ]);
    }

    public function stockInStore(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('inventory.items_edit');

        if ($request->filled('grn_id')) {
            $validated = $request->validate([
                'grn_id' => ['required', 'integer', 'exists:procurement_receipts,id'],
                'moved_at' => ['nullable', 'date'],
                'notes' => ['nullable', 'string', 'max:1000'],
            ]);
            $actor = $request->user();
            abort_unless($actor !== null, HttpResponse::HTTP_FORBIDDEN);

            $receipt = $this->procurementOrders->stockInReceipt(
                ProcurementReceipt::query()->findOrFail((int) $validated['grn_id']),
                $actor,
                isset($validated['moved_at']) ? Carbon::parse($validated['moved_at']) : null,
                isset($validated['notes']) ? trim($validated['notes']) : null,
            );
            $message = "Stock In confirmed for GRN {$receipt->receipt_number}.";

            if ($request->wantsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $message, 'receipt' => $receipt], HttpResponse::HTTP_CREATED);
            }

            return redirect()->route('inventory.stock-in.index')->with('success', $message);
        }

        $validated = $request->validate([
            'item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'warehouse_id' => ['required', 'integer', Rule::exists('inventory_warehouses', 'id')->where('is_active', true)],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'max:120'],
            'reference' => ['nullable', 'string', 'max:150'],
            'moved_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validated['reason'] === 'PO Receipt (GRN)') {
            throw ValidationException::withMessages([
                'grn_id' => 'Select the Goods Receipt Note to confirm its Stock In.',
            ]);
        }

        $source = InventoryItem::query()->findOrFail((int) $validated['item_id']);
        if ($source->tracking_mode === 'serial_number') {
            throw ValidationException::withMessages([
                'item_id' => 'Serial tracked stock must be confirmed through its Goods Receipt Note.',
            ]);
        }
        $target = InventoryCatalog::resolveForWarehouse($source, (int) $validated['warehouse_id']);

        $movedAt = ! empty($validated['moved_at']) ? Carbon::parse($validated['moved_at']) : now();
        $reference = isset($validated['reference']) && trim((string) $validated['reference']) !== ''
            ? trim((string) $validated['reference'])
            : null;
        $notes = trim((string) ($validated['notes'] ?? '')) ?: null;

        $movement = $this->stockMovementService->stockIn(
            $target,
            $validated['quantity'],
            $request->user(),
            $reference,
            $notes,
            $movedAt,
            $validated['reason'],
        );

        $message = "Stock In [{$movement->movement_no}] posted for [{$target->code}].";

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'movement' => $movement], HttpResponse::HTTP_CREATED);
        }

        return redirect()->route('inventory.stock-in.index')->with('success', $message);
    }

    public function stockOutIndex(Request $request): Response
    {
        Gate::authorize('inventory.items_view');

        $monthStart = now()->startOfMonth();
        $outboundTypes = [
            MovementType::Issue->value,
            MovementType::AdjustmentOut->value,
            MovementType::Disposal->value,
        ];

        $baseQuery = InventoryStockMovement::query()->whereIn('type', $outboundTypes);

        return Inertia::render('inventory/stock-out/index', [
            'summary' => [
                'total_documents' => (clone $baseQuery)->count(),
                'this_month_documents' => (clone $baseQuery)->where('moved_at', '>=', $monthStart)->count(),
                'total_units' => round(abs((float) (clone $baseQuery)->sum('quantity')), 2),
            ],
            'warehouses' => $this->warehouseOptions(),
            'can' => [
                'create' => $request->user()?->can('inventory.items_edit') ?? false,
            ],
        ]);
    }

    public function stockOutData(Request $request): JsonResponse
    {
        Gate::authorize('inventory.items_view');

        $query = $this->filteredMovementsQuery($request, [
            MovementType::Issue->value,
            MovementType::AdjustmentOut->value,
            MovementType::Disposal->value,
        ]);

        return $this->movementDataTable($query);
    }

    public function stockOutCreate(): Response
    {
        Gate::authorize('inventory.items_edit');

        $serialsByItem = InventorySerial::query()
            ->where('status', ItemStatus::Available)
            ->orderBy('asset_tag')
            ->get(['id', 'item_id', 'asset_tag', 'serial_number'])
            ->groupBy('item_id');
        $items = collect(InventoryCatalog::options())
            ->map(function (array $item) use ($serialsByItem): array {
                $item['serial_units'] = $serialsByItem->get($item['id'], collect())
                    ->map(fn (InventorySerial $serial): array => [
                        'id' => $serial->id,
                        'asset_tag' => $serial->asset_tag,
                        'serial_number' => $serial->serial_number,
                    ])
                    ->all();

                return $item;
            })
            ->all();

        return Inertia::render('inventory/stock-out/create', [
            'items' => $items,
            'warehouses' => $this->warehouseOptions(),
            'reasons' => $this->reasonOptions('out', ['Issue to Department', 'Damage / Write-off', 'Return to Supplier', 'Negative Adjustment']),
        ]);
    }

    public function stockOutStore(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('inventory.items_edit');

        $validated = $request->validate([
            'item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'warehouse_id' => ['required', 'integer', 'exists:inventory_warehouses,id'],
            'serial_id' => ['nullable', 'integer', 'exists:inventory_serials,id'],
            'quantity' => ['nullable', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'max:120'],
            'reference' => ['required', 'string', 'max:150'],
            'moved_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $source = InventoryItem::query()->findOrFail((int) $validated['item_id']);
        $target = (int) $source->warehouse_id === (int) $validated['warehouse_id']
            ? $source
            : InventoryItem::query()
                ->where('product_key', $source->product_key)
                ->where('warehouse_id', (int) $validated['warehouse_id'])
                ->first();

        if ($target === null) {
            return $this->validationRedirectOrJson(
                $request,
                'warehouse_id',
                'This item does not have stock in the selected warehouse.',
            );
        }

        $movedAt = ! empty($validated['moved_at']) ? Carbon::parse($validated['moved_at']) : now();
        $notes = trim((string) ($validated['notes'] ?? '')) ?: null;
        $isDisposal = str_contains(strtolower($validated['reason']), 'damage')
            || str_contains(strtolower($validated['reason']), 'write-off')
            || str_contains(strtolower($validated['reason']), 'dispos');

        if ($target->isIndividuallyTracked()) {
            if (empty($validated['serial_id'])) {
                return $this->validationRedirectOrJson($request, 'serial_id', 'Select the Asset Tag number for the unit being stocked out.');
            }

            if (isset($validated['quantity']) && (float) $validated['quantity'] !== 1.0) {
                return $this->validationRedirectOrJson($request, 'quantity', 'Stock out one serialized unit per Asset Tag.');
            }

            $reason = (string) $validated['reason'];
            $normalizedReason = strtolower($reason);
            $finalStatus = str_contains($normalizedReason, 'supplier')
                ? ItemStatus::Retired
                : (str_contains($normalizedReason, 'damage')
                    ? ItemStatus::Damaged
                    : (str_contains($normalizedReason, 'write-off') || str_contains($normalizedReason, 'dispos')
                        ? ItemStatus::Disposed
                        : ItemStatus::Assigned));

            try {
                $movement = $this->stockMovementService->stockOutSerial(
                    $target,
                    (int) $validated['serial_id'],
                    $isDisposal,
                    $finalStatus,
                    $request->user(),
                    $validated['reference'],
                    $notes,
                    $movedAt,
                    $reason,
                );
            } catch (InsufficientStockException $exception) {
                return $this->validationRedirectOrJson($request, 'serial_id', $exception->getMessage());
            } catch (\InvalidArgumentException $exception) {
                return $this->validationRedirectOrJson($request, 'serial_id', $exception->getMessage());
            }

            $assetTag = $movement->serial()->value('asset_tag');
            $message = "Stock Out [{$movement->movement_no}] posted for Asset Tag [{$assetTag}].";

            if ($request->wantsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $message, 'movement' => $movement->load('serial')], HttpResponse::HTTP_CREATED);
            }

            return redirect()->route('inventory.stock-out.index')->with('success', $message);
        }

        if (! empty($validated['serial_id'])) {
            return $this->validationRedirectOrJson($request, 'serial_id', 'Select a quantity tracked item for amount-based stock out.');
        }

        if (empty($validated['quantity'])) {
            return $this->validationRedirectOrJson($request, 'quantity', 'Enter the quantity to stock out.');
        }

        try {
            $movement = $isDisposal
                ? $this->stockMovementService->dispose($target, $validated['quantity'], $request->user(), $validated['reference'], $notes, $movedAt)
                : $this->stockMovementService->issue($target, $validated['quantity'], $request->user(), $validated['reference'], $notes, $movedAt, $validated['reason']);
        } catch (InsufficientStockException $exception) {
            return $this->validationRedirectOrJson($request, 'quantity', $exception->getMessage());
        }

        $message = "Stock Out [{$movement->movement_no}] posted for [{$target->code}].";

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'movement' => $movement], HttpResponse::HTTP_CREATED);
        }

        return redirect()->route('inventory.stock-out.index')->with('success', $message);
    }

    public function movementsIndex(): Response
    {
        Gate::authorize('inventory.items_view');

        return Inertia::render('inventory/movements/index', [
            'warehouses' => $this->warehouseOptions(),
            'items' => InventoryCatalog::options(),
            'type_options' => array_map(
                fn (MovementType $type): array => ['value' => $type->value, 'label' => $type->label()],
                MovementType::cases(),
            ),
        ]);
    }

    public function movementsData(Request $request): JsonResponse
    {
        Gate::authorize('inventory.items_view');

        $query = $this->filteredMovementsQuery($request);

        return $this->movementDataTable($query);
    }

    public function stockLevelsIndex(): Response
    {
        Gate::authorize('inventory.items_view');

        $all = InventoryItem::query()->get(['quantity', 'reserved_quantity', 'reorder_level']);
        $outCount = $all->filter(fn (InventoryItem $i): bool => (float) $i->quantity <= 0)->count();
        $lowCount = $all->filter(fn (InventoryItem $i): bool => (float) $i->quantity > 0 && (float) $i->reorder_level > 0 && (float) $i->quantity <= (float) $i->reorder_level)->count();

        return Inertia::render('inventory/stock-levels/index', [
            'summary' => [
                'total_records' => $all->count(),
                'total_on_hand' => round((float) $all->sum('quantity'), 2),
                'low_stock' => $lowCount,
                'out_of_stock' => $outCount,
            ],
            'warehouses' => $this->warehouseOptions(),
            'categories' => InventoryCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code'])->all(),
        ]);
    }

    public function stockLevelsData(Request $request): JsonResponse
    {
        Gate::authorize('inventory.items_view');

        $warehouseId = $request->integer('warehouse_id') ?: null;
        $categoryId = $request->integer('category_id') ?: null;
        $statusFilter = trim((string) $request->query('stock_status', ''));

        $query = InventoryItem::query()
            ->with(['category:id,name,code', 'warehouse:id,code,name'])
            ->when($warehouseId !== null, fn (Builder $q) => $q->where('warehouse_id', $warehouseId))
            ->when($categoryId !== null, fn (Builder $q) => $q->where('category_id', $categoryId))
            ->when($statusFilter === 'out_of_stock', fn (Builder $q) => $q->where('quantity', '<=', 0))
            ->when($statusFilter === 'low_stock', fn (Builder $q) => $q->where('quantity', '>', 0)->where('reorder_level', '>', 0)->whereColumn('quantity', '<=', 'reorder_level'))
            ->when($statusFilter === 'in_stock', fn (Builder $q) => $q->where('quantity', '>', 0)->where(fn (Builder $s) => $s->where('reorder_level', '<=', 0)->orWhereColumn('quantity', '>', 'reorder_level')))
            ->orderBy('name')
            ->orderBy('warehouse_id');

        return DataTables::eloquent($query)
            ->editColumn('code', fn (InventoryItem $item): string => '<a data-inertia-link href="'.e(route('inventory.stock-card.index', ['item_id' => $item->id, 'warehouse_id' => $item->warehouse_id])).'" class="font-mono text-xs font-semibold text-primary hover:underline">'.e($item->code).'</a>')
            ->editColumn('name', fn (InventoryItem $item): string => '<span class="font-medium text-foreground">'.e($item->name).'</span>'
                .($item->category ? '<div class="text-[11px] text-muted-foreground">'.e($item->category->name).'</div>' : ''))
            ->addColumn('warehouse_name', fn (InventoryItem $item): string => '<span class="text-xs text-foreground">'.e($item->warehouse?->name ?? '—').'</span>')
            ->editColumn('quantity', fn (InventoryItem $item): string => '<span class="font-mono text-xs font-semibold">'.e($this->fmtQty($item->quantity).' '.$item->unit).'</span>')
            ->editColumn('reserved_quantity', fn (InventoryItem $item): string => '<span class="font-mono text-xs text-muted-foreground">'.e($this->fmtQty($item->reserved_quantity)).'</span>')
            ->addColumn('available_quantity', fn (InventoryItem $item): string => '<span class="font-mono text-xs font-semibold text-foreground">'.e($this->fmtQty($item->availableQuantity())).'</span>')
            ->editColumn('reorder_level', fn (InventoryItem $item): string => '<span class="font-mono text-xs text-muted-foreground">'.e($this->fmtQty($item->reorder_level)).'</span>')
            ->addColumn('status_badge', function (InventoryItem $item): string {
                $status = $item->stockStatus();

                return DataTableHtml::badge($status->label(), $status->badge());
            })
            ->addColumn('actions', function (InventoryItem $item): string {
                $url = route('inventory.stock-card.index', ['item_id' => $item->id, 'warehouse_id' => $item->warehouse_id]);

                return DataTableHtml::actions([
                    DataTableHtml::eyeLink($url, 'Open Stock Card'),
                ]);
            })
            ->rawColumns(['code', 'name', 'warehouse_name', 'quantity', 'reserved_quantity', 'available_quantity', 'reorder_level', 'status_badge', 'actions'])
            ->only(['code', 'name', 'warehouse_name', 'quantity', 'reserved_quantity', 'available_quantity', 'reorder_level', 'status_badge', 'actions'])
            ->toJson();
    }

    public function stockCardIndex(Request $request): Response
    {
        Gate::authorize('inventory.items_view');

        $items = InventoryCatalog::options();
        $selectedItemId = $request->integer('item_id') ?: ($items[0]['id'] ?? null);
        $selectedWarehouseId = $request->integer('warehouse_id') ?: null;

        return Inertia::render('inventory/stock-card/index', [
            'items' => $items,
            'warehouses' => $this->warehouseOptions(),
            'selected_item_id' => $selectedItemId ? (string) $selectedItemId : '',
            'selected_warehouse_id' => $selectedWarehouseId ? (string) $selectedWarehouseId : '',
            'summary' => $this->stockCardSummary($selectedItemId, $selectedWarehouseId),
        ]);
    }

    public function stockCardData(Request $request): JsonResponse
    {
        Gate::authorize('inventory.items_view');

        $itemId = $request->integer('item_id') ?: null;
        $warehouseId = $request->integer('warehouse_id') ?: null;
        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));

        $query = InventoryStockMovement::query()
            ->with(['item:id,code,name,unit,product_key', 'warehouse:id,code,name', 'performer:id,name'])
            ->when($itemId !== null, function (Builder $q) use ($itemId, $warehouseId): void {
                $item = InventoryItem::query()->find($itemId);
                if ($item === null) {
                    $q->whereRaw('1 = 0');

                    return;
                }
                if ($warehouseId !== null) {
                    $q->where('item_id', $item->id)->where('warehouse_id', $warehouseId);
                } else {
                    $itemIds = InventoryItem::query()->where('product_key', $item->product_key)->pluck('id');
                    $q->whereIn('item_id', $itemIds);
                }
            }, fn (Builder $q) => $q->whereRaw('1 = 0'))
            ->when($warehouseId !== null && $itemId !== null, fn (Builder $q) => $q->where('warehouse_id', $warehouseId))
            ->when($dateFrom !== '', fn (Builder $q) => $q->whereDate('moved_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn (Builder $q) => $q->whereDate('moved_at', '<=', $dateTo))
            ->orderByDesc('moved_at')
            ->orderByDesc('id');

        return $this->movementDataTable($query, [
            'summary' => $this->stockCardSummary($itemId, $warehouseId, $dateFrom, $dateTo),
        ]);
    }

    public function replenishmentIndex(): Response
    {
        Gate::authorize('inventory.items_view');

        $lowItems = InventoryItem::query()
            ->whereRaw('(quantity - reserved_quantity) <= reorder_level')
            ->get(['quantity', 'reserved_quantity', 'reorder_level', 'max_stock_level']);

        $suggestedTotal = $lowItems->sum(function (InventoryItem $item): float {
            $available = (float) $item->availableQuantity();
            $target = $item->max_stock_level !== null
                ? (float) $item->max_stock_level
                : max((float) $item->reorder_level * 2, 1);

            return max(0, round($target - $available, 2));
        });

        return Inertia::render('inventory/replenishment/index', [
            'summary' => [
                'items_to_replenish' => $lowItems->count(),
                'out_of_stock' => $lowItems->filter(fn (InventoryItem $i): bool => (float) $i->quantity <= 0)->count(),
                'suggested_units' => round($suggestedTotal, 2),
            ],
            'warehouses' => $this->warehouseOptions(),
        ]);
    }

    public function replenishmentData(Request $request): JsonResponse
    {
        Gate::authorize('inventory.items_view');

        $warehouseId = $request->integer('warehouse_id') ?: null;

        $query = InventoryItem::query()
            ->with(['warehouse:id,code,name', 'category:id,name'])
            ->whereRaw('(quantity - reserved_quantity) <= reorder_level')
            ->when($warehouseId !== null, fn (Builder $q) => $q->where('warehouse_id', $warehouseId))
            ->orderBy('quantity')
            ->orderBy('name');

        return DataTables::eloquent($query)
            ->editColumn('code', fn (InventoryItem $item): string => '<span class="font-mono text-xs font-semibold text-primary">'.e($item->code).'</span>')
            ->editColumn('name', fn (InventoryItem $item): string => '<span class="font-medium text-foreground">'.e($item->name).'</span>'
                .($item->category ? '<div class="text-[11px] text-muted-foreground">'.e($item->category->name).'</div>' : ''))
            ->addColumn('warehouse_name', fn (InventoryItem $item): string => '<span class="text-xs text-foreground">'.e($item->warehouse?->name ?? '—').'</span>')
            ->editColumn('quantity', fn (InventoryItem $item): string => '<span class="font-mono text-xs">'.e($this->fmtQty($item->quantity).' '.$item->unit).'</span>')
            ->editColumn('reserved_quantity', fn (InventoryItem $item): string => '<span class="font-mono text-xs text-muted-foreground">'.e($this->fmtQty($item->reserved_quantity)).'</span>')
            ->addColumn('available_quantity', fn (InventoryItem $item): string => '<span class="font-mono text-xs font-semibold text-rose-700">'.e($this->fmtQty($item->availableQuantity())).'</span>')
            ->editColumn('reorder_level', fn (InventoryItem $item): string => '<span class="font-mono text-xs">'.e($this->fmtQty($item->reorder_level)).'</span>')
            ->editColumn('max_stock_level', fn (InventoryItem $item): string => $item->max_stock_level !== null
                ? '<span class="font-mono text-xs">'.e($this->fmtQty($item->max_stock_level)).'</span>'
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->addColumn('suggested_qty', function (InventoryItem $item): string {
                $suggested = $this->suggestedQuantity($item);

                return '<span class="font-mono text-xs font-bold text-primary">'.e($this->fmtQty($suggested).' '.$item->unit).'</span>';
            })
            ->addColumn('status_badge', function (InventoryItem $item): string {
                $status = $item->stockStatus();

                return DataTableHtml::badge($status->label(), $status->badge());
            })
            ->addColumn('actions', function (InventoryItem $item): string {
                $suggested = max(1, (int) ceil($this->suggestedQuantity($item)));
                $href = route('procurement.requisitions.create', ['inventory_item_id' => $item->id, 'quantity' => $suggested]);

                return '<a data-inertia-link href="'.e($href).'" class="inline-flex items-center rounded-md bg-primary px-2.5 py-1 text-xs font-semibold text-primary-foreground hover:bg-primary/90">Create PR</a>';
            })
            ->rawColumns(['code', 'name', 'warehouse_name', 'quantity', 'reserved_quantity', 'available_quantity', 'reorder_level', 'max_stock_level', 'suggested_qty', 'status_badge', 'actions'])
            ->only(['code', 'name', 'warehouse_name', 'quantity', 'reserved_quantity', 'available_quantity', 'reorder_level', 'max_stock_level', 'suggested_qty', 'status_badge', 'actions'])
            ->toJson();
    }

    /**
     * @param  list<string>|null  $forcedTypes
     */
    private function filteredMovementsQuery(Request $request, ?array $forcedTypes = null): Builder
    {
        $warehouseId = $request->integer('warehouse_id') ?: null;
        $itemId = $request->integer('item_id') ?: null;
        $direction = trim((string) $request->query('direction', ''));
        $type = trim((string) $request->query('type', ''));
        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));

        return InventoryStockMovement::query()
            ->with(['item:id,code,name,unit', 'serial:id,asset_tag,serial_number', 'warehouse:id,code,name', 'performer:id,name'])
            ->when($forcedTypes !== null, fn (Builder $q) => $q->whereIn('type', $forcedTypes))
            ->when($warehouseId !== null, fn (Builder $q) => $q->where('warehouse_id', $warehouseId))
            ->when($itemId !== null, fn (Builder $q) => $q->where('item_id', $itemId))
            ->when($direction === 'in', fn (Builder $q) => $q->where('quantity', '>', 0))
            ->when($direction === 'out', fn (Builder $q) => $q->where('quantity', '<', 0))
            ->when($type !== '' && $type !== 'all', fn (Builder $q) => $q->where('type', $type))
            ->when($dateFrom !== '', fn (Builder $q) => $q->whereDate('moved_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn (Builder $q) => $q->whereDate('moved_at', '<=', $dateTo))
            ->orderByDesc('moved_at')
            ->orderByDesc('id');
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function movementDataTable(Builder $query, array $extra = []): JsonResponse
    {
        $table = DataTables::eloquent($query)
            ->editColumn('moved_at', fn (InventoryStockMovement $m): string => '<span class="font-mono text-xs text-muted-foreground">'.e($m->moved_at?->format('Y-m-d H:i') ?? '—').'</span>')
            ->editColumn('movement_no', fn (InventoryStockMovement $m): string => '<span class="font-mono text-xs font-semibold text-foreground">'.e($m->movement_no).'</span>')
            ->addColumn('item_label', function (InventoryStockMovement $m): string {
                if (! $m->item) {
                    return '—';
                }

                $url = route('inventory.stock-card.index', ['item_id' => $m->item->id, 'warehouse_id' => $m->warehouse_id]);

                return '<a data-inertia-link href="'.e($url).'" class="font-medium text-primary hover:underline">'.e($m->item->name).'</a>'
                    .'<div class="font-mono text-[11px] text-muted-foreground">'.e($m->item->code).'</div>'
                    .($m->serial !== null
                        ? '<div class="font-mono text-[11px] font-semibold text-foreground">Asset Tag: '.e($m->serial->asset_tag).'</div>'
                            .($m->serial->serial_number ? '<div class="font-mono text-[10px] text-muted-foreground">Serial: '.e($m->serial->serial_number).'</div>' : '')
                        : '');
            })
            ->addColumn('warehouse_name', fn (InventoryStockMovement $m): string => '<span class="text-xs text-foreground">'.e($m->warehouse?->name ?? '—').'</span>')
            ->addColumn('direction_badge', fn (InventoryStockMovement $m): string => (float) $m->quantity >= 0
                ? DataTableHtml::badge('IN', 'green')
                : DataTableHtml::badge('OUT', 'red'))
            ->addColumn('type_badge', fn (InventoryStockMovement $m): string => DataTableHtml::badge(
                $m->type->label(),
                $m->type->isInbound() ? 'green' : 'amber',
            ))
            ->addColumn('reason', fn (InventoryStockMovement $m): string => $m->reason
                ? '<span class="text-xs font-medium text-foreground">'.e($m->reason).'</span>'
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->editColumn('reference', fn (InventoryStockMovement $m): string => $m->reference
                ? '<span class="font-mono text-xs text-foreground">'.e($m->reference).'</span>'
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->addColumn('qty_in', fn (InventoryStockMovement $m): string => (float) $m->quantity > 0
                ? '<span class="font-mono text-xs font-semibold text-emerald-700">+'.e($this->fmtQty($m->quantity)).'</span>'
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->addColumn('qty_out', fn (InventoryStockMovement $m): string => (float) $m->quantity < 0
                ? '<span class="font-mono text-xs font-semibold text-rose-700">-'.e($this->fmtQty(abs((float) $m->quantity))).'</span>'
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->editColumn('balance_after', fn (InventoryStockMovement $m): string => '<span class="font-mono text-xs font-bold text-foreground">'.e($this->fmtQty($m->balance_after)).'</span>')
            ->addColumn('performer_name', fn (InventoryStockMovement $m): string => '<span class="text-xs text-foreground">'.e($m->performer?->name ?? 'System').'</span>')
            ->editColumn('notes', fn (InventoryStockMovement $m): string => $m->notes
                ? '<span class="text-xs text-muted-foreground">'.e($m->notes).'</span>'
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->rawColumns(['moved_at', 'movement_no', 'item_label', 'warehouse_name', 'direction_badge', 'type_badge', 'reason', 'reference', 'qty_in', 'qty_out', 'balance_after', 'performer_name', 'notes'])
            ->only(['moved_at', 'movement_no', 'item_label', 'warehouse_name', 'direction_badge', 'type_badge', 'reason', 'reference', 'qty_in', 'qty_out', 'balance_after', 'performer_name', 'notes']);

        if ($extra !== []) {
            $table->with($extra);
        }

        return $table->toJson();
    }

    /**
     * @return array{total_in: float, total_out: float, current_balance: float, reserved: float, available: float}
     */
    private function stockCardSummary(?int $itemId, ?int $warehouseId, string $dateFrom = '', string $dateTo = ''): array
    {
        if ($itemId === null) {
            return ['total_in' => 0, 'total_out' => 0, 'current_balance' => 0, 'reserved' => 0, 'available' => 0];
        }

        $item = InventoryItem::query()->find($itemId);
        if ($item === null) {
            return ['total_in' => 0, 'total_out' => 0, 'current_balance' => 0, 'reserved' => 0, 'available' => 0];
        }

        $matchingItems = $warehouseId !== null
            ? InventoryItem::query()->where('id', $item->id)->where('warehouse_id', $warehouseId)->get()
            : InventoryItem::query()->where('product_key', $item->product_key)->get();

        $ids = $matchingItems->pluck('id');

        $movQuery = InventoryStockMovement::query()
            ->whereIn('item_id', $ids)
            ->when($warehouseId !== null, fn (Builder $q) => $q->where('warehouse_id', $warehouseId))
            ->when($dateFrom !== '', fn (Builder $q) => $q->whereDate('moved_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn (Builder $q) => $q->whereDate('moved_at', '<=', $dateTo));

        $totalIn = round((float) (clone $movQuery)->where('quantity', '>', 0)->sum('quantity'), 2);
        $totalOut = round(abs((float) (clone $movQuery)->where('quantity', '<', 0)->sum('quantity')), 2);
        $balance = round((float) $matchingItems->sum('quantity'), 2);
        $reserved = round((float) $matchingItems->sum('reserved_quantity'), 2);

        return [
            'total_in' => $totalIn,
            'total_out' => $totalOut,
            'current_balance' => $balance,
            'reserved' => $reserved,
            'available' => round($balance - $reserved, 2),
        ];
    }

    private function suggestedQuantity(InventoryItem $item): float
    {
        $available = (float) $item->availableQuantity();
        $target = $item->max_stock_level !== null
            ? (float) $item->max_stock_level
            : max((float) $item->reorder_level * 2, 1);

        return max(0, round($target - $available, 2));
    }

    /**
     * @return list<array{id: int, code: string, name: string}>
     */
    private function warehouseOptions(): array
    {
        return InventoryWarehouse::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->map(fn (InventoryWarehouse $w): array => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name])
            ->all();
    }

    /**
     * Static reason lists now that reasons live on the movement itself.
     *
     * @return list<string>
     */
    private function reasonOptions(string $direction, array $fallback): array
    {
        $inbound = [
            'PO Receipt (GRN)',
            'Opening Balance',
            'Customer Return',
            'Transfer In',
            'Found / Recovered',
            'Positive Adjustment',
        ];

        $outbound = [
            'Issue to Department',
            'Damage / Write-off',
            'Return to Supplier',
            'Transfer Out',
            'Lost / Missing',
            'Negative Adjustment',
        ];

        return $direction === 'in' ? $inbound : $outbound;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function postedGrnOptions(): array
    {
        if (! Schema::hasTable('procurement_receipts')) {
            return [];
        }

        return ProcurementReceipt::query()
            ->whereNull('stocked_in_at')
            ->with([
                'order.vendor:id,name',
                'items.orderItem:id,inventory_item_id,description,unit_of_measure',
                'items.orderItem.inventoryItem:id,code,name,tracking_mode,unit',
                'items.serials:id,receipt_item_id,asset_tag,serial_number',
            ])
            ->orderByDesc('received_date')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(function (ProcurementReceipt $grn): array {
                $receivedItems = $grn->items
                    ->filter(fn ($line): bool => (float) $line->quantity_received > 0 && $line->orderItem?->inventoryItem !== null)
                    ->map(fn ($line): array => [
                        'inventory_item_id' => $line->orderItem->inventoryItem->id,
                        'item_code' => $line->orderItem->inventoryItem->code,
                        'item_name' => $line->orderItem->inventoryItem->name,
                        'tracking_mode' => $line->orderItem->inventoryItem->tracking_mode,
                        'description' => $line->orderItem->description,
                        'accepted_quantity' => (float) $line->quantity_received,
                        'unit' => $line->orderItem->unit_of_measure ?? $line->orderItem->inventoryItem->unit,
                        'asset_tags' => $line->serials->map(fn ($serial): array => [
                            'asset_tag' => $serial->asset_tag,
                            'serial_number' => $serial->serial_number,
                        ])->all(),
                    ])->values();

                $totalQty = round((float) $grn->items->sum('quantity_received'), 2);

                return [
                    'id' => $grn->id,
                    'receipt_number' => $grn->receipt_number,
                    'po_number' => $grn->order?->po_number ?? '—',
                    'vendor_name' => $grn->order?->vendor?->name ?? '—',
                    'label' => "{$grn->receipt_number} — {$grn->order?->po_number} ({$grn->order?->vendor?->name})",
                    'inventory_item_id' => $receivedItems->first()['inventory_item_id'] ?? null,
                    'quantity' => $totalQty,
                    'description' => $receivedItems->first()['description'] ?? '',
                    'items' => $receivedItems->all(),
                ];
            })
            ->filter(fn (array $grn): bool => $grn['items'] !== [])
            ->all();
    }

    private function validationRedirectOrJson(Request $request, string $field, string $message): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'errors' => [$field => [$message]]], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        return back()->withErrors([$field => $message])->withInput();
    }

    private function fmtQty(string|float|int $value): string
    {
        $formatted = number_format((float) $value, 4, '.', '');
        $trimmed = rtrim(rtrim($formatted, '0'), '.');

        return $trimmed === '' ? '0' : $trimmed;
    }
}
