<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_lifecycle_case_id', 'title', 'is_required', 'completed_at', 'completed_by'])]
class EmployeeLifecycleStep extends Model
{
    protected function casts(): array
    {
        return ['is_required' => 'boolean', 'completed_at' => 'datetime'];
    }

    public function lifecycleCase(): BelongsTo
    {
        return $this->belongsTo(EmployeeLifecycleCase::class, 'employee_lifecycle_case_id');
    }
}
