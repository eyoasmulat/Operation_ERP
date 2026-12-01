<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\ItemStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StockInRequest;
use App\Http\Requests\Inventory\StoreInventoryItemRequest;
use App\Http\Requests\Inventory\UpdateInventoryItemRequest;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryWarehouse;
use App\Services\Inventory\StockMovementService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryItemController extends Controller
{
    public function __construct(
        protected readonly StockMovementService $stockMovementService
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', InventoryItem::class);

        return Inertia::render('inventory/items/index', [
            'items' => $this->serializeItems($this->filteredItems($request)),
            'categories' => $this->categoryOptions(),
            'warehouses' => $this->warehouseOptions(),
            'units' => config('inventory.units'),
            'stats' => $this->stats(),
            'filters' => [
                'search' => $this->tableSearch($request) ?? '',
                'category_id' => (string) $request->input('category_id', ''),
                'warehouse_id' => (string) $request->input('warehouse_id', ''),
                'stock_status' => (string) $request->input('stock_status', ''),
            ],
            'can' => [
                'create' => $request->user()?->can('create', InventoryItem::class) ?? false,
                'edit' => $request->user()?->can('inventory.items_edit') ?? false,
                'archive' => $request->user()?->can('inventory.items_archive') ?? false,
                'export' => $request->user()?->can('export', InventoryItem::class) ?? false,
            ],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', InventoryItem::class);

        return Inertia::render('inventory/items/create', [
            'categories' => $this->categoryOptions(),
            'warehouses' => $this->warehouseOptions(),
            'units' => config('inventory.units'),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', InventoryItem::class);

        return response()->json([
            'items' => $this->serializeItems($this->filteredItems($request)),
        ]);
    }

    public function show(InventoryItem $item): JsonResponse
    {
        Gate::authorize('view', $item);

        $item->load([
            'category:id,name,code,track_individually',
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

        $items = DB::transaction(function () use ($validated, $imagePath, $documentPath, $documentName): array {
            $category = InventoryCategory::query()
                ->whereKey($validated['category_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $recordCount = $category->track_individually ? (int) $validated['quantity'] : 1;
            $created = [];

            for ($index = 0; $index < $recordCount; $index++) {
                $created[] = InventoryItem::create([
                    'name' => $validated['name'],
                    'category_id' => $category->id,
                    'warehouse_id' => $validated['warehouse_id'],
                    'unit' => $validated['unit'],
                    'quantity' => $category->track_individually ? 1 : $validated['quantity'],
                    'reserved_quantity' => 0,
                    'reorder_level' => $validated['reorder_level'] ?? 0,
                    'expiry_date' => $validated['expiry_date'] ?? null,
                    'brand' => $validated['brand'] ?? null,
                    'description' => $validated['description'] ?? null,
                    'condition' => null,
                    'item_status' => ItemStatus::Available,
                    'image_path' => $imagePath,
                    'document_path' => $documentPath,
                    'document_name' => $documentPath ? $documentName : null,
                ]);
            }

            return $created;
        });

        $codes = array_map(fn (InventoryItem $item): string => $item->code, $items);
        $message = count($items) === 1
            ? "Item [{$items[0]->code}] created successfully."
            : count($items).' individual items created for ['.$items[0]->name.'].';

        if ($request->header('X-Inertia')) {
            return redirect()->route('inventory.items.index')->with('success', $message);
        }

        return response()->json([
            'message' => $message,
            'item' => $this->serializeItem($items[0]->load(['category', 'warehouse'])),
            'items' => array_map(fn (InventoryItem $item): array => [
                'id' => $item->id,
                'code' => $item->code,
                'quantity' => $item->quantity,
            ], $items),
            'codes' => $codes,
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
            $date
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
                'value' => InventoryItem::whereHas('category', fn (Builder $q): Builder => $q->where('track_individually', true))->count(),
            ],
        ];
    }

    /** @return Collection<int, InventoryItem> */
    private function filteredItems(Request $request)
    {
        $query = InventoryItem::query()
            ->with([
                'category:id,name,code,track_individually',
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
            'track_individually' => (bool) $item->category?->track_individually,
            'warehouse_id' => $item->warehouse_id,
            'warehouse_name' => $item->warehouse?->name ?? '-',
            'warehouse_code' => $item->warehouse?->code ?? '',
            'unit' => $item->unit,
            'quantity' => $item->quantity,
            'reserved_quantity' => $item->reserved_quantity,
            'available_quantity' => $item->availableQuantity(),
            'reorder_level' => $item->reorder_level,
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
            ->get(['id', 'name', 'code', 'track_individually'])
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
}
