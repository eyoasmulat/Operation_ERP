<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class CrmListQuery
{
    /**
     * @param  Builder<*>  $query
     * @param  list<string>  $searchColumns
     * @param  array<string, string>  $sortable
     * @return Builder<*>
     */
    public static function apply(
        Builder $query,
        Request $request,
        array $searchColumns,
        array $sortable,
        string $defaultSort,
        string $defaultDirection = 'desc',
        string $statusColumn = 'status',
    ): Builder {
        $search = trim((string) $request->query('search', ''));

        if ($search !== '') {
            $query->where(function (Builder $builder) use ($search, $searchColumns) {
                foreach ($searchColumns as $column) {
                    $builder->orWhere($column, 'like', '%'.$search.'%');
                }
            });
        }

        $status = $request->query('status');

        if (filled($status) && $status !== 'all') {
            $query->where($statusColumn, $status);
        }

        $sort = (string) $request->query('sort', $defaultSort);
        $direction = strtolower((string) $request->query('direction', $defaultDirection)) === 'asc' ? 'asc' : 'desc';

        if (! array_key_exists($sort, $sortable)) {
            $sort = $defaultSort;
        }

        return $query->orderBy($sortable[$sort], $direction);
    }
}
