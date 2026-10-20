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
 *
 * schedule_snapshot holds the working hours that applied when the record was made. Lateness and early
 * departure are always judged against that copy, so editing a schedule later never rewrites history.
 * Records from before schedules existed have no snapshot (and no lateness figures).
 */
#[Fillable(['employee_profile_id', 'work_date', 'check_in_at', 'check_out_at', 'status', 'source', 'note', 'recorded_by', 'work_schedule_id', 'schedule_snapshot', 'late_minutes', 'early_departure_minutes'])]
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
            'schedule_snapshot' => 'array',
            'late_minutes' => 'integer',
            'early_departure_minutes' => 'integer',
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

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(WorkSchedule::class, 'work_schedule_id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(AttendanceAdjustment::class)->orderBy('id');
    }

    public function breaks(): HasMany
    {
        return $this->hasMany(AttendanceBreak::class)->orderBy('started_at')->orderBy('id');
    }

    public function correctionRequests(): HasMany
    {
        return $this->hasMany(AttendanceCorrectionRequest::class)->orderByDesc('id');
    }

    public function openBreak(): ?AttendanceBreak
    {
        return $this->breaks->first(fn (AttendanceBreak $break) => $break->isOpen());
    }

    /** Minutes of completed breaks. An open break is not counted: its end is unknown. */
    public function breakMinutes(): int
    {
        $seconds = $this->breaks->sum(fn (AttendanceBreak $break) => $break->seconds() ?? 0);

        return intdiv((int) $seconds, 60);
    }

    /** Minutes between check-in and check-out, breaks included; null while either is missing. */
    public function grossMinutes(): ?int
    {
        if ($this->check_in_at === null || $this->check_out_at === null) {
            return null;
        }

        return max(0, (int) $this->check_in_at->diffInMinutes($this->check_out_at, true));
    }

    /** Recorded working time: gross minutes minus completed breaks; null while a punch is missing. */
    public function workedMinutes(): ?int
    {
        $gross = $this->grossMinutes();

        return $gross === null ? null : max(0, $gross - $this->breakMinutes());
    }
}
