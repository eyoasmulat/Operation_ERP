<?php

namespace App\Services\Hr;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * "Today", "working day" and "late" according to the company's working timezone
 * and week (config/hr.php). Stored timestamps stay in the application timezone;
 * this class only decides which calendar day a moment belongs to.
 *
 * There is no public-holiday calendar yet: every configured working weekday counts.
 */
final class WorkCalendar
{
    public function timezone(): string
    {
        return (string) config('hr.timezone', config('app.timezone'));
    }

    /** The current moment expressed in the company timezone. */
    public function localNow(): Carbon
    {
        return now()->copy()->setTimezone($this->timezone());
    }

    /** Today's date (Y-m-d) in the company timezone. */
    public function today(): string
    {
        return $this->localNow()->toDateString();
    }

    public function isWorkingDay(CarbonInterface $date): bool
    {
        $days = array_map('intval', (array) config('hr.working_days', [1, 2, 3, 4, 5]));

        return in_array($date->dayOfWeekIso, $days, true);
    }

    /** Number of working days from $from to $to, both included. */
    public function workingDays(CarbonInterface $from, CarbonInterface $to): int
    {
        $cursor = Carbon::parse($from->toDateString())->startOfDay();
        $end = Carbon::parse($to->toDateString())->startOfDay();
        $count = 0;

        while ($cursor->lte($end)) {
            if ($this->isWorkingDay($cursor)) {
                $count++;
            }

            $cursor = $cursor->copy()->addDay();
        }

        return $count;
    }

    /** Whether a check-in moment is later than the start of work plus the grace period. */
    public function isLate(CarbonInterface $checkIn): bool
    {
        $local = Carbon::instance($checkIn)->setTimezone($this->timezone());

        $threshold = $local->copy()
            ->setTimeFromTimeString((string) config('hr.attendance.work_start', '08:30'))
            ->addMinutes((int) config('hr.attendance.late_grace_minutes', 15));

        return $local->gt($threshold);
    }
}
