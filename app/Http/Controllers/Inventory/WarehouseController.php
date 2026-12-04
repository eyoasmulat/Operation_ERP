<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Requests\Inventory\StoreWarehouseRequest;
use App\Http\Requests\Inventory\UpdateWarehouseRequest;
use App\Models\InventoryItem;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Support\DataTableHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Yajra\DataTables\Facades\DataTables;

class WarehouseController extends InventoryBaseController
{
    public function index(Request $request): Response
    {
        Gate::authorize('inventory.warehouses_view');

        return Inertia::render('inventory/warehouses/index', [
            'managers' => User::query()
                ->whereNull('deactivated_at')
                ->orderBy('name')
                ->get(['id', 'name']),
            'stats' => [
                ['label' => 'Total warehouses', 'value' => InventoryWarehouse::count()],
                ['label' => 'Active', 'value' => InventoryWarehouse::where('is_active', true)->count()],
                ['label' => 'Item records', 'value' => InventoryItem::count()],
                ['label' => 'Total units', 'value' => (int) InventoryItem::sum('quantity')],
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
            'managers' => User::query()
                ->whereNull('deactivated_at')
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize('inventory.warehouses_view');

        $canManage = $request->user()?->can('inventory.warehouses_manage') ?? false;

        $query = InventoryWarehouse::query()
            ->with('manager:id,name')
            ->withCount('items')
            ->withSum('items', 'quantity')
            ->orderBy('name');

        return DataTables::eloquent($query)
            ->editColumn('code', fn (InventoryWarehouse $w): string => '<span class="font-mono text-xs font-semibold text-primary">'.e($w->code).'</span>')
            ->editColumn('name', fn (InventoryWarehouse $w): string => '<span class="font-semibold text-foreground">'.e($w->name).'</span>'
                .($w->location ? '<div class="text-[11px] text-muted-foreground">'.e($w->location).'</div>' : ''))
            ->addColumn('manager_name', fn (InventoryWarehouse $w): string => '<span class="text-xs text-muted-foreground">'.e($w->manager?->name ?? '—').'</span>')
            ->addColumn('items_count_cell', fn (InventoryWarehouse $w): string => '<span class="font-mono text-xs font-semibold">'.e((string) ($w->items_count ?? 0)).'</span>')
            ->addColumn('total_qty_cell', fn (InventoryWarehouse $w): string => '<span class="font-mono text-xs font-semibold">'.e((string) number_format((float) ($w->items_sum_quantity ?? 0), 0)).'</span>')
            ->addColumn('status_badge', fn (InventoryWarehouse $w): string => DataTableHtml::badge($w->is_active ? 'Active' : 'Inactive', $w->is_active ? 'green' : 'neutral'))
            ->addColumn('actions', function (InventoryWarehouse $w) use ($canManage): string {
                $viewUrl = route('inventory.warehouses.show', $w);
                $link = '<a href="'.e($viewUrl).'" class="rounded border border-border px-2 py-1 text-xs font-medium hover:bg-muted">View</a>';
                if ($canManage) {
                    $link .= ' <button type="button" data-action="edit" data-id="'.$w->id.'" class="rounded border border-border px-2 py-1 text-xs font-medium hover:bg-muted">Edit</button>';
                }

                return '<div class="flex justify-end gap-1.5">'.$link.'</div>';
            })
            ->rawColumns(['code', 'name', 'manager_name', 'items_count_cell', 'total_qty_cell', 'status_badge', 'actions'])
            ->only(['code', 'name', 'manager_name', 'items_count_cell', 'total_qty_cell', 'status_badge', 'actions'])
            ->toJson();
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

    public function show(InventoryWarehouse $warehouse): Response
    {
        Gate::authorize('inventory.warehouses_view');

        $warehouse->load('manager');

        return Inertia::render('inventory/warehouses/show', [
            'warehouse' => $this->serializeWarehouse(
                $warehouse->loadCount('items')->loadSum('items', 'quantity')
            ),
        ]);
    }

    public function itemsData(Request $request, InventoryWarehouse $warehouse): JsonResponse
    {
        Gate::authorize('inventory.warehouses_view');

        $query = InventoryItem::query()
            ->with('category:id,name,code')
            ->where('warehouse_id', $warehouse->id)
            ->orderBy('name');

        return DataTables::eloquent($query)
            ->editColumn('code', fn (InventoryItem $item): string => '<span class="font-mono text-xs font-semibold text-primary">'.e($item->code).'</span>')
            ->editColumn('name', fn (InventoryItem $item): string => '<span class="font-semibold text-foreground">'.e($item->name).'</span>')
            ->editColumn('category', fn (InventoryItem $item): string => '<span class="text-xs text-muted-foreground">'.e($item->category?->name ?? '—').'</span>')
            ->addColumn('quantity_cell', fn (InventoryItem $item): string => '<span class="font-mono text-xs font-semibold">'.e((string) $item->quantity).' '.e($item->unit).'</span>')
            ->addColumn('stock_status_badge', function (InventoryItem $item): string {
                $status = $item->stockStatus();

                return DataTableHtml::badge($status->label(), match ($status->value) {
                    'in_stock' => 'green',
                    'low_stock' => 'yellow',
                    'out_of_stock' => 'red',
                    default => 'neutral',
                });
            })
            ->addColumn('actions', function (InventoryItem $item): string {
                $url = route('inventory.items.show', $item);

                return '<div class="flex justify-end gap-1.5"><a href="'.e($url).'" class="rounded border border-border px-2 py-1 text-xs font-medium hover:bg-muted">View</a></div>';
            })
            ->rawColumns(['code', 'name', 'category', 'quantity_cell', 'stock_status_badge', 'actions'])
            ->only(['code', 'name', 'category', 'quantity_cell', 'stock_status_badge', 'actions'])
            ->toJson();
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
}
