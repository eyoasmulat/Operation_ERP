<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class PipelineStage extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'sort_order',
        'win_probability',
        'color',
        'is_won',
        'is_lost',
        'is_active',
    ];

    /**
     * @return HasMany<Opportunity, $this>
     */
    public function opportunities(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Opportunity::class, 'pipeline_stage_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'win_probability' => 'integer',
            'is_won' => 'boolean',
            'is_lost' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<PipelineStage, $this>
     */
    public function allowedNextStages(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'pipeline_stage_transitions',
            'from_stage_id',
            'to_stage_id',
        );
    }
}
