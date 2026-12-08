<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\ItemStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\ReturnAssignmentRequest;
use App\Http\Requests\Inventory\StoreAssignmentRequest;
use App\Models\EmployeeProfile;
use App\Models\InventoryAssignment;
use App\Models\InventoryItem;
use App\Models\InventoryWarehouse;
use App\Services\Inventory\AssignmentService;
use App\Support\DataTableHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Yajra\DataTables\Facades\DataTables;

class AssignmentController extends Controller
{
    public function __construct(
        protected readonly AssignmentService $assignmentService
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('inventory.assignments_view');

        $base = InventoryAssignment::query();
        $counts = (clone $base)->selectRaw('
            SUM(CASE WHEN returned_at IS NULL THEN 1 ELSE 0 END) as active,
            SUM(CASE WHEN returned_at IS NULL AND expected_return_at IS NOT NULL AND expected_return_at < NOW() THEN 1 ELSE 0 END) as overdue,
            SUM(CASE WHEN returned_at IS NOT NULL THEN 1 ELSE 0 END) as returned
        ')->first();

        $payload = [];

        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return Inertia::render('inventory/assignments/index', $payload + [
            'stats' => [
                ['label' => 'Active', 'value' => (int) ($counts->active ?? 0)],
                ['label' => 'Overdue', 'value' => (int) ($counts->overdue ?? 0)],
                ['label' => 'Returned', 'value' => (int) ($counts->returned ?? 0)],
            ],
            'can' => [
                'manage' => $request->user()?->can('inventory.assignments_manage') ?? false,
            ],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('inventory.assignments_manage');

        return Inertia::render('inventory/assignments/create', [
            'employees' => $this->employees(),
            'warehouses' => $this->warehouseOptions(),
            'available_items' => $this->serializeAvailableItems($this->availableItemsQuery()->get()),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize('inventory.assignments_view');

        $canManage = $request->user()?->can('inventory.assignments_manage') ?? false;

        $query = InventoryAssignment::query()
            ->with([
                'serial:id,asset_tag,serial_number',
                'item:id,code,name,category_id,warehouse_id,tracking_mode,unit',
                'item.category:id,name',
                'item.warehouse:id,code,name',
                'employee:id,full_name',
            ])
            ->latest('assigned_at');

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->integer('employee_id'));
        }

        match ($request->string('status')->toString()) {
            'active' => $query->whereNull('returned_at'),
            'overdue' => $query->whereNull('returned_at')
                ->whereNotNull('expected_return_at')
                ->where('expected_return_at', '<', now()),
            'returned' => $query->whereNotNull('returned_at'),
            default => null,
        };

        return DataTables::eloquent($query)
            ->addColumn('item_cell', fn (InventoryAssignment $a): string => '<span class="font-mono text-xs font-bold text-foreground">'.e($a->item?->code ?? '—').'</span>')
            ->addColumn('item_label', fn (InventoryAssignment $a): string => '<span class="font-semibold text-foreground">'.e($a->item?->name ?? '—').'</span>'
                .'<div class="text-[11px] text-muted-foreground">'.e($a->item?->category?->name ?? '—').' · '.e($a->item?->warehouse?->name ?? '—').'</div>'
                .($a->item?->isQuantityBased() ? '<div class="font-mono text-[11px] text-muted-foreground">'.e((string) $a->quantity_assigned).' '.e($a->item->unit).'</div>' : '')
                .($a->serial ? '<div class="font-mono text-[11px] text-muted-foreground">'.e($a->serial->asset_tag).($a->serial->serial_number ? ' · '.e($a->serial->serial_number) : '').'</div>' : ''))
            ->addColumn('employee_label', fn (InventoryAssignment $a): string => '<div class="flex items-center gap-2">'
                .'<span class="grid size-6 shrink-0 place-items-center rounded-full bg-[#E8F1FF] text-[10px] font-bold text-[#003F94]">'.e(strtoupper(mb_substr($a->employee?->full_name ?? '?', 0, 1))).'</span>'
                .'<span class="text-[13px] font-medium text-foreground">'.e($a->employee?->full_name ?? '—').'</span>'
                .'</div>')
            ->addColumn('assigned_cell', fn (InventoryAssignment $a): string => '<span class="font-mono text-xs text-muted-foreground">'.e($a->assigned_at?->toDateString() ?? '—').'</span>')
            ->addColumn('due_cell', function (InventoryAssignment $a): string {
                if ($a->returned_at !== null) {
                    return '<span class="text-[12.5px] font-semibold text-[#067647]">'.e($a->returned_at->toDateString()).'</span>';
                }

                if ($a->expected_return_at === null) {
                    return '<span class="text-[12.5px] text-muted-foreground">No due date</span>';
                }

                $overdue = $a->expected_return_at->isPast();

                return '<span class="'.($overdue ? 'text-[12.5px] font-bold text-[#B42318]' : 'text-[12.5px] font-semibold text-foreground').'">'
                    .e($a->expected_return_at->toDateString())
                    .($overdue ? ' <span class="text-[10px] font-bold uppercase tracking-wide">overdue</span>' : '')
                    .'</span>';
            })
            ->addColumn('status_badge', fn (InventoryAssignment $a): string => $a->returned_at !== null
                ? DataTableHtml::badge('Returned', 'green')
                : ($a->expected_return_at !== null && $a->expected_return_at->isPast()
                    ? DataTableHtml::badge('Overdue', 'red')
                    : DataTableHtml::badge('Assigned', 'blue')))
            ->addColumn('actions', function (InventoryAssignment $a) use ($canManage): string {
                $attrs = ' data-item-code="'.e($a->item?->code ?? '').'"'
                    .' data-item-name="'.e($a->item?->name ?? '').'"'
                    .' data-employee="'.e($a->employee?->full_name ?? '').'"'
                    .' data-status="'.($a->returned_at !== null ? 'returned' : 'active').'"';
                $btns = '<button type="button" data-action="view" data-id="'.$a->id.'"'.$attrs.' class="rounded border border-border px-2 py-1 text-xs font-medium hover:bg-muted">View</button>';

                if ($canManage && $a->returned_at === null) {
                    $btns .= ' <button type="button" data-action="return" data-id="'.$a->id.'"'.$attrs.' class="rounded border border-border px-2 py-1 text-xs font-medium text-foreground hover:bg-muted">Return</button>';
                }

                return '<div class="flex flex-wrap justify-end gap-1.5">'.$btns.'</div>';
            })
            ->rawColumns(['item_cell', 'item_label', 'employee_label', 'assigned_cell', 'due_cell', 'status_badge', 'actions'])
            ->only(['item_cell', 'item_label', 'employee_label', 'assigned_cell', 'due_cell', 'status_badge', 'actions'])
            ->toJson();
    }

    public function availableItems(Request $request): JsonResponse
    {
        Gate::authorize('inventory.assignments_view');

        $warehouseId = $request->integer('warehouse_id') ?: null;

        return response()->json([
            'items' => $this->serializeAvailableItems($this->availableItemsQuery($warehouseId)->get()),
        ]);
    }

    public function show(InventoryAssignment $assignment): JsonResponse
    {
        Gate::authorize('inventory.assignments_view');

        return response()->json([
            'assignment' => $this->serializeAssignment($assignment->load(['serial', 'item.category:id,name,code', 'item.warehouse:id,code,name', 'employee', 'issuer', 'receiver'])),
        ]);
    }

    public function assign(StoreAssignmentRequest $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null, HttpResponse::HTTP_FORBIDDEN);

        $validated = $request->validated();
        $item = InventoryItem::query()->findOrFail($validated['item_id']);

        try {
            $assignment = $this->assignmentService->assign($item, [
                'warehouse_id' => (int) $validated['warehouse_id'],
                'employee_id' => (int) $validated['employee_id'],
                'assigned_at' => $validated['assigned_at'] ?? null,
                'expected_return_at' => $validated['expected_return_at'] ?? null,
                'condition_before' => $validated['condition_before'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'inventory_serial_id' => isset($validated['inventory_serial_id']) ? (int) $validated['inventory_serial_id'] : null,
                'quantity_assigned' => $validated['quantity_assigned'] ?? null,
            ], $user);
        } catch (InvalidArgumentException $exception) {
            return $this->validationFailure($exception);
        } catch (UniqueConstraintViolationException) {
            $message = 'This item was assigned by another request. Refresh and try again.';

            if ($request->header('X-Inertia')) {
                return back()->withErrors(['message' => $message])->withInput();
            }

            return response()->json([
                'message' => $message,
            ], HttpResponse::HTTP_CONFLICT);
        }

        $message = "Item [{$item->code}] assigned successfully.";

        if ($request->header('X-Inertia')) {
            return redirect()->route('inventory.assignments.index')->with('success', $message);
        }

        return response()->json([
            'message' => $message,
            'assignment' => $this->serializeAssignment($assignment->load(['serial', 'item', 'employee', 'issuer'])),
        ], HttpResponse::HTTP_CREATED);
    }

    public function return(InventoryAssignment $assignment, ReturnAssignmentRequest $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, HttpResponse::HTTP_FORBIDDEN);

        try {
            $assignment = $this->assignmentService->returnItem($assignment, $request->validated(), $user);
        } catch (InvalidArgumentException $exception) {
            return $this->validationFailure($exception);
        }

        return response()->json([
            'message' => "Item [{$assignment->item?->code}] returned successfully.",
            'assignment' => $this->serializeAssignment($assignment->load(['serial', 'item', 'employee', 'receiver'])),
        ]);
    }

    public function overdue(Request $request): JsonResponse
    {
        Gate::authorize('inventory.assignments_view');

        $assignments = $this->query($request)
            ->whereNull('returned_at')
            ->whereNotNull('expected_return_at')
            ->where('expected_return_at', '<', now())
            ->get();

        return response()->json([
            'count' => $assignments->count(),
            'assignments' => $this->serializeAssignments($assignments),
        ]);
    }

    private function query(Request $request): Builder
    {
        $query = InventoryAssignment::query()
            ->with([
                'serial',
                'item:id,code,name,category_id,warehouse_id,tracking_mode,unit',
                'item.category:id,name,code',
                'item.warehouse:id,code,name',
                'employee:id,full_name',
                'issuer:id,name',
                'receiver:id,name',
            ])
            ->latest('assigned_at');

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->integer('employee_id'));
        }

        match ($request->string('status')->toString()) {
            'active' => $query->whereNull('returned_at'),
            'overdue' => $query->whereNull('returned_at')
                ->whereNotNull('expected_return_at')
                ->where('expected_return_at', '<', now()),
            'returned' => $query->whereNotNull('returned_at'),
            default => null,
        };

        return $query;
    }

