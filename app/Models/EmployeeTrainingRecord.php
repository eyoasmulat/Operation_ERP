<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['employee_profile_id', 'kind', 'title', 'provider', 'completed_on', 'expires_on', 'notes', 'created_by'])]
class EmployeeTrainingRecord extends Model
{
    use SoftDeletes;

    public const KINDS = ['training', 'qualification'];

    protected function casts(): array
    {
        return ['completed_on' => 'date', 'expires_on' => 'date'];
    }
}
