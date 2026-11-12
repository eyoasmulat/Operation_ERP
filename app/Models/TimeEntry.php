<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasPlainDates;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'timesheet_id', 'user_id', 'project_id', 'task_id',
    'entry_date', 'hours', 'description', 'is_billable',
])]
class TimeEntry extends Model
{
    use Audited, HasFactory, HasPlainDates;

    protected function casts(): array
    {
        return [
            'hours' => 'decimal:2',
            'is_billable' => 'boolean',
        ];
    }

    protected function entryDate(): Attribute
    {
        return $this->plainDate();
    }

    public function timesheet(): BelongsTo
    {
        return $this->belongsTo(Timesheet::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
