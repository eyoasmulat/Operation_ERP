<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\InventoryReservation;
use App\Models\InventoryWarehouse;
use App\Services\IdSequenceService;
use App\Services\Inventory\Exceptions\InsufficientStockException;
use App\Services\Inventory\StockMovementService;
use App\Support\DataTableHtml;
use App\Support\InventoryCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Yajra\DataTables\Facades\DataTables;

class InventoryReservationController extends Controller
{
    public function __construct(
        private readonly StockMovementService $stockMovementService,
        private readonly IdSequenceService $idSequenceService,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorizeView();

        return Inertia::render('inventory/reservations/index', [
            'summary' => [
                'active_count' => InventoryReservation::query()->where('status', 'reserved')->count(),
                'reserved_units' => round((float) InventoryReservation::query()->where('status', 'reserved')->sum('quantity'), 2),
                'released_count' => InventoryReservation::query()->where('status', 'released')->count(),
            ],
            'warehouses' => InventoryWarehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name'])->all(),
            'can' => [
                'manage' => $this->canManage($request),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $this->authorizeView();

        $status = trim((string) $request->query('status', ''));
        $warehouseId = $request->integer('warehouse_id') ?: null;

        $query = InventoryReservation::query()
            ->with(['item:id,code,name,unit', 'warehouse:id,code,name', 'reserver:id,name'])
            ->when($status !== '' && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->orderByDesc('reserved_at')
            ->orderByDesc('id');

        $canManage = $this->canManage($request);

        return DataTables::eloquent($query)
            ->editColumn('reservation_no', fn (InventoryReservation $r): string => '<span class="font-mono text-xs font-semibold text-foreground">'.e($r->reservation_no).'</span>')
            ->editColumn('reserved_at', fn (InventoryReservation $r): string => '<span class="font-mono text-xs text-muted-foreground">'.e($r->reserved_at?->format('Y-m-d') ?? '—').'</span>')
            ->addColumn('item_label', fn (InventoryReservation $r): string => $r->item
                ? '<span class="font-medium text-foreground">'.e($r->item->name).'</span><div class="font-mono text-[11px] text-muted-foreground">'.e($r->item->code).'</div>'
                : '—')
            ->addColumn('warehouse_name', fn (InventoryReservation $r): string => '<span class="text-xs text-foreground">'.e($r->warehouse?->name ?? '—').'</span>')
            ->editColumn('quantity', fn (InventoryReservation $r): string => '<span class="font-mono text-xs font-semibold">'.e($this->fmtQty($r->quantity).' '.($r->item?->unit ?? '')).'</span>')
            ->editColumn('demand_reference', fn (InventoryReservation $r): string => '<span class="text-xs text-foreground">'.e($r->demand_reference).'</span>'
                .($r->notes ? '<div class="text-[11px] text-muted-foreground">'.e($r->notes).'</div>' : ''))
            ->editColumn('status', fn (InventoryReservation $r): string => DataTableHtml::badge(
                ucfirst($r->status),
                $r->status === 'reserved' ? 'amber' : 'green',
            ))
            ->addColumn('actions', function (InventoryReservation $r) use ($canManage): string {
                if (! $canManage || $r->status !== 'reserved') {
                    return '—';
                }

                // Release icon (Unlock) - using data-action and data-id pattern for consistency
                return '<button type="button" data-action="release" data-release-id="'.$r->id.'" title="Release reservation" class="inline-flex items-center justify-center rounded p-1.5 text-destructive hover:bg-destructive/10"><svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 9.9-1"/></svg></button>';
            })
            ->rawColumns(['reservation_no', 'reserved_at', 'item_label', 'warehouse_name', 'quantity', 'demand_reference', 'status', 'actions'])
            ->only(['reservation_no', 'reserved_at', 'item_label', 'warehouse_name', 'quantity', 'demand_reference', 'status', 'actions'])
            ->toJson();
    }

    public function create(Request $request): Response
    {
        abort_unless($this->canManage($request), HttpResponse::HTTP_FORBIDDEN);

        return Inertia::render('inventory/reservations/create', [
            'items' => InventoryCatalog::options(),
            'warehouses' => InventoryWarehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name'])->all(),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        abort_unless($this->canManage($request), HttpResponse::HTTP_FORBIDDEN);

        $validated = $request->validate([
            'item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'warehouse_id' => ['required', 'integer', 'exists:inventory_warehouses,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'demand_reference' => ['required', 'string', 'max:150'],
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
            $msg = 'This item does not exist in the selected warehouse.';
            if ($request->wantsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $msg, 'errors' => ['warehouse_id' => [$msg]]], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
            }

            return back()->withErrors(['warehouse_id' => $msg])->withInput();
        }

        try {
            $reservation = DB::transaction(function () use ($target, $validated, $request): InventoryReservation {
                $this->stockMovementService->reserve($target, $validated['quantity']);

                return InventoryReservation::create([
                    'reservation_no' => $this->idSequenceService->next('inventory_reservation'),
                    'item_id' => $target->id,
                    'warehouse_id' => $target->warehouse_id,
                    'quantity' => $validated['quantity'],
                    'demand_reference' => trim((string) $validated['demand_reference']),
                    'notes' => isset($validated['notes']) ? trim((string) $validated['notes']) ?: null : null,
                    'status' => 'reserved',
                    'reserved_by' => $request->user()?->getKey(),
                    'reserved_at' => now(),
                ]);
            });
        } catch (InsufficientStockException $exception) {
            if ($request->wantsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $exception->getMessage(), 'errors' => ['quantity' => [$exception->getMessage()]]], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
            }

            return back()->withErrors(['quantity' => $exception->getMessage()])->withInput();
        }

        $message = "Reservation [{$reservation->reservation_no}] created.";

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'reservation' => $reservation], HttpResponse::HTTP_CREATED);
        }

        return redirect()->route('inventory.reservations.index')->with('success', $message);
    }

    public function release(Request $request, InventoryReservation $reservation): JsonResponse|RedirectResponse
    {
        abort_unless($this->canManage($request), HttpResponse::HTTP_FORBIDDEN);

        if ($reservation->status !== 'reserved') {
            $msg = 'Only active reservations can be released.';
            if ($request->wantsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $msg], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
            }

            return back()->withErrors(['reservation' => $msg]);
        }

        DB::transaction(function () use ($reservation, $request): void {
            $locked = InventoryReservation::query()->lockForUpdate()->findOrFail($reservation->id);
            if ($locked->status !== 'reserved') {
                return;
            }

            $item = InventoryItem::query()->findOrFail($locked->item_id);
            $this->stockMovementService->release($item, $locked->quantity);

            $locked->update([
                'status' => 'released',
                'released_by' => $request->user()?->getKey(),
                'released_at' => now(),
            ]);
        });

        $message = "Reservation [{$reservation->reservation_no}] released.";

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message]);
        }

        return redirect()->route('inventory.reservations.index')->with('success', $message);
    }

    private function authorizeView(): void
    {
        abort_unless(
            Gate::any(['inventory.items_view', 'inventory.requests_view']),
            HttpResponse::HTTP_FORBIDDEN,
        );
    }

    private function canManage(Request $request): bool
    {
        $user = $request->user();

        return $user !== null && ($user->can('inventory.items_edit') || $user->can('inventory.requests_approve'));
    }

    private function fmtQty(string|float|int $value): string
    {
        $formatted = number_format((float) $value, 4, '.', '');
        $trimmed = rtrim(rtrim($formatted, '0'), '.');

        return $trimmed === '' ? '0' : $trimmed;
    }
}
