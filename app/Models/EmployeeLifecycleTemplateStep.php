<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'employee_lifecycle_template_id',
    'title',
    'is_required',
    'position',
])]
class EmployeeLifecycleTemplateStep extends Model
{
    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'position' => 'integer',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(EmployeeLifecycleTemplate::class, 'employee_lifecycle_template_id');
    }
}
