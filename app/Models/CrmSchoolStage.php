<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CrmSchoolStage extends Model
{
    use Audited;

    protected $table = 'crm_school_stages';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'default_due_days',
        'position',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'default_due_days' => 'integer',
            'position' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<CrmSchoolChecklistTemplate, $this>
     */
    public function templates(): HasMany
    {
        return $this->hasMany(CrmSchoolChecklistTemplate::class, 'stage_id')
            ->orderBy('position')
            ->orderBy('id');
    }

    /**
     * @return HasMany<CrmSchoolChecklistTemplate, $this>
     */
    public function activeTemplates(): HasMany
    {
        return $this->hasMany(CrmSchoolChecklistTemplate::class, 'stage_id')
            ->where('is_active', true)
            ->orderBy('position')
            ->orderBy('id');
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('position')->orderBy('id');
    }
}
