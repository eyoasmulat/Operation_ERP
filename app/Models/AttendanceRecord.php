<?php

namespace App\Models;

use App\Models\Concerns\HasPlainDates;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One employee's attendance for one working date. Access is decided through the
 * EMPLOYEE record it belongs to: pass $record->employee to the attendance.*
 * permissions, never the record itself.
 */
#[Fillable(['employee_profile_id', 'work_date', 'check_in_at', 'check_out_at', 'status', 'source', 'note', 'recorded_by'])]
class AttendanceRecord extends Model
{
    use HasPlainDates;

    public const SOURCE_CLOCK = 'clock';

    public const SOURCE_MANUAL = 'manual';

    protected function casts(): array
    {
        return [
            'check_in_at' => 'datetime',
            'check_out_at' => 'datetime',
        ];
    }

    protected function workDate(): Attribute
    {
        return $this->plainDate();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'employee_profile_id')->withTrashed();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(AttendanceAdjustment::class)->orderBy('id');
    }

    /** Minutes between check-in and check-out; null while either is missing. */
    public function workedMinutes(): ?int
    {
        if ($this->check_in_at === null || $this->check_out_at === null) {
            return null;
        }

        return max(0, (int) $this->check_in_at->diffInMinutes($this->check_out_at, true));
    }
}
