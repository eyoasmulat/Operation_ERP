<?php

namespace App\Models;

use App\Enums\CrmEntityType;
use App\Enums\CustomFieldType;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomFieldDefinition extends Model
{
    use Audited;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'entity_type',
        'name',
        'key',
        'field_type',
        'is_required',
        'is_active',
        'sort_order',
        'is_searchable',
        'validation_rules',
        'created_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entity_type' => CrmEntityType::class,
            'field_type' => CustomFieldType::class,
            'is_required' => 'boolean',
            'is_active' => 'boolean',
            'is_searchable' => 'boolean',
            'validation_rules' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * @return HasMany<CustomFieldOption, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(CustomFieldOption::class, 'definition_id')->orderBy('sort_order');
    }

    /**
     * @return HasMany<CustomFieldValue, $this>
     */
    public function values(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class, 'definition_id');
    }
}
