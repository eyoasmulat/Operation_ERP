<?php

namespace App\Services\Tickets;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

final class BusinessHoursCalculator
{
    /**
     * Add business hours to a timestamp according to configured working days, start/end times, and holidays.
     *
     * @param  array<string, mixed>|null  $config
     */
    public function addBusinessHours(CarbonInterface $start, int $hours, ?array $config = null): Carbon
    {
        if ($hours <= 0) {
            return Carbon::instance($start);
        }

        $cfg = $config ?? (array) config('tickets.business_hours', []);
        $timezone = (string) ($cfg['timezone'] ?? config('app.timezone', 'UTC'));
        $workdays = array_map('intval', (array) ($cfg['workdays'] ?? [1, 2, 3, 4, 5]));
        $startTime = (string) ($cfg['start'] ?? '08:30');
        $endTime = (string) ($cfg['end'] ?? '17:30');
        $holidays = array_map('strval', (array) ($cfg['holidays'] ?? []));

        [$startHour, $startMinute] = $this->parseTime($startTime, 8, 30);
        [$endHour, $endMinute] = $this->parseTime($endTime, 17, 30);

        $originalTimezone = $start->getTimezone();
        $cursor = Carbon::instance($start)->setTimezone($timezone);
        $remainingMinutes = $hours * 60;

        $guard = 0;
        while ($remainingMinutes > 0 && $guard < 3660) {
            $guard++;

            if (! $this->isWorkingDay($cursor, $workdays, $holidays)) {
                $cursor = $cursor->copy()->addDay()->setTime($startHour, $startMinute, 0);

                continue;
            }

            $dayStart = $cursor->copy()->setTime($startHour, $startMinute, 0);
            $dayEnd = $cursor->copy()->setTime($endHour, $endMinute, 0);

            if ($dayEnd->lessThanOrEqualTo($dayStart)) {
                return Carbon::instance($start)->addHours($hours);
            }

            if ($cursor->lessThan($dayStart)) {
                $cursor = $dayStart;
            }

            if ($cursor->greaterThanOrEqualTo($dayEnd)) {
                $cursor = $cursor->copy()->addDay()->setTime($startHour, $startMinute, 0);

                continue;
            }

            $availableMinutes = (int) $cursor->diffInMinutes($dayEnd, false);
            if ($availableMinutes <= 0) {
                $cursor = $cursor->copy()->addDay()->setTime($startHour, $startMinute, 0);

                continue;
            }

            if ($remainingMinutes <= $availableMinutes) {
                $cursor = $cursor->copy()->addMinutes($remainingMinutes);
                $remainingMinutes = 0;
            } else {
                $remainingMinutes -= $availableMinutes;
                $cursor = $cursor->copy()->addDay()->setTime($startHour, $startMinute, 0);
            }
        }

        return $cursor->setTimezone($originalTimezone);
    }

    /**
     * @param  list<int>  $workdays
     * @param  list<string>  $holidays
     */
    private function isWorkingDay(Carbon $date, array $workdays, array $holidays): bool
    {
        if (! in_array($date->dayOfWeekIso, $workdays, true)) {
            return false;
        }

        return ! in_array($date->toDateString(), $holidays, true);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function parseTime(string $time, int $defaultHour, int $defaultMinute): array
    {
        $parts = explode(':', trim($time));
        if (count($parts) < 2) {
            return [$defaultHour, $defaultMinute];
        }

        return [(int) $parts[0], (int) $parts[1]];
    }
}
