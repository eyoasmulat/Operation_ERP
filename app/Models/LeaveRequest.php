<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasPlainDates;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A leave request. Access is decided through the EMPLOYEE record it belongs to
 * (see LeaveRequestPolicy and LeaveRequestController): pass $request->employee
 * to the leave.* permissions, never the request itself.
 */
#[Fillable([
    'employee_profile_id',
    'leave_type_id',
    'start_date',
    'end_date',
    'actual_return_date',
    'is_half_day',
    'days',
    'reason',
    'attachment_path',
    'attachment_original_name',
    'status',
    'requested_by',
    'reviewed_by',
    'reviewed_at',
    'review_comment',
])]
class LeaveRequest extends Model
{
    use Audited;
    use HasPlainDates;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    /** Statuses that hold days against the balance and block overlapping requests. */
    public const COMMITTED = [self::PENDING, self::APPROVED];

    protected function casts(): array
    {
        return [
            'is_half_day' => 'boolean',
            'days' => 'float',
            'reviewed_at' => 'datetime',
        ];
    }

    protected function startDate(): Attribute
    {
        return $this->plainDate();
    }

    protected function endDate(): Attribute
    {
        return $this->plainDate();
    }

    protected function actualReturnDate(): Attribute
    {
        return $this->plainDate();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'employee_profile_id')->withTrashed();
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(LeaveRequestEvent::class)->orderBy('id');
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function hasAttachment(): bool
    {
        return $this->attachment_path !== null && $this->attachment_path !== '';
    }

    /**
     * A leave reason or the name of an uploaded certificate can reveal medical or personal information.
     *
     * @return list<string>
     */
    protected function auditExcept(): array
    {
        return ['reason', 'attachment_path', 'attachment_original_name'];
    }
}
