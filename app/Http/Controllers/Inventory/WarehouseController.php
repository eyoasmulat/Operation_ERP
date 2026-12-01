<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreWarehouseRequest;
use App\Http\Requests\Inventory\UpdateWarehouseRequest;
use App\Models\InventoryItem;
use App\Models\InventoryWarehouse;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class WarehouseController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('inventory.warehouses_view');

        $warehouses = $this->query($request)->get();
        $items = $this->items();
        $payload = [
            'warehouses' => $this->serializeWarehouses($warehouses),
            'items' => $this->serializeItems($items),
            'managers' => User::orderBy('name')->get(['id', 'name']),
        ];

        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return Inertia::render('inventory/warehouses/index', $payload + [
            'stats' => [
                ['label' => 'Total warehouses', 'value' => $warehouses->count()],
                ['label' => 'Active', 'value' => $warehouses->where('is_active', true)->count()],
                ['label' => 'Item records', 'value' => $items->count()],
                ['label' => 'Total units', 'value' => $items->sum(fn (InventoryItem $item): float => (float) $item->quantity)],
            ],
            'can' => [
                'manage' => $request->user()?->can('inventory.warehouses_manage') ?? false,
            ],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('inventory.warehouses_manage');

        return Inertia::render('inventory/warehouses/create', [
            'managers' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize('inventory.warehouses_view');

        return response()->json([
            'warehouses' => $this->serializeWarehouses($this->query($request)->get()),
            'items' => $this->serializeItems($this->items()),
        ]);
    }

    public function store(StoreWarehouseRequest $request): JsonResponse|RedirectResponse
    {
        $warehouse = InventoryWarehouse::create($request->validated());
        $message = "Warehouse [{$warehouse->name}] created successfully.";

        if ($request->header('X-Inertia')) {
            return redirect()->route('inventory.warehouses.index')->with('success', $message);
        }

        return response()->json([
            'message' => $message,
            'warehouse' => $this->serializeWarehouse($warehouse->load('manager')->loadCount('items')->loadSum('items', 'quantity')),
        ], HttpResponse::HTTP_CREATED);
    }

    public function show(InventoryWarehouse $warehouse): JsonResponse
    {
        Gate::authorize('inventory.warehouses_view');

        $warehouse->load('manager');

        return response()->json([
            'warehouse' => $this->serializeWarehouse(
                $warehouse->loadCount('items')->loadSum('items', 'quantity')
            ),
            'items' => $this->serializeItems($this->items($warehouse->id)),
        ]);
    }

    public function update(UpdateWarehouseRequest $request, InventoryWarehouse $warehouse): JsonResponse
    {
        $warehouse->update($request->validated());

        return response()->json([
            'message' => "Warehouse [{$warehouse->name}] updated successfully.",
            'warehouse' => $this->serializeWarehouse(
                $warehouse->load('manager')->loadCount('items')->loadSum('items', 'quantity')
            ),
        ]);
    }

    private function query(Request $request): Builder
    {
        $query = InventoryWarehouse::query()
            ->with('manager:id,name')
            ->withCount('items')
            ->withSum('items', 'quantity')
            ->orderBy('name');

        $search = $this->tableSearch($request);

        if ($search !== null) {
            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    /** @return Collection<int, InventoryItem> */
    private function items(?int $warehouseId = null): Collection
    {
        return InventoryItem::query()
            ->with('category:id,name,code,track_individually')
            ->when($warehouseId !== null, fn (Builder $query): Builder => $query->where('warehouse_id', $warehouseId))
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'category_id', 'warehouse_id', 'quantity', 'unit', 'reorder_level', 'item_status']);
    }

    private function tableSearch(Request $request): ?string
    {
        $search = $request->input('search');

        if (is_array($search)) {
            $search = $search['value'] ?? null;
        }

        return is_string($search) && trim($search) !== '' ? trim($search) : null;
    }

    /** @param  Collection<int, InventoryWarehouse>  $warehouses */
    private function serializeWarehouses(Collection $warehouses): array
    {
        return $warehouses->map(fn (InventoryWarehouse $warehouse): array => $this->serializeWarehouse($warehouse))->all();
    }

    /** @return array<string, mixed> */
    private function serializeWarehouse(InventoryWarehouse $warehouse): array
    {
        return [
            'id' => $warehouse->id,
            'code' => $warehouse->code,
            'created_at' => $warehouse->created_at?->toDateString(),
            'name' => $warehouse->name,
            'location' => $warehouse->location,
            'manager_id' => $warehouse->manager_id,
            'manager' => $warehouse->manager?->name,
            'description' => $warehouse->description,
            'is_active' => $warehouse->is_active,
            'allow_negative_stock' => $warehouse->allow_negative_stock,
            'items_count' => $warehouse->items_count ?? $warehouse->items()->count(),
            'total_quantity' => $warehouse->items_sum_quantity ?? $warehouse->items()->sum('quantity'),
        ];
    }

    /** @param  Collection<int, InventoryItem>  $items */
    private function serializeItems(Collection $items): array
    {
        return $items->map(fn (InventoryItem $item): array => [
            'id' => $item->id,
            'code' => $item->code,
            'name' => $item->name,
            'category' => $item->category?->name ?? '-',
            'warehouse_id' => $item->warehouse_id,
            'quantity' => $item->quantity,
            'unit' => $item->unit,
            'stock_status' => $item->stockStatus()->value,
            'stock_status_label' => $item->stockStatus()->label(),
            'stock_status_badge' => $item->stockStatus()->badge(),
        ])->all();
    }
}
