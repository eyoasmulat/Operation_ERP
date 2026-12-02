<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreInventoryCategoryRequest;
use App\Models\InventoryCategory;
use App\Support\DataTableHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Yajra\DataTables\Facades\DataTables;

class InventoryCategoryController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('inventory.categories_view');

        return Inertia::render('inventory/categories/index', [
            'stats' => [
                ['label' => 'Total categories', 'value' => InventoryCategory::count()],
                ['label' => 'Individual', 'value' => InventoryCategory::where('track_individually', true)->count()],
                ['label' => 'Quantity-based', 'value' => InventoryCategory::where('track_individually', false)->count()],
                ['label' => 'Inactive', 'value' => InventoryCategory::where('is_active', false)->count()],
            ],
            'can' => [
                'manage' => $request->user()?->can('inventory.categories_manage') ?? false,
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize('inventory.categories_view');

        $canManage = $request->user()?->can('inventory.categories_manage') ?? false;

        $query = InventoryCategory::query()
            ->withCount('items')
            ->orderBy('name');

        return DataTables::eloquent($query)
            ->filterColumn('name', fn ($q, $k) => $q->where(function ($q) use ($k): void {
                $q->where('name', 'like', "%{$k}%")->orWhere('code', 'like', "%{$k}%");
            }))
            ->addColumn('code_badge', fn (InventoryCategory $c): string => '<span class="font-mono text-xs font-semibold text-primary">'.e($c->code).'</span>')
            ->editColumn('name', fn (InventoryCategory $c): string => '<span class="font-semibold text-foreground">'.e($c->name).'</span>'
                .($c->description ? '<div class="text-[11px] text-muted-foreground">'.e($c->description).'</div>' : ''))
            ->addColumn('handling', fn (InventoryCategory $c): string => $c->track_individually
                    ? '<span class="inline-flex items-center rounded px-1.5 py-0.5 text-[11px] font-semibold bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300">Individual</span>'
                    : '<span class="inline-flex items-center rounded px-1.5 py-0.5 text-[11px] font-semibold bg-muted text-muted-foreground">Quantity</span>')
            ->editColumn('items_count', fn (InventoryCategory $c): string => '<span class="font-mono text-xs font-semibold">'.e((string) ($c->items_count ?? 0)).'</span>')
            ->addColumn('status_badge', fn (InventoryCategory $c): string => DataTableHtml::badge($c->is_active ? 'Active' : 'Inactive', $c->is_active ? 'green' : 'neutral'))
            ->addColumn('actions', function (InventoryCategory $c) use ($canManage): string {
                if (! $canManage) {
                    return '—';
                }

                return '<div class="flex justify-end gap-1.5">'
                    .'<button type="button" data-action="edit" data-id="'.$c->id.'" class="rounded border border-border px-2 py-1 text-xs font-medium hover:bg-muted">Edit</button>'
                    .'<button type="button" data-action="delete" data-id="'.$c->id.'" data-name="'.e($c->name).'" class="rounded border border-border px-2 py-1 text-xs font-medium text-destructive hover:bg-destructive/10">Delete</button>'
                    .'</div>';
            })
            ->rawColumns(['code_badge', 'name', 'handling', 'items_count', 'status_badge', 'actions'])
            ->only(['id', 'code_badge', 'name', 'handling', 'items_count', 'status_badge', 'actions'])
            ->toJson();
    }

    public function store(StoreInventoryCategoryRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $validated['is_active'] = $request->boolean('is_active', true);

        $category = InventoryCategory::create($validated);

        return response()->json([
            'message' => "Category [{$category->name}] created successfully.",
            'category' => $this->serializeCategory($category->loadCount('items')),
        ], HttpResponse::HTTP_CREATED);
    }

    public function show(InventoryCategory $category): JsonResponse
    {
        Gate::authorize('inventory.categories_view');

        return response()->json([
            'category' => $this->serializeCategory($category->loadCount('items')),
        ]);
    }

    public function update(StoreInventoryCategoryRequest $request, InventoryCategory $category): JsonResponse
    {
        $validated = $request->validated();
        $validated['is_active'] = $request->boolean('is_active', true);

        $category->update($validated);

        return response()->json([
            'message' => "Category [{$category->name}] updated successfully.",
            'category' => $this->serializeCategory($category->loadCount('items')),
        ]);
    }

    public function destroy(InventoryCategory $category): JsonResponse
    {
        Gate::authorize('inventory.categories_manage');

        if ($category->items()->exists()) {
            return response()->json([
                'message' => "Cannot delete [{$category->name}] because it has linked inventory items.",
            ], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $name = $category->name;
        $category->delete();

        return response()->json(['message' => "Category [{$name}] deleted."]);
    }

    private function query(Request $request): Builder
    {
        $query = InventoryCategory::query()
            ->withCount('items')
            ->orderBy('name');

        $search = $this->tableSearch($request);

        if ($search !== null) {
            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    private function tableSearch(Request $request): ?string
    {
        $search = $request->input('search');

        if (is_array($search)) {
            $search = $search['value'] ?? null;
        }

        return is_string($search) && trim($search) !== '' ? trim($search) : null;
    }

    /** @param  Collection<int, InventoryCategory>  $categories */
    private function serializeCategories(Collection $categories): array
    {
        return $categories->map(fn (InventoryCategory $category): array => $this->serializeCategory($category))->all();
    }

    /** @return array<string, mixed> */
    private function serializeCategory(InventoryCategory $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'code' => $category->code,
            'created_at' => $category->created_at?->toDateString(),
            'track_individually' => $category->track_individually,
            'handling' => $category->track_individually ? 'Individual' : 'Quantity-based',
            'items_count' => $category->items_count ?? $category->items()->count(),
            'description' => $category->description,
            'is_active' => $category->is_active,
        ];
    }
}
