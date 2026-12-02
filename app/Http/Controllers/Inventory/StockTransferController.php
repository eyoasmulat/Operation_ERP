<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\TransferStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\DispatchStockTransferRequest;
use App\Http\Requests\Inventory\ReceiveStockTransferRequest;
use App\Http\Requests\Inventory\StoreStockTransferRequest;
use App\Models\InventoryItem;
use App\Models\InventoryTransfer;
use App\Models\InventoryWarehouse;
use App\Services\Inventory\Exceptions\InsufficientStockException;
use App\Services\Inventory\TransferService;
use App\Support\DataTableHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Yajra\DataTables\Facades\DataTables;

class StockTransferController extends Controller
{
    public function __construct(
        protected readonly TransferService $transferService
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('inventory.transfers_view');

        $base = $this->query($request);

        // Calculate statistics separately to avoid mixing COUNT with SUM
        $total = (clone $base)->count();
        $draft = (clone $base)->where('status', 'draft')->count();
        $inTransit = (clone $base)->where('status', 'in_transit')->count();
        $received = (clone $base)->where('status', 'received')->count();

        $payload = [
            'warehouses' => $this->warehouseOptions(),
            'items' => $this->itemOptions(),
        ];

        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return Inertia::render('inventory/transfers/index', $payload + [
            'stats' => [
                ['label' => 'Total transfers', 'value' => $total],
                ['label' => 'Draft', 'value' => $draft],
                ['label' => 'In transit', 'value' => $inTransit],
                ['label' => 'Received', 'value' => $received],
            ],
            'can' => [
                'create' => $request->user()?->can('inventory.transfers_create') ?? false,
                'dispatch' => $request->user()?->can('inventory.transfers_dispatch') ?? false,
                'receive' => $request->user()?->can('inventory.transfers_receive') ?? false,
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize('inventory.transfers_view');

        $canDispatch = $request->user()?->can('inventory.transfers_dispatch') ?? false;
        $canReceive = $request->user()?->can('inventory.transfers_receive') ?? false;

        $query = InventoryTransfer::query()
            ->with(['fromWarehouse:id,code,name', 'toWarehouse:id,code,name', 'item:id,code,name,unit'])
            ->latest('id');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('from_warehouse_id')) {
            $query->where('from_warehouse_id', $request->integer('from_warehouse_id'));
        }

        if ($request->filled('to_warehouse_id')) {
            $query->where('to_warehouse_id', $request->integer('to_warehouse_id'));
        }

        return DataTables::eloquent($query)
            ->editColumn('transfer_no', fn (InventoryTransfer $t): string => '<span class="font-mono text-xs font-bold text-foreground">'.e($t->transfer_no).'</span>')
            ->addColumn('route_cell', fn (InventoryTransfer $t): string => '<div class="flex items-center gap-1.5">'
                .'<span class="text-[12.5px] font-semibold text-foreground">'.e($t->fromWarehouse?->name ?? '—').'</span>'
                .'<span class="text-muted-foreground/50">→</span>'
                .'<span class="text-[12.5px] font-semibold text-foreground">'.e($t->toWarehouse?->name ?? '—').'</span>'
                .'</div>')
            ->addColumn('item_label', fn (InventoryTransfer $t): string => '<span class="font-semibold text-foreground">'.e($t->item?->name ?? '—').'</span>'
                .'<div class="font-mono text-[11px] text-muted-foreground">'.e($t->item?->code ?? '').'</div>')
            ->editColumn('quantity', fn (InventoryTransfer $t): string => '<span class="font-mono text-[13px] font-bold text-foreground">'.e($this->fmtQty($t->quantity)).'</span>'
                .'<span class="ml-1 text-[11px] text-muted-foreground">'.e($t->item?->unit ?? '').'</span>'
                .($t->status === TransferStatus::Received && $t->quantity_received !== null
                    ? '<div class="text-[11px] text-emerald-700">Received '.e($this->fmtQty($t->quantity_received)).'</div>'
                    : ''))
            ->editColumn('transfer_date', fn (InventoryTransfer $t): string => '<span class="font-mono text-xs text-muted-foreground">'.e($t->transfer_date?->toDateString() ?? '—').'</span>')
            ->addColumn('status_badge', fn (InventoryTransfer $t): string => DataTableHtml::badge(
                $t->status->label(),
                match ($t->status) {
                    TransferStatus::Draft => 'slate',
                    TransferStatus::InTransit => 'amber',
                    TransferStatus::Received => 'green',
                    TransferStatus::Cancelled => 'red',
                },
            ))
            ->addColumn('actions', function (InventoryTransfer $t) use ($canDispatch, $canReceive): string {
                $btns = '';

                if ($t->status === TransferStatus::Draft && $canDispatch) {
                    $btns .= '<button type="button" data-action="dispatch" data-id="'.$t->id.'" class="rounded border border-primary/30 px-2 py-1 text-xs font-medium text-primary hover:bg-primary/10">Dispatch</button>';
                }
                if ($t->status === TransferStatus::InTransit && $canReceive) {
                    $btns .= '<button type="button" data-action="receive" data-id="'.$t->id.'" class="rounded border border-green-600/30 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-50">Receive</button>';
                }

                return '<div class="flex flex-wrap justify-end gap-1.5">'.$btns.'</div>';
            })
            ->rawColumns(['transfer_no', 'route_cell', 'item_label', 'quantity', 'transfer_date', 'status_badge', 'actions'])
            ->only(['transfer_no', 'route_cell', 'item_label', 'quantity', 'transfer_date', 'status_badge', 'actions'])
            ->toJson();
    }

    public function store(StoreStockTransferRequest $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, HttpResponse::HTTP_FORBIDDEN);

        $validated = $request->validated();

        try {
            $transfer = $this->transferService->create($user, [
                'to_warehouse_id' => (int) $validated['to_warehouse_id'],
                'item_id' => (int) $validated['item_id'],
                'quantity' => $validated['quantity'],
                'transfer_date' => $validated['transfer_date'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);
        } catch (InvalidArgumentException|InsufficientStockException $exception) {
            return $this->validationFailure($exception);
        }

        return response()->json([
            'message' => "Transfer [{$transfer->transfer_no}] created successfully.",
            'transfer' => $this->serializeTransfer($transfer->load(['fromWarehouse', 'toWarehouse', 'item'])),
        ], HttpResponse::HTTP_CREATED);
    }

    public function show(InventoryTransfer $transfer): JsonResponse
    {
        Gate::authorize('inventory.transfers_view');

        return response()->json([
            'transfer' => $this->serializeTransfer($transfer->load([
                'fromWarehouse:id,code,name',
                'toWarehouse:id,code,name',
                'item:id,code,name,unit',
                'destinationItem:id,code,name,unit',
                'dispatcher:id,name',
                'receiver:id,name',
            ])),
        ]);
    }

    public function dispatch(InventoryTransfer $transfer, DispatchStockTransferRequest $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, HttpResponse::HTTP_FORBIDDEN);

        try {
            $transfer = $this->transferService->dispatch($transfer, $user);
        } catch (InvalidArgumentException|InsufficientStockException $exception) {
            return $this->validationFailure($exception);
        }

        return response()->json([
            'message' => "Transfer [{$transfer->transfer_no}] dispatched.",
            'transfer' => $this->serializeTransfer($transfer->load(['fromWarehouse', 'toWarehouse', 'item'])),
        ]);
    }

    public function receive(InventoryTransfer $transfer, ReceiveStockTransferRequest $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, HttpResponse::HTTP_FORBIDDEN);

        $validated = $request->validated();

        try {
            $transfer = $this->transferService->receive(
                $transfer,
                $user,
                $validated['quantity_received'] ?? null
            );
        } catch (InvalidArgumentException|InsufficientStockException $exception) {
            return $this->validationFailure($exception);
        }

        return response()->json([
            'message' => "Transfer [{$transfer->transfer_no}] received.",
            'transfer' => $this->serializeTransfer($transfer->load(['fromWarehouse', 'toWarehouse', 'item', 'destinationItem'])),
        ]);
    }

    private function query(Request $request): Builder
    {
        $query = InventoryTransfer::query()
            ->with([
                'fromWarehouse:id,code,name',
                'toWarehouse:id,code,name',
                'item:id,code,name,unit',
                'dispatcher:id,name',
                'receiver:id,name',
            ])
            ->latest('id');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('from_warehouse_id')) {
            $query->where('from_warehouse_id', $request->integer('from_warehouse_id'));
        }

        if ($request->filled('to_warehouse_id')) {
            $query->where('to_warehouse_id', $request->integer('to_warehouse_id'));
        }

        return $query;
    }

