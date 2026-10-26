<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['type', 'from_key', 'to_key', 'required_fields', 'required_permission'])]
class StatusTransition extends Model
{
    use Audited;

    protected $table = 'status_transitions';

    protected function casts(): array
    {
        return ['required_fields' => 'array'];
    }
}
