<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasPlainDates;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'meeting_id', 'title', 'notes', 'owner_user_id', 'due_date', 'status', 'task_id', 'sort_order',
])]
class MeetingActionItem extends Model
{
    use Audited;
    use HasPlainDates;

    protected function dueDate(): Attribute
    {
        return $this->plainDate();
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, (array) config('meetings.action_item_terminal', []), true);
    }
}