    /** @return Collection<int, InventoryWarehouse> */
    private function warehouseOptions(): Collection
    {
        return InventoryWarehouse::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }

    /** @return Collection<int, InventoryItem> */
    private function itemOptions(): Collection
    {
        return InventoryItem::query()
            ->with('category:id,name,code,track_individually')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'category_id', 'warehouse_id', 'quantity', 'unit']);
    }

    /** @return array<string, mixed> */
    private function serializeTransfer(InventoryTransfer $transfer): array
    {
        $status = $transfer->status;

        return [
            'id' => $transfer->id,
            'transfer_no' => $transfer->transfer_no,
            'created_at' => $transfer->created_at?->toDateString(),
            'from_warehouse' => $transfer->fromWarehouse?->name ?? '-',
            'to_warehouse' => $transfer->toWarehouse?->name ?? '-',
            'item' => $transfer->item?->name ?? '-',
            'item_code' => $transfer->item?->code ?? '',
            'quantity' => $transfer->quantity,
            'quantity_received' => $transfer->quantity_received,
            'unit' => $transfer->item?->unit ?? '',
            'transfer_date' => $transfer->transfer_date?->toDateString(),
            'status' => $status->value,
            'status_label' => $status->label(),
            'status_badge' => $status->badge(),
            'action' => match ($status) {
                TransferStatus::Draft => 'dispatch',
                TransferStatus::InTransit => 'receive',
                default => null,
            },
            'notes' => $transfer->notes,
        ];
    }

    private function validationFailure(InvalidArgumentException|InsufficientStockException $exception): JsonResponse
    {
        return response()->json(['message' => $exception->getMessage()], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function fmtQty(string|int|float|null $quantity): string
    {
        $value = (float) $quantity;

        return $value === (int) $value ? (string) (int) $value : (string) round($value, 4);
    }
}
