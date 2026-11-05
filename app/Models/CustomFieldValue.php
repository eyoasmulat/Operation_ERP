<?php

namespace App\Models;

use App\Enums\CrmEntityType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomFieldValue extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'definition_id',
        'entity_type',
        'entity_id',
        'value_text',
        'value_number',
        'value_date',
        'value_boolean',
        'option_id',
        'value_json',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entity_type' => CrmEntityType::class,
            'value_number' => 'decimal:4',
            'value_date' => 'date',
            'value_boolean' => 'boolean',
            'option_id' => 'integer',
            'value_json' => 'array',
        ];
    }

    /**
     * @return BelongsTo<CustomFieldDefinition, $this>
     */
    public function definition(): BelongsTo
    {
        return $this->belongsTo(CustomFieldDefinition::class, 'definition_id');
    }

    /**
     * @return BelongsTo<CustomFieldOption, $this>
     */
    public function option(): BelongsTo
    {
        return $this->belongsTo(CustomFieldOption::class, 'option_id');
    }
}
