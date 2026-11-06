<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmUserCapacity extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'is_available',
        'max_active_leads',
        'eligible_sources_json',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_available' => 'boolean',
            'max_active_leads' => 'integer',
            'eligible_sources_json' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
