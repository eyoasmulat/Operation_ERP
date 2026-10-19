<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['parent_id', 'name', 'code', 'type', 'is_active'])]
class OrganizationalUnit extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(OrganizationalMembership::class);
    }

    /**
     * The given unit ids plus every unit below them. Cycle-safe.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public static function expandWithDescendants(array $ids): array
    {
        $all = array_values(array_unique(array_map('intval', $ids)));
        $frontier = $all;

        while ($frontier !== []) {
            $children = static::query()->whereIn('parent_id', $frontier)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $frontier = array_values(array_diff($children, $all));
            $all = [...$all, ...$frontier];
        }

        return $all;
    }
}