    /** @return Collection<int, EmployeeProfile> */
    private function employees(): Collection
    {
        return EmployeeProfile::query()
            ->where('employment_status', 'active')
            ->orderBy('full_name')
            ->get(['id', 'full_name as name']);
    }

    /** @return array<int, array<string, mixed>> */
    private function warehouseOptions(): array
    {
        return InventoryWarehouse::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->all();
    }

    /** @return Builder<InventoryItem> */
    private function availableItemsQuery(?int $warehouseId = null): Builder
    {
        $query = InventoryItem::query()
            ->with(['category:id,name,code', 'warehouse:id,code,name', 'serials' => fn ($serials) => $serials->where('status', ItemStatus::Available)->orderBy('asset_tag')])
            ->where(function (Builder $query): void {
                $query->where(function (Builder $serialItems): void {
                    $serialItems->where('tracking_mode', 'serial_number')
                        ->whereHas('serials', fn (Builder $serials): Builder => $serials->where('status', ItemStatus::Available));
                })->orWhere(function (Builder $quantityItems): void {
                    $quantityItems->where('tracking_mode', 'quantity')
                        ->whereColumn('quantity', '>', 'reserved_quantity');
                });
            });

        if ($warehouseId !== null) {
            $query->where('warehouse_id', $warehouseId);
        }

        return $query->orderBy('code');
    }

