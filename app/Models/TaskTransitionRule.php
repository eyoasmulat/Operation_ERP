<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaskTransitionRule extends Model
{
    protected $table = 'status_transitions';

    protected function casts(): array
    {
        return ['required_fields' => 'array'];
    }
}
