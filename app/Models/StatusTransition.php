<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'type', 'from_key', 'to_key', 'required_fields', 'required_permission',
    'conditions', 'notify_targets', 'escalate_after_hours', 'escalate_targets', 'actions',
])]
class StatusTransition extends Model
{
    use Audited;

    protected $table = 'status_transitions';

    protected function casts(): array
    {
        return [
            'required_fields' => 'array',
            'conditions' => 'array',
            'notify_targets' => 'array',
            'escalate_targets' => 'array',
            'actions' => 'array',
            'escalate_after_hours' => 'integer',
        ];
    }
}
