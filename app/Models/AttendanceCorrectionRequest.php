<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A proposed change to an attendance record that someone else decides on. Nothing about the record
 * changes until approval, and approval applies it through AttendanceService (which keeps the history).
 *
 * This is the single place the future Workflow Engine hooks into: its approval stage only needs to
 * call AttendanceCorrectionService::approve() / reject().
 */
#[Fillable(['attendance_record_id', 'requested_by', 'proposed', 'reason', 'status', 'reviewed_by', 'reviewed_at', 'review_note', 'applied_at', 'attendance_adjustment_id'])]
class AttendanceCorrectionRequest extends Model
{
    use Audited;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    protected function casts(): array
    {
        return [
            'proposed' => 'array',
            'reviewed_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    /** Only requests about records of people the actor may see attendance for. */
    public function scopeVisibleTo(Builder $query, User $actor): Builder
    {
        return $query->whereHas('record', fn (Builder $record) => $record->whereHas('employee', fn (Builder $employee) => $employee->withTrashed()->accessibleBy($actor, 'attendance.view')));
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'attendance_record_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(AttendanceAdjustment::class, 'attendance_adjustment_id');
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }
}
