<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\AssignSerialRequest;
use App\Http\Requests\Inventory\DisposeSerialRequest;
use App\Http\Requests\Inventory\ReturnSerialRequest;
use App\Models\InventoryItem;
use App\Models\InventorySerial;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Services\Inventory\SerialNumberService;
use App\Support\DataTableHtml;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Yajra\DataTables\Facades\DataTables;

class SerialNumberController extends Controller
{
    public function __construct(
        protected readonly SerialNumberService $serialNumberService
    ) {}

    /**
     * Display a paginated listing of tracked serial numbers.
     */
    public function index(Request $request): Response|JsonResponse
    {
        if ($request->wantsJson()) {
            $query = InventorySerial::query()
                ->with(['item:id,sku,name', 'warehouse:id,code,name', 'batch:id,batch_no', 'currentHolder'])
                ->latest('id');

            if ($request->filled('item_id')) {
                $query->where('item_id', $request->input('item_id'));
            }

            if ($request->filled('warehouse_id')) {
                $query->where('warehouse_id', $request->input('warehouse_id'));
            }

            if ($request->filled('status')) {
                $query->where('status', $request->input('status'));
            }

            if ($request->filled('search')) {
                $search = $request->input('search');
                $query->where('serial_no', 'like', "%{$search}%");
            }

            $serials = $query->paginate($request->integer('per_page', 25));

            return response()->json($serials);
        }

        return Inertia::render('inventory/serials/index', [
            'items' => InventoryItem::orderBy('name')->get(['id', 'sku', 'name']),
            'warehouses' => InventoryWarehouse::orderBy('name')->get(['id', 'code', 'name']),
            'can' => [
                'manage' => $request->user()?->can('inventory.serials_manage') ?? true,
            ],
        ]);
    }

    /**
     * Yajra DataTable endpoint for serial numbers.
     */
    public function data(Request $request): JsonResponse
    {
        $serials = InventorySerial::query()
            ->with(['item:id,sku,name', 'warehouse:id,code,name', 'currentHolder'])
            ->select('inventory_serials.*');

        if ($request->filled('item_id')) {
            $serials->where('item_id', $request->input('item_id'));
        }

        if ($request->filled('warehouse_id')) {
            $serials->where('warehouse_id', $request->input('warehouse_id'));
        }

        if ($request->filled('status')) {
            $serials->where('status', $request->input('status'));
        }

        return DataTables::eloquent($serials)
            ->filter(function ($query) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                if ($keyword) {
                    $query->where('serial_no', 'like', "%{$keyword}%");
                }
            }, true)
            ->addColumn('serial_info', function (InventorySerial $s) {
                return '<div class="min-w-0">'
                    .'<span class="font-semibold font-mono text-primary block">'.e($s->serial_no).'</span>'
                    .'<span class="text-xs text-muted-foreground">'.e($s->item?->name ?? '—').'</span>'
                    .'</div>';
            })
            ->addColumn('warehouse_name', fn (InventorySerial $s) => $s->warehouse?->name ?? '—')
            ->addColumn('holder_info', function (InventorySerial $s) {
                if (! $s->currentHolder) {
                    return '<span class="text-xs text-muted-foreground">In Warehouse</span>';
                }

                return '<div class="text-xs"><span class="font-semibold text-foreground">'.e($s->currentHolder->name ?? 'Assigned').'</span>'
                    .'<span class="text-[11px] text-muted-foreground block">('.class_basename($s->current_holder_type).')</span></div>';
            })
            ->addColumn('status_badge', function (InventorySerial $s) {
                $val = $s->status->value ?? (string) $s->status;
                $tone = match ($val) {
                    'in_stock' => 'emerald',
                    'assigned' => 'indigo',
                    'disposed' => 'rose',
                    default => 'slate',
                };

                return DataTableHtml::badge(ucfirst(str_replace('_', ' ', $val)), $tone);
            })
            ->addColumn('actions', function (InventorySerial $s) {
                $buttons = [];
                $statusVal = $s->status->value ?? (string) $s->status;
                $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="view" data-id="'.$s->id.'">View</button>';
                if ($statusVal === 'in_stock') {
                    $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-primary/40 text-primary hover:bg-primary/10" data-action="assign" data-id="'.$s->id.'" data-serial="'.e($s->serial_no).'">Assign</button>';
                } elseif ($statusVal === 'assigned') {
                    $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="return" data-id="'.$s->id.'" data-serial="'.e($s->serial_no).'">Return</button>';
                }
                if ($statusVal !== 'disposed') {
                    $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-destructive/40 text-destructive hover:bg-destructive/10" data-action="dispose" data-id="'.$s->id.'" data-serial="'.e($s->serial_no).'">Dispose</button>';
                }

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['serial_info', 'holder_info', 'status_badge', 'actions'])
            ->make(true);
    }

    /**
     * Display the specified serial number unit.
     */
    public function show(InventorySerial $serial): JsonResponse
    {
        $serial->load([
            'item.category',
            'item.unit',
            'warehouse',
            'batch',
            'currentHolder',
            'movements',
        ]);

        return response()->json(['serial' => $serial]);
    }

    /**
     * Assign a serial unit to a holder (employee, user, project, ticket).
     */
    public function assign(InventorySerial $serial, AssignSerialRequest $request): JsonResponse
    {
        $user = $request->user() ?? (app()->environment('local', 'testing') ? User::first() : null);
        $validated = $request->validated();

        $holderType = $validated['holder_type'];
        $holderClass = Relation::getMorphedModel($holderType) ?? $holderType;

        if (! class_exists($holderClass)) {
            return response()->json(['message' => "Holder class [{$holderType}] does not exist."], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $holder = $holderClass::findOrFail($validated['holder_id']);

        $updatedSerial = $this->serialNumberService->assignTo(
            serial: $serial,
            holder: $holder,
            performer: $user
        );

        return response()->json([
            'message' => "Serial [{$serial->serial_no}] assigned successfully.",
            'serial' => $updatedSerial->load(['item', 'currentHolder']),
        ]);
    }

    /**
     * Return an assigned serial unit back into warehouse stock.
     */
    public function returnToStock(InventorySerial $serial, ReturnSerialRequest $request): JsonResponse
    {
        $user = $request->user() ?? (app()->environment('local', 'testing') ? User::first() : null);

        $updatedSerial = $this->serialNumberService->returnToStock(
            serial: $serial,
            warehouseId: $request->validated('warehouse_id'),
            performer: $user
        );

        return response()->json([
            'message' => "Serial [{$serial->serial_no}] returned to warehouse stock successfully.",
            'serial' => $updatedSerial->load(['item', 'warehouse']),
        ]);
    }

    /**
     * Dispose of or write off a serial unit.
     */
    public function dispose(InventorySerial $serial, DisposeSerialRequest $request): JsonResponse
    {
        $user = $request->user() ?? (app()->environment('local', 'testing') ? User::first() : null);

        $updatedSerial = $this->serialNumberService->markDisposed(
            serial: $serial,
            reason: $request->validated('reason'),
            performer: $user
        );

        return response()->json([
            'message' => "Serial [{$serial->serial_no}] marked as disposed.",
            'serial' => $updatedSerial->load(['item']),
        ]);
    }
}
