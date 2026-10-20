<?php

namespace App\Services\Hr;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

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
}
