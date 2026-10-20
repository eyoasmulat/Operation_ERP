<?php

namespace App\Services\Attendance;

use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleAssignment;
use App\Services\Audit\AuditTrail;
use App\Services\Hr\WorkCalendar;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Work schedules and who works them. Callers authorize the acting user (attendance.manage_schedules).
 *
 * First-time setup (initializeDefault) is safe to run any number of times: it creates the default row
 * once and never touches it again. It never invents working hours. Hours are only filled in when they
 * were explicitly provided through configuration; otherwise the schedule is created as "requires
 * configuration" and attendance stays blocked until an administrator configures and activates it.
 */
final class WorkScheduleService
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly WorkCalendar $calendar,
    ) {}

    public function initializeDefault(): WorkSchedule
    {
        $existing = WorkSchedule::query()->where('is_default', true)->first()
            ?? WorkSchedule::query()->where('key', WorkSchedule::DEFAULT_KEY)->first();

        if ($existing !== null) {
            return $existing;
        }

        $config = (array) config('hr.attendance.default_schedule', []);
        $start = $this->timeOrNull($config['start_time'] ?? null);
        $end = $this->timeOrNull($config['end_time'] ?? null);
        $grace = $this->minutesOrNull($config['grace_minutes'] ?? null);
        $complete = $start !== null && $end !== null && $start !== $end && $grace !== null;

        $attributes = [
            'name' => (string) ($config['name'] ?? 'Default schedule'),
            'is_default' => true,
            'status' => $complete ? WorkSchedule::ACTIVE : WorkSchedule::REQUIRES_CONFIGURATION,
            'start_time' => $complete ? $start : null,
            'end_time' => $complete ? $end : null,
            'working_days' => array_values(array_map('intval', (array) config('hr.working_days', []))),
            'grace_minutes' => $complete ? $grace : null,
            'timezone' => (string) config('hr.timezone', config('app.timezone')),
            'break_minutes' => 0,
        ];

        try {
            return WorkSchedule::query()->firstOrCreate(['key' => WorkSchedule::DEFAULT_KEY], $attributes);
        } catch (UniqueConstraintViolationException $e) {
            // Two setups at the same moment: the database kept one.
            return WorkSchedule::query()->where('key', WorkSchedule::DEFAULT_KEY)->first() ?? throw $e;
        }
    }

    /**
     * @param  array{name: string, start_time: string, end_time: string, working_days: list<int>, grace_minutes: int, timezone: string, break_minutes: int}  $data
     */
    public function create(array $data, User $actor): WorkSchedule
    {
        return DB::transaction(function () use ($data, $actor): WorkSchedule {
            $schedule = WorkSchedule::query()->create($this->attributes($data) + [
                'is_default' => false,
                'status' => WorkSchedule::ACTIVE,
            ]);

            $this->audit->record('attendance.schedule_created', $schedule, null, $this->summary($schedule), null, $actor);

            return $schedule;
        });
    }

    /**
     * Edits a schedule in place. Records already made keep the hours they used (their own snapshot).
     * A default that still required configuration becomes "inactive" (configured, not yet switched on).
     *
     * @param  array{name: string, start_time: string, end_time: string, working_days: list<int>, grace_minutes: int, timezone: string, break_minutes: int}  $data
     */
    public function update(WorkSchedule $schedule, array $data, User $actor): WorkSchedule
    {
        return DB::transaction(function () use ($schedule, $data, $actor): WorkSchedule {
            $locked = WorkSchedule::query()->lockForUpdate()->findOrFail($schedule->getKey());
            $before = $this->summary($locked);

            $locked->fill($this->attributes($data));

            if ($locked->status === WorkSchedule::REQUIRES_CONFIGURATION && $locked->isComplete()) {
                $locked->status = WorkSchedule::INACTIVE;
            }

            $locked->save();

            $this->audit->record('attendance.schedule_updated', $locked, $before, $this->summary($locked), null, $actor);

            return $locked;
        });
    }

    public function activate(WorkSchedule $schedule, User $actor): WorkSchedule
    {
        return DB::transaction(function () use ($schedule, $actor): WorkSchedule {
            $locked = WorkSchedule::query()->lockForUpdate()->findOrFail($schedule->getKey());

            if (! $locked->isComplete()) {
                throw new DomainException('Fill in the start time, end time, working days, grace period and timezone before activating this schedule.');
            }

            $before = $this->summary($locked);
            $locked->forceFill(['status' => WorkSchedule::ACTIVE])->save();

            $this->audit->record('attendance.schedule_activated', $locked, $before, $this->summary($locked), null, $actor);

            return $locked;
        });
    }

    public function deactivate(WorkSchedule $schedule, User $actor): WorkSchedule
    {
        return DB::transaction(function () use ($schedule, $actor): WorkSchedule {
            $locked = WorkSchedule::query()->lockForUpdate()->findOrFail($schedule->getKey());

            if ($locked->is_default) {
                throw new DomainException('The default schedule cannot be switched off: people without their own schedule rely on it. Edit it instead.');
            }

            $today = $this->calendar->today();
            $inUse = $locked->assignments()
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $today))
                ->exists();

            if ($inUse) {
                throw new DomainException('This schedule is still assigned to people or units. End or replace those assignments first, so nobody is left on an inactive schedule.');
            }

            $before = $this->summary($locked);
            $locked->forceFill(['status' => WorkSchedule::INACTIVE])->save();

            $this->audit->record('attendance.schedule_deactivated', $locked, $before, $this->summary($locked), null, $actor);

            return $locked;
        });
    }

    /**
     * Gives the schedule to one employee or one unit from a date. The previous assignment of that same
     * target ends the day before; nothing is deleted and nobody else is affected.
     *
     * @param  array{employee_profile_id?: int|null, organizational_unit_id?: int|null}  $target
     */
    public function assign(WorkSchedule $schedule, array $target, string $effectiveFrom, User $actor): WorkScheduleAssignment
    {
        $employeeId = $target['employee_profile_id'] ?? null;
        $unitId = $target['organizational_unit_id'] ?? null;

        if (($employeeId === null) === ($unitId === null)) {
            throw new DomainException('Choose either one employee or one organizational unit.');
        }

        return DB::transaction(function () use ($schedule, $employeeId, $unitId, $effectiveFrom, $actor): WorkScheduleAssignment {
            $locked = WorkSchedule::query()->lockForUpdate()->findOrFail($schedule->getKey());

            if (! $locked->isUsable()) {
                throw new DomainException('Only an active, fully configured schedule can be assigned.');
            }

            if ($employeeId !== null) {
                $employee = EmployeeProfile::query()->find($employeeId);

                if ($employee === null) {
                    throw new DomainException('That employee record does not exist or is archived.');
                }
            } else {
                $unit = OrganizationalUnit::query()->find($unitId);

                if ($unit === null || ! $unit->isOperating()) {
                    throw new DomainException('That organizational unit does not exist or is not operating.');
                }
            }

            $sameTarget = fn () => WorkScheduleAssignment::query()
                ->when($employeeId !== null, fn ($q) => $q->where('employee_profile_id', $employeeId))
                ->when($unitId !== null, fn ($q) => $q->where('organizational_unit_id', $unitId));

            $latest = $sameTarget()->orderByDesc('effective_from')->orderByDesc('id')->first();

            if ($latest !== null && $latest->effective_from->toDateString() >= $effectiveFrom) {
                throw new DomainException('The new assignment must start after the current one, which started on '.$latest->effective_from->toDateString().'.');
            }

            $dayBefore = Carbon::parse($effectiveFrom)->subDay()->toDateString();

            $sameTarget()
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $effectiveFrom))
                ->get()
                ->each(fn (WorkScheduleAssignment $open) => $open->update(['effective_to' => $dayBefore]));

            $assignment = WorkScheduleAssignment::query()->create([
                'work_schedule_id' => $locked->getKey(),
                'employee_profile_id' => $employeeId,
                'organizational_unit_id' => $unitId,
                'effective_from' => $effectiveFrom,
                'assigned_by' => $actor->getKey(),
            ]);

            $this->audit->record('attendance.schedule_assigned', $assignment, null, [
                'work_schedule_id' => $locked->getKey(),
                'employee_profile_id' => $employeeId,
                'organizational_unit_id' => $unitId,
                'effective_from' => $effectiveFrom,
            ], null, $actor);

            return $assignment;
        });
    }

    /** Ends an assignment on a date (the person or unit then falls back to the next level). */
    public function endAssignment(WorkScheduleAssignment $assignment, string $on, User $actor): WorkScheduleAssignment
    {
        return DB::transaction(function () use ($assignment, $on, $actor): WorkScheduleAssignment {
            $locked = WorkScheduleAssignment::query()->lockForUpdate()->findOrFail($assignment->getKey());

            if ($on < $locked->effective_from->toDateString()) {
                throw new DomainException('An assignment cannot end before it starts.');
            }

            if ($locked->effective_to !== null && $locked->effective_to->toDateString() <= $on) {
                throw new DomainException('This assignment has already ended.');
            }

            $before = ['effective_to' => $locked->effective_to?->toDateString()];
            $locked->update(['effective_to' => $on]);

            $this->audit->record('attendance.schedule_assignment_ended', $locked, $before, ['effective_to' => $on], null, $actor);

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $days = array_values(array_unique(array_map('intval', (array) $data['working_days'])));
        sort($days);

        return [
            'name' => trim((string) $data['name']),
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'working_days' => $days,
            'grace_minutes' => (int) $data['grace_minutes'],
            'timezone' => $data['timezone'],
            'break_minutes' => (int) $data['break_minutes'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(WorkSchedule $schedule): array
    {
        return [...$schedule->snapshot(), 'status' => $schedule->status, 'is_default' => $schedule->is_default];
    }

    private function timeOrNull(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1 ? $value : null;
    }

    private function minutesOrNull(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value >= 0 && (int) $value <= 240 ? (int) $value : null;
    }
}
