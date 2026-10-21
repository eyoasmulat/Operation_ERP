<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class DataTableOrder
{
    public static function byRelation(BelongsTo $relation, string $column): Builder
    {
        return DB::table($relation->getRelated()->getTable())
            ->select($column)
            ->whereColumn($relation->getQualifiedOwnerKeyName(), $relation->getQualifiedForeignKeyName());
    }
}
