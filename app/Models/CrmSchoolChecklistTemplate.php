<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmSchoolChecklistTemplate extends Model
{
    use Audited;

    protected $table = 'crm_school_checklist_templates';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'stage_id',
        'group_name',
        'title',
        'default_due_days',
        'default_remind_days',
        'position',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'default_due_days' => 'integer',
            'default_remind_days' => 'integer',
            'position' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<CrmSchoolStage, $this>
     */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(CrmSchoolStage::class, 'stage_id');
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
