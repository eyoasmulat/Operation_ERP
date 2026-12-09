<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\ItemStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StockInRequest;
use App\Http\Requests\Inventory\StoreInventoryItemRequest;
use App\Http\Requests\Inventory\UpdateInventoryItemRequest;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryMaterialType;
use App\Models\InventoryUnit;
use App\Models\InventoryWarehouse;
use App\Services\Inventory\StockMovementService;
use App\Support\DataTableHtml;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class InventoryItemController extends Controller
{
    public function __construct(
        protected readonly StockMovementService $stockMovementService
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', InventoryItem::class);

        return Inertia::render('inventory/items/index', [
            'categories' => $this->categoryOptions(),
            'warehouses' => $this->warehouseOptions(),
            'units' => $this->unitOptions(),
            'brands' => $this->brandOptions(),
            'material_types' => $this->materialTypeOptions(),
            'stats' => $this->stats(),
            'can' => [
                'create' => $request->user()?->can('create', InventoryItem::class) ?? false,
                'edit' => $request->user()?->can('inventory.items_edit') ?? false,
                'archive' => $request->user()?->can('inventory.items_archive') ?? false,
                'export' => $request->user()?->can('export', InventoryItem::class) ?? false,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', InventoryItem::class);

        $prefillName = $request->query('name');

        return Inertia::render('inventory/items/create', [
            'categories' => $this->categoryOptions(),
            'material_types' => $this->materialTypeOptions(),
            'warehouses' => $this->warehouseOptions(),
            'units' => $this->unitOptions(),
            'return_to' => $this->safeReturnTo($request->query('return_to')),
            'line_index' => $request->filled('line_index') ? max(0, $request->integer('line_index')) : null,
            'prefill_name' => is_string($prefillName) ? Str::limit(trim($prefillName), 255, '') : '',
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', InventoryItem::class);

        $canEdit = $request->user()?->can('inventory.items_edit') ?? false;
        $canArchive = $request->user()?->can('inventory.items_archive') ?? false;

        $query = InventoryItem::query()
            ->with(['category:id,name,code', 'materialType:id,name', 'warehouse:id,code,name'])
            ->select('inventory_items.*');

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->integer('warehouse_id'));
        }

        if ($request->filled('stock_status')) {
            match ($request->string('stock_status')->toString()) {
                'in_stock' => $query->where('quantity', '>', 0)->where(fn (Builder $q) => $q->where('reorder_level', 0)->orWhereColumn('quantity', '>', 'reorder_level')),
                'low_stock' => $query->where('quantity', '>', 0)->where('reorder_level', '>', 0)->whereColumn('quantity', '<=', 'reorder_level'),
                'out_of_stock' => $query->where('quantity', '<=', 0),
                default => null,
            };
        }

        if ($request->filled('brand')) {
            $query->where('brand', $request->string('brand')->toString());
        }

        if ($request->filled('material_type_id')) {
            $query->where('material_type_id', $request->integer('material_type_id'));
        }

        return DataTables::eloquent($query)
            ->addColumn('item_details', function (InventoryItem $item): string {
                $img = $item->image_path
                    ? '<img src="'.Storage::disk('public')->url($item->image_path).'" class="size-9 rounded-lg border border-border object-cover shrink-0" alt="" />'
                    : '<span class="grid size-9 shrink-0 place-items-center rounded-lg border border-border bg-muted text-muted-foreground"><svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg></span>';

                return '<div class="flex items-center gap-2.5">'.$img
                    .'<div><span class="block font-semibold text-foreground leading-tight">'.e($item->name).'</span>'
                    .'<span class="font-mono text-[11px] text-muted-foreground">'.e($item->code).'</span></div></div>';
            })
            ->addColumn('category_name', fn (InventoryItem $i): string => '<span class="text-sm text-foreground">'.e($i->category?->name ?? '—').'</span>')
            ->addColumn('warehouse_name', fn (InventoryItem $i): string => '<span class="text-sm text-muted-foreground">'.e($i->warehouse?->name ?? '—').'</span>')
            ->editColumn('quantity', fn (InventoryItem $i): string => '<span class="font-mono text-sm font-semibold">'.rtrim(rtrim(number_format((float) $i->quantity, 4, '.', ''), '0'), '.').' '.e($i->unit).'</span>')
            ->addColumn('item_status_badge', function (InventoryItem $i): string {
                $status = $i->item_status ?? ItemStatus::Available;

                return DataTableHtml::badge($status->label(), $status->badge());
            })
            ->addColumn('stock_status_badge', function (InventoryItem $i): string {
                $s = $i->stockStatus();

                return DataTableHtml::badge($s->label(), $s->badge());
            })
            ->addColumn('actions', function (InventoryItem $i) use ($canEdit, $canArchive): string {
                $icons = '';
                // View icon (Eye)
                $icons .= '<button type="button" data-action="view" data-id="'.$i->id.'" title="View details" class="inline-flex items-center justify-center rounded p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"><svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg></button>';

                if ($canEdit) {
                    // Add Stock icon (Plus)
                    $icons .= '<button type="button" data-action="stock" data-id="'.$i->id.'" data-name="'.e($i->name).'" data-code="'.e($i->code).'" data-warehouse="'.e((string) $i->warehouse_id).'" title="Add stock" class="inline-flex items-center justify-center rounded p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"><svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="M12 5v14"/></svg></button>';
                    // Edit icon (Pencil)
                    $icons .= '<button type="button" data-action="edit" data-id="'.$i->id.'" title="Edit item" class="inline-flex items-center justify-center rounded p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"><svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg></button>';
                }

                if ($canArchive) {
                    // Delete icon (Trash)
                    $icons .= '<button type="button" data-action="delete" data-id="'.$i->id.'" data-name="'.e($i->name).'" title="Delete item" class="inline-flex items-center justify-center rounded p-1.5 text-destructive hover:bg-destructive/10"><svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg></button>';
                }

                return '<div class="flex items-center justify-end gap-0.5">'.$icons.'</div>';
            })
            ->rawColumns(['item_details', 'category_name', 'warehouse_name', 'quantity', 'item_status_badge', 'stock_status_badge', 'actions'])
            ->only(['item_details', 'category_name', 'warehouse_name', 'quantity', 'item_status_badge', 'stock_status_badge', 'actions'])
            ->toJson();
    }

    public function show(InventoryItem $item): JsonResponse
    {
        Gate::authorize('view', $item);

        $item->load([
            'category:id,name,code',
            'warehouse:id,code,name',
            'movements' => fn ($query) => $query->with('performer:id,name')->latest('moved_at')->limit(20),
        ]);

        return response()->json([
            'item' => $this->serializeItem($item),
            'movements' => $item->movements->map(fn ($movement): array => [
                'id' => $movement->id,
                'movement_no' => $movement->movement_no,
                'type' => $movement->type->value,
                'type_label' => $movement->type->label(),
                'quantity' => $movement->quantity,
                'balance_after' => $movement->balance_after,
                'reference' => $movement->reference,
                'notes' => $movement->notes,
                'performer' => $movement->performer?->name,
                'moved_at' => $movement->moved_at?->toISOString(),
            ]),
        ]);
    }

    public function store(StoreInventoryItemRequest $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();
        $imagePath = $request->hasFile('image')
            ? $request->file('image')->store('inventory/items', 'public')
            : null;
        $documentPath = $request->hasFile('document')
            ? $request->file('document')->store('inventory/items/documents', 'local')
            : null;
        $documentName = $request->hasFile('document')
            ? $request->file('document')->getClientOriginalName()
            : null;

        $item = DB::transaction(function () use ($validated, $imagePath, $documentPath, $documentName): InventoryItem {
            $category = InventoryCategory::query()
                ->whereKey($validated['category_id'])
                ->lockForUpdate()
                ->firstOrFail();

            return InventoryItem::create([
                'name' => $validated['name'],
                'category_id' => $category->id,
                'material_type_id' => $validated['material_type_id'] ?? null,
                'warehouse_id' => $validated['warehouse_id'],
                'unit' => $validated['unit'],
                'tracking_mode' => $validated['tracking_mode'],
                'expected_quantity' => $validated['quantity'],
                'quantity' => 0,
                'reserved_quantity' => 0,
                'reorder_level' => $validated['reorder_level'] ?? 0,
                'max_stock_level' => $validated['max_stock_level'] ?? null,
                'expiry_date' => $validated['expiry_date'] ?? null,
                'brand' => $validated['brand'] ?? null,
                'description' => $validated['description'] ?? null,
                'condition' => null,
                'item_status' => ItemStatus::Available,
                'image_path' => $imagePath,
                'document_path' => $documentPath,
                'document_name' => $documentPath ? $documentName : null,
            ]);
        });

        $message = "Item [{$item->code}] created successfully. Stock will increase when a receipt is posted.";
        $returnTo = $this->safeReturnTo($validated['return_to'] ?? null);
        $lineIndex = isset($validated['line_index']) ? max(0, (int) $validated['line_index']) : null;

        if ($request->header('X-Inertia')) {
            if ($returnTo !== null) {
                $targetUrl = $this->buildReturnUrl($returnTo, $item->id, $lineIndex);

                return redirect($targetUrl)->with('success', $message);
            }

            return redirect()->route('inventory.items.index')->with('success', $message);
        }

        return response()->json([
            'message' => $message,
            'item' => $this->serializeItem($item->load(['category', 'warehouse'])),
            'items' => [[
                'id' => $item->id,
                'code' => $item->code,
                'quantity' => $item->quantity,
            ]],
            'codes' => [$item->code],
        ], HttpResponse::HTTP_CREATED);
    }

    public function update(UpdateInventoryItemRequest $request, InventoryItem $item): JsonResponse
    {
        $validated = $request->validated();

        if ($request->hasFile('image')) {
            $this->deleteStoredFile('public', $item->image_path);
            $validated['image_path'] = $request->file('image')->store('inventory/items', 'public');
        }

        if ($request->hasFile('document')) {
            $this->deleteStoredFile('local', $item->document_path);
            $validated['document_path'] = $request->file('document')->store('inventory/items/documents', 'local');
            $validated['document_name'] = $request->file('document')->getClientOriginalName();
        } elseif ($request->boolean('remove_document')) {
            $this->deleteStoredFile('local', $item->document_path);
            $validated['document_path'] = null;
            $validated['document_name'] = null;
        }

        unset($validated['image'], $validated['document'], $validated['remove_document']);

        $item->update($validated);

        return response()->json([
            'message' => "Item [{$item->code}] updated successfully.",
            'item' => $this->serializeItem($item->load(['category', 'warehouse'])),
        ]);
    }

    public function stockIn(StockInRequest $request, InventoryItem $item): JsonResponse
    {
        $validated = $request->validated();
        $movedAt = $validated['moved_at'] ?? null;
        $date = $movedAt instanceof CarbonInterface
            ? $movedAt
            : ($movedAt !== null ? Carbon::parse($movedAt) : now());

        $movement = $this->stockMovementService->stockIn(
            $item,
            $validated['quantity'],
            $request->user(),
            $validated['reference'] ?? null,
            $validated['notes'] ?? null,
            $date,
            'Stock In',
        );

        return response()->json([
            'message' => "Stock in recorded for [{$item->code}].",
            'movement' => [
                'id' => $movement->id,
                'movement_no' => $movement->movement_no,
                'quantity' => $movement->quantity,
                'balance_after' => $movement->balance_after,
            ],
            'item' => $this->serializeItem($item->load(['category', 'warehouse'])),
        ], HttpResponse::HTTP_CREATED);
    }

    public function destroy(InventoryItem $item): JsonResponse
    {
        Gate::authorize('delete', $item);

        if ($item->activeAssignment()->exists()) {
            return response()->json([
                'message' => "Item [{$item->code}] cannot be deleted while it is assigned.",
            ], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->deleteStoredFile('public', $item->image_path);
        $this->deleteStoredFile('local', $item->document_path);

        $code = $item->code;
        $item->delete();

        return response()->json(['message' => "Item [{$code}] deleted successfully."]);
    }

    public function list(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', InventoryItem::class);

        return response()->json([
            'items' => InventoryItem::query()
                ->where('item_status', '!=', ItemStatus::Disposed)
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'warehouse_id', 'quantity', 'unit']),
        ]);
    }

    public function document(InventoryItem $item): StreamedResponse
    {
        Gate::authorize('view', $item);

        abort_if(! $item->document_path || ! Storage::disk('local')->exists($item->document_path), 404);

        $filename = Str::of($item->document_name ?? 'inventory-document')
            ->replace('\\', '/')
            ->replaceMatches('/[\r\n\t]+/', ' ')
            ->afterLast('/')
            ->limit(120)
            ->toString();

        return Storage::disk('local')->download($item->document_path, $filename ?: 'inventory-document');
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('export', InventoryItem::class);

        $items = $this->filteredItems($request);

        return response()->streamDownload(function () use ($items): void {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                'Item / Code', 'Category', 'Warehouse', 'On hand', 'Unit',
                'Item status', 'Stock status', 'Condition', 'Expiry date',
            ]);

            foreach ($items as $item) {
                fputcsv($handle, [
                    $item->name.' ('.$item->code.')',
                    $item->category?->name ?? '-',
                    $item->warehouse?->name ?? '-',
                    $item->quantity,
                    $item->unit,
                    $item->item_status->label(),
                    $item->stockStatus()->label(),
                    $item->condition?->label() ?? '-',
                    $item->expiry_date?->toDateString() ?? '',
                ]);
            }

            fclose($handle);
        }, 'inventory-items-'.now()->toDateString().'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /** @return list<array{label: string, value: int}> */
    private function stats(): array
    {
        $inStock = InventoryItem::query()
            ->where('quantity', '>', 0)
            ->where(function (Builder $query): void {
                $query->where('reorder_level', 0)
                    ->orWhereColumn('quantity', '>', 'reorder_level');
            })
            ->count();

        $totalItems = InventoryItem::count();

        return [
            ['label' => 'Total items', 'value' => $totalItems],
            ['label' => 'In stock', 'value' => $inStock],
            ['label' => 'Low / out', 'value' => $totalItems - $inStock],
            [
                'label' => 'Individual items',
                'value' => InventoryItem::where('tracking_mode', 'serial_number')->count(),
            ],
        ];
    }

    /** @return Collection<int, InventoryItem> */
    private function filteredItems(Request $request)
    {
        $query = InventoryItem::query()
            ->with([
                'category:id,name,code',
                'warehouse:id,code,name',
            ]);

        $search = $this->tableSearch($request);

        if ($search !== null) {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->integer('warehouse_id'));
        }

        if ($request->filled('stock_status')) {
            match ($request->string('stock_status')->toString()) {
                'in_stock' => $query->where('quantity', '>', 0)
                    ->where(function (Builder $q): void {
                        $q->where('reorder_level', 0)->orWhereColumn('quantity', '>', 'reorder_level');
                    }),
                'low_stock' => $query->where('quantity', '>', 0)
                    ->where('reorder_level', '>', 0)
                    ->whereColumn('quantity', '<=', 'reorder_level'),
                'out_of_stock' => $query->where('quantity', '<=', 0),
                default => null,
            };
        }

        return $query->orderBy('code')->get();
    }

    /** @param  Collection<int, InventoryItem>  $items */
    private function serializeItems($items): array
    {
        return $items->map(fn (InventoryItem $item): array => $this->serializeItem($item))->all();
    }

    /** @return array<string, mixed> */
    private function serializeItem(InventoryItem $item): array
    {
        $stockStatus = $item->stockStatus();
        $itemStatus = $item->item_status ?? ItemStatus::Available;

        return [
            'id' => $item->id,
            'code' => $item->code,
            'created_at' => $item->created_at?->toDateString(),
            'name' => $item->name,
            'description' => $item->description,
            'brand' => $item->brand,
            'category_id' => $item->category_id,
            'category_name' => $item->category?->name ?? '-',
            'category_code' => $item->category?->code ?? '',
            'warehouse_id' => $item->warehouse_id,
            'warehouse_name' => $item->warehouse?->name ?? '-',
            'warehouse_code' => $item->warehouse?->code ?? '',
            'unit' => $item->unit,
            'tracking_mode' => $item->tracking_mode,
            'expected_quantity' => $item->expected_quantity,
            'quantity' => $item->quantity,
            'reserved_quantity' => $item->reserved_quantity,
            'available_quantity' => $item->availableQuantity(),
            'reorder_level' => $item->reorder_level,
            'max_stock_level' => $item->max_stock_level,
            'expiry_date' => $item->expiry_date?->toDateString(),
            'condition' => $item->condition?->value,
            'condition_label' => $item->condition?->label(),
            'item_status' => $itemStatus->value,
            'item_status_label' => $itemStatus->label(),
            'item_status_badge' => $itemStatus->badge(),
            'stock_status' => $stockStatus->value,
            'stock_status_label' => $stockStatus->label(),
            'stock_status_badge' => $stockStatus->badge(),
            'image_url' => $item->image_path ? Storage::disk('public')->url($item->image_path) : null,
            'document_name' => $item->document_name,
            'document_url' => $item->document_path ? route('inventory.items.document', $item) : null,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function categoryOptions(): array
    {
        return InventoryCategory::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->all();
    }

    /** @return list<string> */
    private function unitOptions(): array
    {
        $configured = config('inventory.units', []);

        if (! Schema::hasTable('inventory_units')) {
            return $configured;
        }

        return array_values(array_unique(array_merge(
            $configured,
            InventoryUnit::query()->where('is_active', true)->orderBy('name')->pluck('name')->all(),
        )));
    }

    /** @return list<string> */
    private function brandOptions(): array
    {
        return InventoryItem::query()
            ->whereNotNull('brand')
            ->where('brand', '!=', '')
            ->distinct()
            ->orderBy('brand')
            ->pluck('brand')
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function materialTypeOptions(): array
    {
        if (! Schema::hasTable('inventory_material_types')) {
            return [];
        }

        return InventoryMaterialType::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'description'])
            ->all();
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

    private function tableSearch(Request $request): ?string
    {
        $search = $request->input('search');

        if (is_array($search)) {
            $search = $search['value'] ?? null;
        }

        return is_string($search) && trim($search) !== '' ? trim($search) : null;
    }

    private function deleteStoredFile(string $disk, ?string $path): void
    {
        if ($path !== null && Storage::disk($disk)->exists($path)) {
            Storage::disk($disk)->delete($path);
        }
    }

    /**
     * Allow redirecting back only to safe internal module paths after item creation.
     */
    private function safeReturnTo(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '' || str_starts_with($trimmed, '//') || str_contains($trimmed, '\\') || str_contains($trimmed, '://')) {
            return null;
        }

        $path = parse_url($trimmed, PHP_URL_PATH);
        if (! is_string($path) || ! str_starts_with($path, '/')) {
            return null;
        }

        $allowed = str_starts_with($path, '/procurement/requisitions') || str_starts_with($path, '/inventory');

        return $allowed ? $path : null;
    }

    private function buildReturnUrl(string $returnTo, int $itemId, ?int $lineIndex): string
    {
        $isRequisitionForm = $returnTo === '/procurement/requisitions/create'
            || preg_match('#^/procurement/requisitions/\d+/edit$#', $returnTo) === 1;

        if (! $isRequisitionForm) {
            return $returnTo;
        }

        $query = ['inventory_item_id' => $itemId];
        if ($lineIndex !== null) {
            $query['line_index'] = $lineIndex;
        }

        return $returnTo.'?'.http_build_query($query);
    }
}
