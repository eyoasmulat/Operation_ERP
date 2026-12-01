<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreInventoryCategoryRequest;
use App\Models\InventoryCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class InventoryCategoryController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('inventory.categories_view');

        $categories = $this->query($request)->get();
        $serialized = $this->serializeCategories($categories);

        if ($request->wantsJson()) {
            return response()->json(['categories' => $serialized]);
        }

        return Inertia::render('inventory/categories/index', [
            'categories' => $serialized,
            'stats' => [
                ['label' => 'Total categories', 'value' => $categories->count()],
                ['label' => 'Individual', 'value' => $categories->where('track_individually', true)->count()],
                ['label' => 'Quantity-based', 'value' => $categories->where('track_individually', false)->count()],
                ['label' => 'Inactive', 'value' => $categories->where('is_active', false)->count()],
            ],
            'can' => [
                'manage' => $request->user()?->can('inventory.categories_manage') ?? false,
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize('inventory.categories_view');

        return response()->json([
            'categories' => $this->serializeCategories($this->query($request)->get()),
        ]);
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
