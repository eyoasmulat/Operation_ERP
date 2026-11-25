<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Database\Factories\FinanceCostCenterFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FinanceCostCenter extends Model
{
    use Audited;

    /** @use HasFactory<FinanceCostCenterFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'organizational_unit_id',
        'project_id',
        'manager_user_id',
        'annual_budget',
        'currency',
        'is_active',
        'description',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'annual_budget' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class)->withTrashed();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function budgets(): HasMany
    {
        return $this->hasMany(FinanceCostCenterBudget::class, 'cost_center_id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
