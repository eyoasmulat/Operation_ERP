<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\DocumentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\DispatchStockTransferRequest;
use App\Http\Requests\Inventory\ReceiveStockTransferRequest;
use App\Http\Requests\Inventory\StoreStockTransferRequest;
use App\Models\InventoryItem;
use App\Models\InventoryLocation;
use App\Models\InventoryTransfer;
use App\Models\InventoryTransferLine;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Services\IdSequenceService;
use App\Services\Inventory\StockMovementService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Yajra\DataTables\Facades\DataTables;

class StockTransferController extends Controller
{
    public function __construct(
        protected readonly StockMovementService $stockMovementService,
        protected readonly IdSequenceService $idSequenceService
    ) {}

    /**
     * Display a paginated listing of inter-warehouse transfers.
     */
    public function index(Request $request): Response|JsonResponse
    {
        if ($request->wantsJson()) {
            $query = InventoryTransfer::query()
                ->with([
                    'fromWarehouse:id,code,name',
                    'toWarehouse:id,code,name',
                    'dispatcher:id,name',
                    'receiver:id,name',
                ])
                ->withCount('lines')
                ->latest('id');

            if ($request->filled('from_warehouse_id')) {
                $query->where('from_warehouse_id', $request->input('from_warehouse_id'));
            }

            if ($request->filled('to_warehouse_id')) {
                $query->where('to_warehouse_id', $request->input('to_warehouse_id'));
            }

            if ($request->filled('status')) {
                $query->where('status', $request->input('status'));
            }

            $transfers = $query->paginate($request->integer('per_page', 25));

            return response()->json($transfers);
        }

        return Inertia::render('inventory/transfers/index', [
            'warehouses' => InventoryWarehouse::orderBy('name')->get(['id', 'code', 'name']),
            'items' => InventoryItem::orderBy('name')->get(['id', 'sku', 'name']),
            'can' => [
                'create' => $request->user()?->can('inventory.transfers_create') ?? true,
                'dispatch' => $request->user()?->can('inventory.transfers_dispatch') ?? true,
                'receive' => $request->user()?->can('inventory.transfers_receive') ?? true,
            ],
        ]);
    }

    /**
     * Yajra DataTable endpoint for inter-warehouse transfers.
     */
    public function data(Request $request): JsonResponse
    {
        $transfers = InventoryTransfer::query()
            ->with([
                'fromWarehouse:id,code,name',
                'toWarehouse:id,code,name',
                'dispatcher:id,name',
                'receiver:id,name',
            ])
            ->withCount('lines')
            ->select('inventory_transfers.*');

        return DataTables::eloquent($transfers)
            ->filter(function ($query) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                if ($keyword) {
                    $query->where('transfer_no', 'like', "%{$keyword}%");
                }
            }, true)
            ->addColumn('transfer_no_col', fn (InventoryTransfer $t) => '<span class="font-semibold text-primary font-mono">'.e($t->transfer_no).'</span>')
            ->addColumn('from_warehouse_name', fn (InventoryTransfer $t) => $t->fromWarehouse?->name ?? '—')
            ->addColumn('to_warehouse_name', fn (InventoryTransfer $t) => $t->toWarehouse?->name ?? '—')
            ->addColumn('lines_badge', fn (InventoryTransfer $t) => '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-muted text-muted-foreground">'.$t->lines_count.' items</span>')
            ->addColumn('status_badge', function (InventoryTransfer $t) {
                $val = $t->status->value ?? (string) $t->status;
                $tone = match ($val) {
                    'received' => 'emerald',
                    'in_transit' => 'indigo',
                    'cancelled' => 'rose',
                    default => 'slate',
                };

                return DataTableHtml::badge(ucfirst(str_replace('_', ' ', $val)), $tone);
            })
            ->addColumn('actions', function (InventoryTransfer $t) {
                $statusVal = is_object($t->status) ? $t->status->value : $t->status;
                $buttons = [];
                $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="view" data-id="'.$t->id.'">View</button>';
                if ($statusVal === 'draft') {
                    $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-primary/40 text-primary hover:bg-primary/10" data-action="dispatch" data-id="'.$t->id.'">Dispatch</button>';
                } elseif ($statusVal === 'in_transit') {
                    $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-emerald-500/40 text-emerald-700 dark:text-emerald-400 hover:bg-emerald-500/10" data-action="receive" data-id="'.$t->id.'">Receive</button>';
                }

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['transfer_no_col', 'lines_badge', 'status_badge', 'actions'])
            ->make(true);
    }

