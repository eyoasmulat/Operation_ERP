<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A reusable onboarding or offboarding checklist. Configuration, not code:
 * administrators create and change these. Templates are deactivated, never deleted.
 */
#[Fillable([
    'type',
    'name',
    'code',
    'description',
    'is_active',
    'is_default',
])]
class EmployeeLifecycleTemplate extends Model
{
    use Audited;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    public function steps(): HasMany
    {
        return $this->hasMany(EmployeeLifecycleTemplateStep::class)
            ->orderBy('position')
            ->orderBy('id');
    }

    public function cases(): HasMany
    {
        return $this->hasMany(EmployeeLifecycleCase::class);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }
}
