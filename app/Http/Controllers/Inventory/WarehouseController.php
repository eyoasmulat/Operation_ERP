<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreWarehouseRequest;
use App\Models\InventoryWarehouse;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class WarehouseController extends Controller
{
    /**
     * Display the warehouses list or JSON.
     */
    public function index(Request $request): Response|JsonResponse
    {
        if ($request->wantsJson()) {
            $warehouses = InventoryWarehouse::with('locations')->withCount('stockLevels')->get();

            return response()->json($warehouses);
        }

        return Inertia::render('inventory/warehouses/index', [
            'can' => [
                'manage' => $request->user()?->can('inventory.warehouses_manage') ?? true,
            ],
        ]);
    }

    /**
     * Yajra DataTable endpoint for warehouses.
     */
    public function data(Request $request): JsonResponse
    {
        $warehouses = InventoryWarehouse::query()
            ->withCount(['locations', 'stockLevels'])
            ->select('inventory_warehouses.*');

        return DataTables::eloquent($warehouses)
            ->filter(function ($query) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                if ($keyword) {
                    $query->where(function ($q) use ($keyword) {
                        $q->where('name', 'like', "%{$keyword}%")
                            ->orWhere('code', 'like', "%{$keyword}%");
                    });
                }
            }, true)
            ->addColumn('warehouse_info', function (InventoryWarehouse $w) {
                return '<div class="min-w-0">'
                    .'<span class="font-semibold text-foreground block truncate">'.e($w->name).'</span>'
                    .'<span class="text-xs text-muted-foreground font-mono">'.e($w->code).'</span>'
                    .'</div>';
            })
            ->editColumn('allow_negative_stock', function (InventoryWarehouse $w) {
                return $w->allow_negative_stock
                    ? DataTableHtml::badge('Allowed', 'amber')
                    : DataTableHtml::badge('Disallowed', 'emerald');
            })
            ->addColumn('locations_count', fn (InventoryWarehouse $w) => (string) $w->locations_count)
            ->addColumn('items_count', fn (InventoryWarehouse $w) => (string) $w->stock_levels_count)
            ->addColumn('actions', function (InventoryWarehouse $w) {
                return DataTableHtml::actions([
                    '<button type="button" class="text-xs font-semibold px-2.5 py-1 rounded border border-input hover:bg-muted" data-action="view" data-id="'.$w->id.'">View</button>',
                    '<button type="button" class="text-xs font-semibold px-2.5 py-1 rounded border border-input hover:bg-muted text-primary" data-action="edit" data-id="'.$w->id.'">Edit</button>',
                ]);
            })
            ->rawColumns(['warehouse_info', 'allow_negative_stock', 'actions'])
            ->make(true);
    }

    /**
     * Store a newly created warehouse.
     */
    public function store(StoreWarehouseRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $warehouse = InventoryWarehouse::create([
            'code' => $validated['code'],
            'name' => $validated['name'],
            'address' => $validated['address'] ?? null,
            'allow_negative_stock' => (bool) ($validated['allow_negative_stock'] ?? false),
        ]);

        return response()->json([
            'message' => "Warehouse [{$warehouse->name}] created successfully.",
            'warehouse' => $warehouse,
        ], 201);
    }

    /**
     * Store a new location inside a warehouse.
     */
    public function storeLocation(InventoryWarehouse $warehouse, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50'],
            'aisle' => ['nullable', 'string', 'max:50'],
            'rack' => ['nullable', 'string', 'max:50'],
            'shelf' => ['nullable', 'string', 'max:50'],
            'bin' => ['nullable', 'string', 'max:50'],
        ]);

        $location = $warehouse->locations()->create($validated);

        return response()->json([
            'message' => "Location [{$location->name}] added to [{$warehouse->name}].",
            'location' => $location,
        ], 201);
    }

    /**
     * Display the specified warehouse details with locations and stock.
     */
    public function show(InventoryWarehouse $warehouse): JsonResponse
    {
        $warehouse->load(['locations']);
        $warehouse->loadCount(['locations', 'stockLevels']);

        return response()->json([
            'warehouse' => $warehouse,
        ]);
    }

    /**
     * Update the specified warehouse.
     */
    public function update(InventoryWarehouse $warehouse, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:inventory_warehouses,code,'.$warehouse->id],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'allow_negative_stock' => ['nullable', 'boolean'],
        ]);

        $warehouse->update([
            'code' => $validated['code'],
            'name' => $validated['name'],
            'address' => $validated['address'] ?? null,
            'allow_negative_stock' => (bool) ($validated['allow_negative_stock'] ?? false),
        ]);

        return response()->json([
            'message' => "Warehouse [{$warehouse->name}] updated successfully.",
            'warehouse' => $warehouse,
        ]);
    }
}
