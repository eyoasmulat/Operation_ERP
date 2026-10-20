<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Attendance\AssignScheduleRequest;
use App\Http\Requests\Attendance\WorkScheduleRequest;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleAssignment;
use App\Services\Attendance\WorkScheduleService;
use App\Services\Hr\WorkCalendar;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Work schedule administration. Every route is guarded by attendance.manage_schedules.
 * Schedules are switched off, never deleted, so records made under them keep their meaning.
 */
class WorkScheduleController extends AccessController
{
    public function __construct(
        private readonly WorkScheduleService $schedules,
        private readonly WorkCalendar $calendar,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $today = $this->calendar->today();

        $schedules = WorkSchedule::query()->withCount('assignments')->orderByDesc('is_default')->orderBy('name')->get();

        $assignments = WorkScheduleAssignment::query()
            ->with(['schedule:id,name', 'employee:id,employee_number,full_name', 'unit:id,name'])
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $today))
            ->orderByDesc('effective_from')
            ->limit(200)
            ->get();

        return Inertia::render('attendance/schedules/index', [
            'schedules' => $schedules->map(fn (WorkSchedule $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'is_default' => $s->is_default,
                'status' => $s->status,
                'start_time' => $s->startTime(),
                'end_time' => $s->endTime(),
                'working_days' => array_values(array_map('intval', (array) $s->working_days)),
                'grace_minutes' => $s->grace_minutes,
                'timezone' => $s->timezone,
                'break_minutes' => $s->break_minutes,
                'is_complete' => $s->isComplete(),
                'crosses_midnight' => $s->crossesMidnight(),
            ])->all(),
            'assignments' => $assignments->map(fn (WorkScheduleAssignment $a) => [
                'id' => $a->id,
                'schedule' => $a->schedule?->name,
                'target' => $a->employee_profile_id !== null
                    ? ['type' => 'employee', 'name' => $a->employee?->full_name.' ('.$a->employee?->employee_number.')']
                    : ['type' => 'unit', 'name' => $a->unit?->name],
                'effective_from' => $a->effective_from->toDateString(),
                'effective_to' => $a->effective_to?->toDateString(),
            ])->all(),
            'options' => [
                'timezones' => DateTimeZone::listIdentifiers(),
                'units' => OrganizationalUnit::query()->orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
                'employees' => EmployeeProfile::query()->accessibleBy($actor, 'attendance.manage_schedules')->orderBy('full_name')->limit(500)
                    ->get(['id', 'employee_number', 'full_name'])
                    ->map(fn ($e) => ['id' => $e->id, 'label' => "{$e->full_name} ({$e->employee_number})"])->all(),
            ],
            'today' => $today,
            'has_default' => $schedules->contains(fn (WorkSchedule $s) => $s->is_default),
        ]);
    }

    /** First-time setup from the screen, for installations where the seeder has not been run. Safe to repeat. */
    public function initialize(): RedirectResponse
    {
        $this->schedules->initializeDefault();

        return redirect()->route('attendance.schedules.index')->with('status', 'The default schedule is ready to be configured.');
    }

    public function store(WorkScheduleRequest $request): RedirectResponse
    {
        try {
            $schedule = $this->schedules->create($request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('attendance.schedules.index')->with('status', "Schedule {$schedule->name} created.");
    }

    public function update(WorkScheduleRequest $request, WorkSchedule $schedule): RedirectResponse
    {
        try {
            $schedule = $this->schedules->update($schedule, $request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('attendance.schedules.index')->with('status', "Schedule {$schedule->name} saved. Attendance already recorded keeps the hours it was recorded under.");
    }

    public function activate(Request $request, WorkSchedule $schedule): RedirectResponse
    {
        try {
            $this->schedules->activate($schedule, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('attendance.schedules.index')->with('status', "{$schedule->name} is active.");
    }

    public function deactivate(Request $request, WorkSchedule $schedule): RedirectResponse
    {
        try {
            $this->schedules->deactivate($schedule, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('attendance.schedules.index')->with('status', "{$schedule->name} is switched off.");
    }

    public function assign(AssignScheduleRequest $request, WorkSchedule $schedule): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validated();

        if ($data['target'] === 'employee') {
            $employee = EmployeeProfile::query()->findOrFail($data['employee_profile_id']);
            abort_unless($actor->can('attendance.manage_schedules', $employee), 403);
            $target = ['employee_profile_id' => (int) $employee->getKey()];
        } else {
            $target = ['organizational_unit_id' => (int) $data['organizational_unit_id']];
        }

        try {
            $this->schedules->assign($schedule, $target, $data['effective_from'], $actor);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('attendance.schedules.index')->with('status', "{$schedule->name} assigned from {$data['effective_from']}.");
    }

    public function endAssignment(Request $request, WorkScheduleAssignment $assignment): RedirectResponse
    {
        $on = $this->calendar->today();

        try {
            $this->schedules->endAssignment($assignment, $on, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('attendance.schedules.index')->with('status', 'Assignment ended.');
    }
}
