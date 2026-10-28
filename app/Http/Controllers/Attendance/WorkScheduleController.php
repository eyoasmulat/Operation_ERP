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

class WorkScheduleController extends AccessController
{
    public function __construct(
        private readonly WorkScheduleService $schedules,
        private readonly WorkCalendar $calendar,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();

        $schedules = WorkSchedule::query()->orderByDesc('is_default')->orderBy('name')->get();

        return Inertia::render('attendance/schedules/index', [
            // The tables load themselves from /attendance/schedules/data and /attendance/schedules/assignments/data.
            'assignable' => $schedules->filter(fn (WorkSchedule $s) => $s->status === WorkSchedule::ACTIVE)
                ->map(fn (WorkSchedule $s) => ['id' => $s->id, 'name' => $s->name])->values()->all(),
            'options' => [
                'timezones' => DateTimeZone::listIdentifiers(),
                'units' => OrganizationalUnit::query()->orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
                'employees' => EmployeeProfile::query()->accessibleBy($actor, 'attendance.manage_schedules')->orderBy('full_name')->limit(500)
                    ->get(['id', 'employee_number', 'full_name'])
                    ->map(fn ($e) => ['id' => $e->id, 'label' => "{$e->full_name} ({$e->employee_number})"])->all(),
            ],
            'today' => $this->calendar->today(),
            'default_timezone' => $schedules->first(fn (WorkSchedule $s) => $s->timezone !== null)?->timezone ?? (string) config('app.timezone'),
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
