<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\RecordStocktakeCountsRequest;
use App\Http\Requests\Inventory\StoreStocktakeRequest;
use App\Models\InventoryStocktake;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Services\Inventory\StocktakeService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Yajra\DataTables\Facades\DataTables;

class StocktakeController extends Controller
{
    public function __construct(
        protected readonly StocktakeService $stocktakeService
    ) {}

    /**
     * Display a paginated listing of stocktakes.
     */
    public function index(Request $request): Response|JsonResponse
    {
        if ($request->wantsJson()) {
            $query = InventoryStocktake::query()
                ->with(['warehouse:id,code,name', 'creator:id,name', 'approver:id,name'])
                ->withCount('lines')
                ->latest('id');

            if ($request->filled('warehouse_id')) {
                $query->where('warehouse_id', $request->input('warehouse_id'));
            }

            if ($request->filled('status')) {
                $query->where('status', $request->input('status'));
            }

            $stocktakes = $query->paginate($request->integer('per_page', 25));

            return response()->json($stocktakes);
        }

        return Inertia::render('inventory/stocktakes/index', [
            'warehouses' => InventoryWarehouse::orderBy('name')->get(['id', 'code', 'name']),
            'can' => [
                'create' => $request->user()?->can('inventory.stocktake_create') ?? true,
                'record' => $request->user()?->can('inventory.stocktake_record') ?? true,
                'approve' => $request->user()?->can('inventory.stocktake_approve') ?? true,
            ],
        ]);
    }

    /**
     * Yajra DataTable endpoint for stocktakes.
     */
    public function data(Request $request): JsonResponse
    {
        $stocktakes = InventoryStocktake::query()
            ->with(['warehouse:id,code,name', 'creator:id,name', 'approver:id,name'])
            ->withCount('lines')
            ->select('inventory_stocktakes.*');

        return DataTables::eloquent($stocktakes)
            ->filter(function ($query) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                if ($keyword) {
                    $query->where('count_no', 'like', "%{$keyword}%");
                }
            }, true)
            ->addColumn('count_details', function (InventoryStocktake $s) {
                return '<div class="min-w-0">'
                    .'<span class="font-semibold text-primary font-mono block">'.e($s->count_no).'</span>'
                    .($s->notes ? '<span class="text-xs text-muted-foreground block truncate">'.e($s->notes).'</span>' : '')
                    .'</div>';
            })
            ->addColumn('warehouse_name', fn (InventoryStocktake $s) => $s->warehouse?->name ?? '—')
            ->addColumn('scope_badge', fn (InventoryStocktake $s) => '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold uppercase tracking-wider bg-secondary text-secondary-foreground">'.e($s->scope).'</span>')
            ->addColumn('lines_badge', fn (InventoryStocktake $s) => '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-muted text-muted-foreground">'.$s->lines_count.' items</span>')
            ->addColumn('status_badge', function (InventoryStocktake $s) {
                $val = $s->status->value ?? (string) $s->status;
                $tone = match ($val) {
                    'approved' => 'emerald',
                    'completed' => 'blue',
                    'in_progress' => 'indigo',
                    default => 'slate',
                };

                return DataTableHtml::badge(ucfirst(str_replace('_', ' ', $val)), $tone);
            })
            ->addColumn('actions', function (InventoryStocktake $s) {
                $statusVal = is_object($s->status) ? $s->status->value : $s->status;
                $buttons = [];
                $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="view" data-id="'.$s->id.'">View / Count</button>';
                if ($statusVal !== 'approved') {
                    $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-emerald-500/40 text-emerald-700 dark:text-emerald-400 hover:bg-emerald-500/10" data-action="approve" data-id="'.$s->id.'">Approve</button>';
                }

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['count_details', 'scope_badge', 'lines_badge', 'status_badge', 'actions'])
            ->make(true);
    }

    /**
     * Store a newly created stocktake and take a snapshot of system stock levels.
     */
    public function store(StoreStocktakeRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = $request->user() ?? (app()->environment('local', 'testing') ? User::first() : null);

        $warehouse = InventoryWarehouse::findOrFail($validated['warehouse_id']);

        $stocktake = $this->stocktakeService->initiateStocktake(
            warehouse: $warehouse,
            creator: $user,
            scope: $validated['scope'],
            categoryId: $validated['category_id'] ?? null,
            locationId: $validated['location_id'] ?? null,
            notes: $validated['notes'] ?? null
        );

        return response()->json([
            'message' => 'Stocktake initiated and system stock levels snapshotted successfully.',
            'stocktake' => $stocktake,
        ], HttpResponse::HTTP_CREATED);
    }

    /**
     * Display the specified stocktake with line counts and variances.
     */
    public function show(InventoryStocktake $stocktake): JsonResponse
    {
        $stocktake->load([
            'warehouse',
            'creator:id,name,email',
            'approver:id,name,email',
            'lines.item.category',
            'lines.item.unit',
            'lines.location',
            'lines.batch',
            'movements',
        ]);

        return response()->json(['stocktake' => $stocktake]);
    }

    /**
     * Record physical count quantities and compute variances against snapshot expected quantities.
     */
    public function recordCounts(InventoryStocktake $stocktake, RecordStocktakeCountsRequest $request): JsonResponse
    {
        $user = $request->user() ?? (app()->environment('local', 'testing') ? User::first() : null);

        $updatedStocktake = $this->stocktakeService->recordCounts(
            stocktake: $stocktake,
            counts: $request->validated('counts'),
            counter: $user
        );

        return response()->json([
            'message' => 'Physical counts recorded and variances calculated successfully.',
            'stocktake' => $updatedStocktake,
        ]);
    }

    /**
     * Approve stocktake variances and post atomic ledger adjustments for all discrepancies.
     */
    public function approve(InventoryStocktake $stocktake, Request $request): JsonResponse
    {
        $user = $request->user() ?? (app()->environment('local', 'testing') ? User::first() : null);

        if (! $user?->can('inventory.stocktake_approve')) {
            abort(HttpResponse::HTTP_FORBIDDEN, 'You do not have permission to approve stocktake variances.');
        }

        $approvedStocktake = $this->stocktakeService->approveAndPost(
            stocktake: $stocktake,
            approver: $user
        );

        return response()->json([
            'message' => 'Stocktake variances approved and inventory adjustments posted to stock ledger.',
            'stocktake' => $approvedStocktake,
        ]);
    }
}
