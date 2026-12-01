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

class AssignmentController extends Controller
{
    public function __construct(
        protected readonly AssignmentService $assignmentService
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('inventory.assignments_view');

        $assignments = $this->query($request)->get();
        $payload = [
            'assignments' => $this->serializeAssignments($assignments),
            'employees' => $this->employees(),
            'available_items' => $this->serializeAvailableItems($this->availableItemsQuery()->get()),
        ];

        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return Inertia::render('inventory/assignments/index', $payload + [
            'stats' => [
                ['label' => 'Active', 'value' => $assignments->filter(fn (InventoryAssignment $assignment): bool => $assignment->isActive())->count()],
                ['label' => 'Overdue', 'value' => $assignments->filter(fn (InventoryAssignment $assignment): bool => $assignment->isOverdue())->count()],
                ['label' => 'Returned', 'value' => $assignments->filter(fn (InventoryAssignment $assignment): bool => $assignment->returned_at !== null)->count()],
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

        return response()->json([
            'assignments' => $this->serializeAssignments($this->query($request)->get()),
        ]);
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
            'assignment' => $this->serializeAssignment($assignment->load(['item.category:id,name,code', 'item.warehouse:id,code,name', 'employee', 'issuer', 'receiver'])),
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
            'assignment' => $this->serializeAssignment($assignment->load(['item', 'employee', 'issuer'])),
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
            'assignment' => $this->serializeAssignment($assignment->load(['item', 'employee', 'receiver'])),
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
                'item:id,code,name,category_id,warehouse_id',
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
            ->with(['category:id,name,code', 'warehouse:id,code,name'])
            ->whereHas('category', fn (Builder $query): Builder => $query->where('track_individually', true))
            ->where('item_status', ItemStatus::Available)
            ->doesntHave('activeAssignment');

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
            'category' => $item?->category?->name ?? '-',
            'warehouse' => $item?->warehouse?->name ?? '-',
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