    /** @param  Collection<int, InventoryAssignment>  $assignments */
    private function serializeAssignments(Collection $assignments): array
    {
        return $assignments->map(fn (InventoryAssignment $assignment): array => $this->serializeAssignment($assignment))->all();
    }

    /** @return array<string, mixed> */
    private function serializeAssignment(InventoryAssignment $assignment): array
    {
        $item = $assignment->item;
        $employee = $assignment->employee;
        $status = $assignment->isOverdue() ? 'overdue' : ($assignment->isActive() ? 'active' : 'returned');

        return [
            'id' => $assignment->id,
            'item_id' => $assignment->item_id,
            'created_at' => $assignment->created_at?->toDateString(),
            'item_code' => $item?->code ?? '',
            'item_name' => $item?->name ?? '-',
            'asset_tag' => $assignment->serial?->asset_tag,
            'serial_number' => $assignment->serial?->serial_number,
            'category' => $item?->category?->name ?? '-',
            'warehouse' => $item?->warehouse?->name ?? '-',
            'quantity_assigned' => (string) $assignment->quantity_assigned,
            'unit' => $item?->unit,
            'employee' => $employee?->full_name ?? '-',
            'issued_by' => $assignment->issuer?->name,
            'assigned_at' => $assignment->assigned_at?->toDateString(),
            'expected_return_at' => $assignment->expected_return_at?->toDateString(),
            'returned_at' => $assignment->returned_at?->toDateString(),
            'condition_before' => $assignment->condition_before?->value,
            'condition_after' => $assignment->condition_after?->value,
            'status' => $status,
            'notes' => $assignment->notes,
            'return_notes' => $assignment->return_notes,
        ];
    }

    /** @param  Collection<int, InventoryItem>  $items */
    private function serializeAvailableItems(Collection $items): array
    {
        return $items->map(fn (InventoryItem $item): array => [
            'id' => $item->id,
            'code' => $item->code,
            'name' => $item->name,
            'category' => $item->category?->name ?? '-',
            'warehouse_id' => $item->warehouse_id,
            'warehouse' => $item->warehouse?->name ?? '-',
            'tracking_mode' => $item->tracking_mode,
            'available_quantity' => $item->availableQuantity(),
            'unit' => $item->unit,
            'serial_units' => $item->serials->map(fn ($serial): array => [
                'id' => $serial->id,
                'asset_tag' => $serial->asset_tag,
                'serial_number' => $serial->serial_number,
            ])->values()->all(),
        ])->all();
    }

    private function validationFailure(InvalidArgumentException $exception): JsonResponse|RedirectResponse
    {
        if (request()->header('X-Inertia')) {
            return back()->withErrors(['message' => $exception->getMessage()])->withInput();
        }

        return response()->json(['message' => $exception->getMessage()], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
    }
}
