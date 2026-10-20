<?php

namespace App\Services\Attendance;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * The attendance rules, as pure functions of a schedule SNAPSHOT (the array stored on a record, see
 * WorkSchedule::snapshot()) and timestamps. It reads no configuration and no database: the working
 * hours always come in as arguments, so they can only ever come from the database.
 *
 * Rules:
 * - A shift belongs to the date it STARTS on, in the schedule's timezone ("work date").
 * - Overnight: end_time earlier than or equal to start_time means the shift ends the next day. A moment
 *   in the early hours before that end belongs to the previous day's shift when that day is a working day.
 * - Late: the check-in is later than start + grace. Late minutes count from the scheduled START
 *   (arrive 08:46 for 08:30 + 15 minutes grace = 16 minutes late). Inside the grace period: not late.
 * - Early departure: the check-out is before the scheduled end. No grace period applies.
 * - Lateness and early departure are only judged on the schedule's working days.
 */
final class AttendanceCalculator
{
    /**
     * @param  array<string, mixed>  $schedule
     */
    public function localize(CarbonInterface $moment, array $schedule): Carbon
    {
        return Carbon::instance($moment)->setTimezone((string) $schedule['timezone']);
    }

    /**
     * @param  array<string, mixed>  $schedule
     */
    public function crossesMidnight(array $schedule): bool
    {
        return (string) $schedule['end_time'] <= (string) $schedule['start_time'];
    }

    /**
     * @param  array<string, mixed>  $schedule
     */
    public function isWorkingDay(string $workDate, array $schedule): bool
    {
        $days = array_map('intval', (array) ($schedule['working_days'] ?? []));

        return in_array(Carbon::parse($workDate)->dayOfWeekIso, $days, true);
    }

    /**
     * The work date (Y-m-d) the moment belongs to.
     *
     * @param  array<string, mixed>  $schedule
     */
    public function workDateFor(CarbonInterface $moment, array $schedule): string
    {
        $local = $this->localize($moment, $schedule);

        if ($this->crossesMidnight($schedule) && $local->format('H:i') < (string) $schedule['end_time']) {
            $previous = $local->copy()->subDay()->toDateString();

            if ($this->isWorkingDay($previous, $schedule)) {
                return $previous;
            }
        }

        return $local->toDateString();
    }

    /**
     * @param  array<string, mixed>  $schedule
     */
    public function shiftStart(string $workDate, array $schedule): Carbon
    {
        return Carbon::parse("{$workDate} {$schedule['start_time']}", (string) $schedule['timezone']);
    }

    /**
     * @param  array<string, mixed>  $schedule
     */
    public function shiftEnd(string $workDate, array $schedule): Carbon
    {
        $end = Carbon::parse("{$workDate} {$schedule['end_time']}", (string) $schedule['timezone']);

        return $this->crossesMidnight($schedule) ? $end->addDay() : $end;
    }

    /**
     * Minutes late, 0 when on time or inside the grace period.
     *
     * @param  array<string, mixed>  $schedule
     */
    public function lateMinutes(CarbonInterface $checkIn, string $workDate, array $schedule): int
    {
        if (! $this->isWorkingDay($workDate, $schedule)) {
            return 0;
        }

        $start = $this->shiftStart($workDate, $schedule);

        if ($checkIn->lte($start->copy()->addMinutes((int) $schedule['grace_minutes']))) {
            return 0;
        }

        return max(1, (int) $start->diffInMinutes($checkIn, true));
    }

    /**
     * Minutes between an early check-out and the scheduled end, 0 otherwise.
     *
     * @param  array<string, mixed>  $schedule
     */
    public function earlyDepartureMinutes(?CarbonInterface $checkOut, string $workDate, array $schedule): int
    {
        if ($checkOut === null || ! $this->isWorkingDay($workDate, $schedule)) {
            return 0;
        }

        $end = $this->shiftEnd($workDate, $schedule);

        if ($checkOut->gte($end)) {
            return 0;
        }

        return max(1, (int) $checkOut->diffInMinutes($end, true));
    }

    /**
     * Whether the scheduled end of that shift is already behind us.
     *
     * @param  array<string, mixed>  $schedule
     */
    public function shiftHasEnded(string $workDate, array $schedule, CarbonInterface $now): bool
    {
        return $now->gt($this->shiftEnd($workDate, $schedule));
    }
}
