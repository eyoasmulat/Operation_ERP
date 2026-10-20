<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One break inside an attendance record. An open break (no end) is evidence of something to review, never guessed. */
#[Fillable(['attendance_record_id', 'started_at', 'ended_at', 'recorded_by'])]
class AttendanceBreak extends Model
{
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'attendance_record_id');
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null;
    }

    /** Seconds between start and end; null while the break is open. */
    public function seconds(): ?int
    {
        if ($this->ended_at === null) {
            return null;
        }

        return max(0, (int) $this->started_at->diffInSeconds($this->ended_at, true));
    }
}
