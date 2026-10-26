<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'description', 'sort_order', 'is_active', 'applies_to_self'])]
class PerformanceCriterion extends Model
{
    use Audited;

    protected $table = 'performance_criteria';

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'applies_to_self' => 'boolean'];
    }
}
