<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['employee_profile_id', 'category', 'title', 'path', 'original_name', 'size', 'expires_on', 'uploaded_by'])]
#[Hidden(['path'])]
class EmployeeDocument extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['expires_on' => 'date'];
    }
}
