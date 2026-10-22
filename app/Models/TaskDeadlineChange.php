<?php

namespace App\Models;

use App\Models\Concerns\HasPlainDates;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['task_id', 'from_date', 'to_date', 'reason', 'status', 'requested_by', 'decided_by', 'decided_at', 'decision_note'])]
class TaskDeadlineChange extends Model
{
    use HasPlainDates;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    protected function fromDate(): Attribute
    {
        return $this->plainDate();
    }

    protected function toDate(): Attribute
    {
        return $this->plainDate();
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
