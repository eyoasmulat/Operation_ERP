<?php

namespace App\Services\Hr;

use App\Models\Holiday;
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

    public function isHoliday(CarbonInterface $date): bool
    {
        return Holiday::query()->where('date', $date->toDateString())->exists();
    }

    public function isWorkingDay(CarbonInterface $date): bool
    {
        return $this->isConfiguredWeekday($date) && ! $this->isHoliday($date);
    }

    /** Number of working days from $from to $to, both included (weekends and holidays skipped). */
    public function workingDays(CarbonInterface $from, CarbonInterface $to): int
    {
        $cursor = Carbon::parse($from->toDateString())->startOfDay();
        $end = Carbon::parse($to->toDateString())->startOfDay();
        $holidays = $this->holidayDatesBetween($cursor, $end);
        $count = 0;

        while ($cursor->lte($end)) {
            if ($this->isConfiguredWeekday($cursor) && ! isset($holidays[$cursor->toDateString()])) {
                $count++;
            }

            $cursor = $cursor->copy()->addDay();
        }

        return $count;
    }

    /** Number of calendar days from $from to $to, both included. */
    public function calendarDays(CarbonInterface $from, CarbonInterface $to): int
    {
        $start = Carbon::parse($from->toDateString())->startOfDay();
        $end = Carbon::parse($to->toDateString())->startOfDay();

        if ($end->lt($start)) {
            return 0;
        }

        return (int) $start->diffInDays($end) + 1;
    }

    private function isConfiguredWeekday(CarbonInterface $date): bool
    {
        $days = array_map('intval', (array) config('hr.working_days', [1, 2, 3, 4, 5]));

        return in_array($date->dayOfWeekIso, $days, true);
    }

    /**
     * @return array<string, true>
     */
    private function holidayDatesBetween(CarbonInterface $from, CarbonInterface $to): array
    {
        return Holiday::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->pluck('date')
            ->mapWithKeys(fn ($date) => [
                ($date instanceof CarbonInterface ? $date->toDateString() : (string) $date) => true,
            ])
            ->all();
    }
}
