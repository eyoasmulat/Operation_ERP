<?php

namespace App\Http\Controllers\Attendance;

use App\Exceptions\ScheduleNotConfiguredException;
use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Attendance\AttendanceRecordRequest;
use App\Models\AttendanceRecord;
use App\Models\EmployeeProfile;
use App\Models\Lookup;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\ScheduleResolver;
use App\Services\Hr\WorkCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class AttendanceController extends AccessController
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly AttendanceCalculator $calculator,
        private readonly ScheduleResolver $schedules,
        private readonly WorkCalendar $calendar,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $own = $actor->employeeProfile;

        $date = (string) $request->query('date', '');

        $hasDate = (bool) preg_match(
            '/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/',
            $date
        );

        $month = (string) $request->query('month', '');

        if ($hasDate) {
            $from = $date;
            $to = $date;
            $month = substr($date, 0, 7);
        } else {
            $date = null;

            if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
                $month = $this->calendar->localNow()->format('Y-m');
            }

            $from = "{$month}-01";
            $to = Carbon::parse($from)->endOfMonth()->toDateString();
        }

        $employeeId = $request->integer('employee') ?: null;
        $unitId = $request->integer('unit') ?: null;
        $scheduleId = $request->integer('schedule') ?: null;

        // Get valid attendance status codes from the database.
        $attendanceStatuses = Lookup::valuesFor('attendance_statuses');

        $requestedStatus = $request->query('status');

        $status = in_array(
            $requestedStatus,
            $attendanceStatuses,
            true
        ) ? (string) $requestedStatus : '';

        $filtered = fn (): Builder => AttendanceRecord::query()
            ->whereHas(
                'employee',
                fn (Builder $e) => $e
                    ->withTrashed()
                    ->accessibleBy($actor, 'attendance.view')
            )
            ->whereBetween('work_date', [$from, $to])
            ->when(
                $employeeId !== null,
                fn (Builder $q) => $q->where(
                    'employee_profile_id',
                    $employeeId
                )
            )
            ->when(
                $unitId !== null,
                fn (Builder $q) => $q->whereHas(
                    'employee',
                    fn (Builder $e) => $e
                        ->withTrashed()
                        ->where('organizational_unit_id', $unitId)
                )
            )
            ->when(
                $scheduleId !== null,
                fn (Builder $q) => $q->where(
                    'work_schedule_id',
                    $scheduleId
                )
            )
            ->when(
                $status !== '',
                fn (Builder $q) => $q->where('status', $status)
            );

        $records = $filtered()
            ->with([
                'employee:id,employee_number,full_name,user_id,organizational_unit_id,deleted_at',
                'breaks',
                'correctionRequests' => fn ($q) => $q->where(
                    'status',
                    'pending'
                ),
            ])
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->paginate(31)
            ->withQueryString()
            ->through(fn (AttendanceRecord $r) => [
                'id' => $r->id,
                'work_date' => $r->work_date->toDateString(),
                'employee' => [
                    'id' => $r->employee->id,
                    'name' => $r->employee->full_name,
                    'number' => $r->employee->employee_number,
                ],
                'status' => $r->status,
                'check_in_at' => $r->check_in_at?->toIso8601String(),
                'check_out_at' => $r->check_out_at?->toIso8601String(),
                'worked_minutes' => $r->workedMinutes(),
                'break_minutes' => $r->breakMinutes(),
                'late_minutes' => $r->late_minutes,
                'early_departure_minutes' => $r->early_departure_minutes,
                'schedule' => $r->schedule_snapshot['name'] ?? null,
                'source' => $r->source,
                'note' => $r->note,
                'can_edit' => $actor->can('update', $r),
                'can_request_correction' => $actor->can(
                    'requestCorrection',
                    $r
                ),
            ]);

        $byStatus = $filtered()
            ->reorder()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $complete = $filtered()
            ->with('breaks')
            ->whereNotNull('check_in_at')
            ->whereNotNull('check_out_at')
            ->get();

        $workedMinutes = (int) $complete->sum(
            fn (AttendanceRecord $r) => $r->workedMinutes() ?? 0
        );

        $breakMinutes = (int) $complete->sum(
            fn (AttendanceRecord $r) => $r->breakMinutes()
        );

        $lateMinutes = (int) $filtered()
            ->reorder()
            ->sum('late_minutes');

        $canRecord = $own !== null
            && $actor->can('attendance.record');

        return Inertia::render('attendance/index', [
            'records' => $records,

            'filters' => [
                'month' => $month,
                'date' => $date,
                'employee' => $employeeId,
                'unit' => $unitId,
                'schedule' => $scheduleId,
                'status' => $status,
            ],

            'summary' => [
                'by_status' => (object) $byStatus
                    ->map(fn ($n) => (int) $n)
                    ->all(),
                'worked_minutes' => $workedMinutes,
                'break_minutes' => $breakMinutes,
                'late_minutes' => $lateMinutes,
            ],

            'today' => $this->todayState($own, $canRecord),

            'options' => [
                // Dynamic attendance statuses from Settings > Lookups.
                'statuses' => Lookup::optionsFor('attendance_statuses'),

                'units' => OrganizationalUnit::query()
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn ($u) => [
                        'id' => $u->id,
                        'name' => $u->name,
                    ])
                    ->all(),

                'schedules' => WorkSchedule::query()
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn ($s) => [
                        'id' => $s->id,
                        'name' => $s->name,
                    ])
                    ->all(),

                'employees' => EmployeeProfile::query()
                    ->accessibleBy($actor, 'attendance.view')
                    ->orderBy('full_name')
                    ->limit(500)
                    ->get(['id', 'employee_number', 'full_name'])
                    ->map(fn ($e) => [
                        'id' => $e->id,
                        'label' => "{$e->full_name} ({$e->employee_number})",
                    ])
                    ->all(),
            ],

            'can' => [
                'record' => $canRecord,
                'manage' => $actor->can('attendance.manage'),
                'manage_schedules' => $actor->can(
                    'attendance.manage_schedules'
                ),
            ],
        ]);
    }

    public function clockIn(Request $request): RedirectResponse
    {
        return $this->recordAction(
            $request,
            'You are clocked in.',
            fn ($own, $actor) => $this->attendance->clockIn($own, $actor)
        );
    }

    public function clockOut(Request $request): RedirectResponse
    {
        return $this->recordAction(
            $request,
            'You are clocked out.',
            fn ($own, $actor) => $this->attendance->clockOut($own, $actor)
        );
    }

    public function startBreak(Request $request): RedirectResponse
    {
        return $this->recordAction(
            $request,
            'Your break has started.',
            fn ($own, $actor) => $this->attendance->startBreak($own, $actor)
        );
    }

    public function endBreak(Request $request): RedirectResponse
    {
        return $this->recordAction(
            $request,
            'Your break has ended.',
            fn ($own, $actor) => $this->attendance->endBreak($own, $actor)
        );
    }

    public function create(Request $request): Response
    {
        $actor = $request->user();
        $own = $actor->employeeProfile;

        return Inertia::render('attendance/form', [
            'record' => null,
            'employee' => null,

            'employees' => EmployeeProfile::query()
                ->accessibleBy($actor, 'attendance.manage')
                ->when(
                    $own !== null,
                    fn (Builder $q) => $q->where(
                        'id',
                        '!=',
                        $own->getKey()
                    )
                )
                ->orderBy('full_name')
                ->limit(500)
                ->get(['id', 'employee_number', 'full_name'])
                ->map(fn ($e) => [
                    'id' => $e->id,
                    'label' => "{$e->full_name} ({$e->employee_number})",
                ])
                ->all(),

            'preselected' => $request->integer('employee') ?: null,
            'today' => $this->calendar->today(),

            // Active statuses from the attendance status lookup.
            'statuses' => Lookup::optionsFor('attendance_statuses'),

            'adjustments' => [],
            'breaks' => [],
        ]);
    }

    public function store(
        AttendanceRecordRequest $request
    ): RedirectResponse {
        $actor = $request->user();
        $data = $request->validated();

        $employee = EmployeeProfile::query()
            ->findOrFail($data['employee_profile_id']);

        abort_unless(
            $actor->can('attendance.manage', $employee),
            403
        );

        try {
            $record = $this->attendance->record(
                $employee,
                $this->payload($data),
                $actor
            );
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()
            ->route('attendance.index', [
                'month' => $record->work_date->format('Y-m'),
                'employee' => $employee->getKey(),
            ])
            ->with('status', 'Attendance record added.');
    }

    public function edit(
        Request $request,
        AttendanceRecord $record
    ): Response {
        $record->load([
            'employee:id,employee_number,full_name,user_id,organizational_unit_id,deleted_at',
            'adjustments.changer:id,name',
            'breaks',
        ]);

        return Inertia::render('attendance/form', [
            'record' => [
                'id' => $record->id,
                'work_date' => $record->work_date->toDateString(),
                'status' => $record->status,
                'check_in_at' => $record->check_in_at?->toIso8601String(),
                'check_out_at' => $record->check_out_at?->toIso8601String(),
                'note' => $record->note,
                'has_open_break' => $record->openBreak() !== null,
            ],

            'employee' => [
                'id' => $record->employee->id,
                'name' => $record->employee->full_name,
                'number' => $record->employee->employee_number,
            ],

            'employees' => [],
            'preselected' => null,
            'today' => $this->calendar->today(),

            // Active statuses from the attendance status lookup.
            'statuses' => Lookup::optionsFor('attendance_statuses'),

            'breaks' => $record->breaks
                ->map(fn ($b) => [
                    'id' => $b->id,
                    'started_at' => $b->started_at->toIso8601String(),
                    'ended_at' => $b->ended_at?->toIso8601String(),
                ])
                ->all(),

            'adjustments' => $record->adjustments
                ->map(fn ($a) => [
                    'id' => $a->id,
                    'action' => $a->action,
                    'by' => $a->changer?->name,
                    'reason' => $a->reason,
                    'before' => $a->before,
                    'after' => $a->after,
                    'at' => $a->created_at?->toIso8601String(),
                ])
                ->reverse()
                ->values()
                ->all(),
        ]);
    }

    public function update(
        AttendanceRecordRequest $request,
        AttendanceRecord $record
    ): RedirectResponse {
        try {
            $this->attendance->correct(
                $record,
                $this->payload($request->validated()),
                $request->user()
            );
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()
            ->route('attendance.index', [
                'month' => $record->work_date->format('Y-m'),
                'employee' => $record->employee_profile_id,
            ])
            ->with('status', 'Attendance record corrected.');
    }

    /**
     * Shared by clock-in, clock-out and break actions.
     *
     * @param callable(EmployeeProfile, User): mixed $action
     */
    private function recordAction(
        Request $request,
        string $success,
        callable $action
    ): RedirectResponse {
        $actor = $request->user();
        $own = $actor->employeeProfile;

        if ($own === null) {
            return back()->withErrors([
                'access' => 'Your login is not linked to an active employee record, so attendance cannot be recorded. Ask HR to link it.',
            ]);
        }

        try {
            $action($own, $actor);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', $success);
    }

    /**
     * What the Today card shows.
     *
     * @return array<string, mixed>
     */
    private function todayState(
        ?EmployeeProfile $own,
        bool $canRecord
    ): array {
        $state = [
            'date' => $this->calendar->today(),
            'record' => null,
            'can_clock_in' => false,
            'can_clock_out' => false,
            'can_start_break' => false,
            'can_end_break' => false,
            'on_break' => false,
            'schedule' => null,
            'schedule_error' => null,
        ];

        if ($own === null) {
            return $state;
        }

        try {
            $schedule = $this->schedules->forEmployee($own);
            $record = $this->attendance->currentRecord($own);
        } catch (ScheduleNotConfiguredException $e) {
            $state['schedule_error'] = $e->getMessage();

            return $state;
        }

        $snapshot = $schedule->snapshot();
        $onBreak = $record?->openBreak() !== null;

        $working = $record?->check_in_at !== null
            && $record->check_out_at === null;

        return [
            ...$state,

            'date' => $this->calculator->workDateFor(
                now(),
                $snapshot
            ),

            'record' => $record === null ? null : [
                'status' => $record->status,
                'check_in_at' => $record->check_in_at?->toIso8601String(),
                'check_out_at' => $record->check_out_at?->toIso8601String(),
                'break_minutes' => $record->breakMinutes(),
                'worked_minutes' => $record->check_in_at === null
                    ? 0
                    : max(
                        0,
                        (int) $record->check_in_at->diffInMinutes(
                            $record->check_out_at ?? now(),
                            true
                        ) - $record->breakMinutes()
                    ),
            ],

            'on_break' => $onBreak,

            'can_clock_in' => $canRecord && $record === null,
            'can_clock_out' => $canRecord && $working && ! $onBreak,
            'can_start_break' => $canRecord && $working && ! $onBreak,
            'can_end_break' => $canRecord && $working && $onBreak,

            'schedule' => [
                'name' => $snapshot['name'],
                'start_time' => $snapshot['start_time'],
                'end_time' => $snapshot['end_time'],
                'timezone' => $snapshot['timezone'],
                'grace_minutes' => $snapshot['grace_minutes'],
            ],
        ];
    }

    /**
     * Browser times arrive as ISO-8601 (UTC) and are converted to application timezone.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function payload(array $data): array
    {
        return [
            'work_date' => $data['work_date'] ?? null,
            'status' => $data['status'],
            'check_in_at' => $this->toCarbon(
                $data['check_in_at'] ?? null
            ),
            'check_out_at' => $this->toCarbon(
                $data['check_out_at'] ?? null
            ),
            'open_break_ended_at' => $this->toCarbon(
                $data['open_break_ended_at'] ?? null
            ),
            'note' => $data['note'] ?? null,
            'reason' => $data['reason'],
        ];
    }
}