    /**
     * Store a newly created draft inter-warehouse transfer with line items.
     */
    public function store(StoreStockTransferRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $transfer = DB::transaction(function () use ($validated) {
            $transferNo = $this->generateTransferNumber();

            $newTransfer = InventoryTransfer::create([
                'transfer_no' => $transferNo,
                'from_warehouse_id' => $validated['from_warehouse_id'],
                'to_warehouse_id' => $validated['to_warehouse_id'],
                'status' => DocumentStatus::Draft,
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($validated['lines'] as $lineData) {
                InventoryTransferLine::create([
                    'transfer_id' => $newTransfer->id,
                    'item_id' => $lineData['item_id'],
                    'quantity_sent' => $lineData['quantity_sent'],
                    'quantity_received' => '0.0000',
                    'unit_cost' => '0.0000',
                    'batch_id' => $lineData['batch_id'] ?? null,
                    'notes' => $lineData['notes'] ?? null,
                ]);
            }

            return $newTransfer->load(['lines.item', 'fromWarehouse', 'toWarehouse']);
        });

        return response()->json([
            'message' => 'Inter-warehouse transfer created successfully as draft.',
            'transfer' => $transfer,
        ], HttpResponse::HTTP_CREATED);
    }

    /**
     * Display the specified inter-warehouse transfer.
     */
    public function show(InventoryTransfer $transfer): JsonResponse
    {
        $transfer->load([
            'fromWarehouse',
            'toWarehouse',
            'dispatcher:id,name,email',
            'receiver:id,name,email',
            'lines.item.category',
            'lines.item.unit',
            'lines.batch',
            'movements',
        ]);

        return response()->json(['transfer' => $transfer]);
    }

    /**
     * Dispatch the transfer: deducts stock from source warehouse and sets status to In-Transit.
     */
    public function dispatch(InventoryTransfer $transfer, DispatchStockTransferRequest $request): JsonResponse
    {
        if (! $transfer->isDraft()) {
            return response()->json([
                'message' => 'Only draft transfers can be dispatched.',
            ], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user = $request->user() ?? (app()->environment('local', 'testing') ? User::first() : null);

        $dispatchedTransfer = DB::transaction(function () use ($transfer, $user, $request) {
            $transfer->load(['lines.item', 'fromWarehouse']);

            foreach ($transfer->lines as $line) {
                // Record TransferOut movement from source warehouse
                $movement = $this->stockMovementService->recordTransferOut(
                    item: $line->item,
                    sourceWarehouse: $transfer->fromWarehouse,
                    quantity: $line->quantity_sent,
                    performer: $user,
                    batch: $line->batch,
                    reference: $transfer,
                    reason: "Inter-warehouse transfer {$transfer->transfer_no} dispatch",
                    movedAt: now()
                );

                // Preserve unit cost for the receiving warehouse
                $line->update([
                    'unit_cost' => $movement->unit_cost,
                ]);
            }

            $transfer->update([
                'status' => DocumentStatus::InTransit,
                'dispatched_by' => $user->id,
                'dispatched_at' => now(),
                'notes' => $request->input('notes') ?? $transfer->notes,
            ]);

            return $transfer->fresh(['lines.item', 'fromWarehouse', 'toWarehouse', 'dispatcher', 'movements']);
        });

        return response()->json([
            'message' => 'Stock transfer dispatched and marked as in-transit.',
            'transfer' => $dispatchedTransfer,
        ]);
    }

    /**
     * Receive the transfer at the destination warehouse: increments stock and marks status Received.
     */
    public function receive(InventoryTransfer $transfer, ReceiveStockTransferRequest $request): JsonResponse
    {
        if (! $transfer->isInTransit()) {
            return response()->json([
                'message' => 'Only in-transit transfers can be received.',
            ], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user = $request->user() ?? (app()->environment('local', 'testing') ? User::first() : null);
        $validated = $request->validated();

        $receivedTransfer = DB::transaction(function () use ($transfer, $user, $validated) {
            $transfer->load(['lines.item', 'toWarehouse']);

            $lineInputs = collect($validated['lines'] ?? [])->keyBy('line_id');

            foreach ($transfer->lines as $line) {
                $qtyToReceive = isset($lineInputs[$line->id])
                    ? (string) $lineInputs[$line->id]['quantity_received']
                    : (string) $line->quantity_sent;

                $locationId = $lineInputs[$line->id]['location_id'] ?? null;
                $location = $locationId ? InventoryLocation::find($locationId) : null;

                // Record TransferIn movement at destination warehouse
                $this->stockMovementService->recordTransferIn(
                    item: $line->item,
                    destWarehouse: $transfer->toWarehouse,
                    quantity: $qtyToReceive,
                    unitCost: $line->unit_cost ?? '0.0000',
                    performer: $user,
                    location: $location,
                    batch: $line->batch,
                    reference: $transfer,
                    reason: "Inter-warehouse transfer {$transfer->transfer_no} arrival",
                    movedAt: now()
                );

                $line->update([
                    'quantity_received' => $qtyToReceive,
                ]);
            }

            $transfer->update([
                'status' => DocumentStatus::Received,
                'received_by' => $user->id,
                'received_at' => now(),
            ]);

            return $transfer->fresh(['lines.item', 'toWarehouse', 'receiver', 'movements']);
        });

        return response()->json([
            'message' => 'Stock transfer received successfully at destination warehouse.',
            'transfer' => $receivedTransfer,
        ]);
    }

    protected function generateTransferNumber(): string
    {
        try {
            return $this->idSequenceService->next('inventory_transfer');
        } catch (\Throwable) {
            return 'TRF-'.now()->format('Y').'-'.str_pad((string) mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
        }
    }
}
