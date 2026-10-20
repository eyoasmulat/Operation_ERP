<?php

namespace App\Services\Attendance;

use App\Models\AttendanceBreak;
use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceRecord;
use App\Services\Hr\WorkCalendar;
use Carbon\CarbonInterface;

/**
 * Works out what is wrong or worth a look in an attendance record. Exceptions are DERIVED from the
 * stored evidence every time they are asked for: nothing is stored, so nothing can drift, and the
 * original punches are never altered to make an exception go away. An exception disappears only when
 * the evidence itself is corrected through the normal, audited correction path.
 *
 * Not covered yet: a working day with no record at all (needs leave reconciliation, which is Leave
 * Management's job) - see "Remaining gaps" in the hand-over notes.
 */
final class AttendanceExceptionDetector
{
    public const MISSING_CLOCK_IN = 'missing_clock_in';

    public const MISSING_CLOCK_OUT = 'missing_clock_out';

    public const INCOMPLETE_BREAK = 'incomplete_break';

    public const INVALID_SEQUENCE = 'invalid_sequence';

    public const LATE = 'late';

    public const EARLY_DEPARTURE = 'early_departure';

    public const CORRECTION_PENDING = 'correction_pending';

    /** Exceptions that make a record need someone's review (lateness and early departure are informational). */
    private const NEEDS_REVIEW = [
        self::MISSING_CLOCK_IN,
        self::MISSING_CLOCK_OUT,
        self::INCOMPLETE_BREAK,
        self::INVALID_SEQUENCE,
        self::CORRECTION_PENDING,
    ];

    public function __construct(
        private readonly AttendanceCalculator $calculator,
        private readonly WorkCalendar $calendar,
    ) {}

    /**
     * @return array<string, string> code => label
     */
    public static function labels(): array
    {
        return [
            self::MISSING_CLOCK_IN => 'Missing clock-in',
            self::MISSING_CLOCK_OUT => 'Missing clock-out',
            self::INCOMPLETE_BREAK => 'Incomplete break',
            self::INVALID_SEQUENCE => 'Invalid sequence',
            self::LATE => 'Late arrival',
            self::EARLY_DEPARTURE => 'Early departure',
            self::CORRECTION_PENDING => 'Correction pending',
        ];
    }

    /**
     * @return list<string>
     */
    public function detect(AttendanceRecord $record, ?CarbonInterface $now = null): array
    {
        $now ??= now();
        $record->loadMissing(['breaks', 'correctionRequests']);

        $found = [];
        $in = $record->check_in_at;
        $out = $record->check_out_at;
        $shiftOver = $this->shiftIsOver($record, $now);

        if ($in === null && ($out !== null || in_array($record->status, ['present', 'late', 'half_day', 'remote'], true))) {
            $found[] = self::MISSING_CLOCK_IN;
        }

        if ($in !== null && $out === null && $shiftOver) {
            $found[] = self::MISSING_CLOCK_OUT;
        }

        if ($record->breaks->contains(fn (AttendanceBreak $b) => $b->isOpen()) && ($out !== null || $shiftOver)) {
            $found[] = self::INCOMPLETE_BREAK;
        }

        if ($this->hasInvalidSequence($record)) {
            $found[] = self::INVALID_SEQUENCE;
        }

        if (($record->late_minutes ?? 0) > 0) {
            $found[] = self::LATE;
        }

        if (($record->early_departure_minutes ?? 0) > 0) {
            $found[] = self::EARLY_DEPARTURE;
        }

        if ($record->correctionRequests->contains(fn (AttendanceCorrectionRequest $r) => $r->isPending())) {
            $found[] = self::CORRECTION_PENDING;
        }

        return $found;
    }

    /**
     * @param  list<string>  $codes
     */
    public function needsReview(array $codes): bool
    {
        return array_intersect($codes, self::NEEDS_REVIEW) !== [];
    }

    private function shiftIsOver(AttendanceRecord $record, CarbonInterface $now): bool
    {
        $date = $record->work_date->toDateString();
        $schedule = $record->schedule_snapshot;

        if ($schedule !== null) {
            return $this->calculator->shiftHasEnded($date, $schedule, $now);
        }

        // Records from before schedules existed: the day is over once the company's date has moved on.
        return $date < $this->calendar->today();
    }

    private function hasInvalidSequence(AttendanceRecord $record): bool
    {
        $in = $record->check_in_at;
        $out = $record->check_out_at;

        if ($in !== null && $out !== null && $out->lte($in)) {
            return true;
        }

        $previousEnd = null;

        foreach ($record->breaks as $break) {
            if ($break->ended_at !== null && $break->ended_at->lt($break->started_at)) {
                return true;
            }

            if ($in === null || $break->started_at->lt($in)) {
                return true;
            }

            if ($out !== null && ($break->started_at->gt($out) || ($break->ended_at !== null && $break->ended_at->gt($out)))) {
                return true;
            }

            if ($previousEnd !== null && $break->started_at->lt($previousEnd)) {
                return true;
            }

            $previousEnd = $break->ended_at ?? $break->started_at;
        }

        return false;
    }
}
