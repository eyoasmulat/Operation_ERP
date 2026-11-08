<?php

namespace App\Services\Crm;

use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class ProductTableQuery
{
    /**
     * @return Builder<Product>
     */
    public function baseQuery(User $user): Builder
    {
        return Product::query()->latest('products.id');
    }

    /**
     * @param  Builder<Product>  $query
     * @param  array{
     *     status?: ?string,
     * }  $filters
     * @return Builder<Product>
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        if (($filters['status'] ?? null) === 'active') {
            $query->where('products.is_active', true);
        } elseif (($filters['status'] ?? null) === 'inactive') {
            $query->where('products.is_active', false);
        }

        return $query;
    }

    /**
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function applySearch(Builder $query, ?string $search): Builder
    {
        if (! filled($search)) {
            return $query;
        }

        $like = '%'.Str::lower(trim($search)).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw('LOWER(products.name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(products.sku) LIKE ?', [$like])
                ->orWhereRaw('LOWER(products.description) LIKE ?', [$like]);
        });
    }

    /**
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'desc'): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';

        return match ($column) {
            'name' => $query->orderBy('products.name', $direction),
            'type' => $query->orderBy('products.type', $direction),
            'price' => $query->orderBy('products.unit_price', $direction),
            'status' => $query->orderBy('products.is_active', $direction),
            default => $query->latest('products.id'),
        };
    }
}
