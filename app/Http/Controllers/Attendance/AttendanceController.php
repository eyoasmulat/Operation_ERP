<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Attendance\AttendanceRecordRequest;
use App\Models\AttendanceRecord;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Services\Attendance\AttendanceService;
use App\Services\Hr\WorkCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Attendance. People clock themselves in and out (attendance.record); lists are
 * filtered by what the viewer may see (attendance.view, through the employee
 * record); adding or correcting someone else's record needs attendance.manage
 * over that employee, a reason, and is never allowed on your own record.
 */
class AttendanceController extends AccessController
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly WorkCalendar $calendar,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $own = $actor->employeeProfile;

        $month = (string) $request->query('month', '');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = $this->calendar->localNow()->format('Y-m');
        }

        $from = "{$month}-01";
        $to = Carbon::parse($from)->endOfMonth()->toDateString();
        $employeeId = $request->integer('employee') ?: null;
        $unitId = $request->integer('unit') ?: null;
        $status = in_array($request->query('status'), (array) config('hr.attendance.statuses'), true) ? (string) $request->query('status') : '';

        $filtered = fn (): Builder => AttendanceRecord::query()
            ->whereHas('employee', fn (Builder $e) => $e->withTrashed()->accessibleBy($actor, 'attendance.view'))
            ->whereBetween('work_date', [$from, $to])
            ->when($employeeId !== null, fn (Builder $q) => $q->where('employee_profile_id', $employeeId))
            ->when($unitId !== null, fn (Builder $q) => $q->whereHas('employee', fn (Builder $e) => $e->withTrashed()->where('organizational_unit_id', $unitId)))
            ->when($status !== '', fn (Builder $q) => $q->where('status', $status));

        $records = $filtered()
            ->with('employee:id,employee_number,full_name,user_id,organizational_unit_id,deleted_at')
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->paginate(31)
            ->withQueryString()
            ->through(fn (AttendanceRecord $r) => [
                'id' => $r->id,
                'work_date' => $r->work_date->toDateString(),
                'employee' => ['id' => $r->employee->id, 'name' => $r->employee->full_name, 'number' => $r->employee->employee_number],
                'status' => $r->status,
                'check_in_at' => $r->check_in_at?->toIso8601String(),
                'check_out_at' => $r->check_out_at?->toIso8601String(),
                'worked_minutes' => $r->workedMinutes(),
                'source' => $r->source,
                'note' => $r->note,
                'can_edit' => $actor->can('update', $r),
            ]);

        $byStatus = $filtered()->reorder()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        $workedMinutes = (int) $filtered()
            ->whereNotNull('check_in_at')
            ->whereNotNull('check_out_at')
            ->get(['check_in_at', 'check_out_at'])
            ->sum(fn (AttendanceRecord $r) => $r->workedMinutes() ?? 0);

        $today = $this->calendar->today();
        $todayRecord = $own === null ? null : AttendanceRecord::query()
            ->where('employee_profile_id', $own->getKey())
            ->where('work_date', $today)
            ->first();
        $canRecord = $own !== null && $actor->can('attendance.record');

        return Inertia::render('attendance/index', [
            'records' => $records,
            'filters' => ['month' => $month, 'employee' => $employeeId, 'unit' => $unitId, 'status' => $status],
            'summary' => [
                'by_status' => (object) $byStatus->map(fn ($n) => (int) $n)->all(),
                'worked_minutes' => $workedMinutes,
            ],
            'today' => [
                'date' => $today,
                'record' => $todayRecord === null ? null : [
                    'status' => $todayRecord->status,
                    'check_in_at' => $todayRecord->check_in_at?->toIso8601String(),
                    'check_out_at' => $todayRecord->check_out_at?->toIso8601String(),
                ],
                'can_clock_in' => $canRecord && $todayRecord === null,
                'can_clock_out' => $canRecord && $todayRecord?->check_in_at !== null && $todayRecord->check_out_at === null,
            ],
            'options' => [
                'statuses' => array_values((array) config('hr.attendance.statuses')),
                'units' => OrganizationalUnit::query()->orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
                'employees' => EmployeeProfile::query()->accessibleBy($actor, 'attendance.view')->orderBy('full_name')->limit(500)
                    ->get(['id', 'employee_number', 'full_name'])
                    ->map(fn ($e) => ['id' => $e->id, 'label' => "{$e->full_name} ({$e->employee_number})"])->all(),
            ],
            'can' => ['record' => $canRecord, 'manage' => $actor->can('attendance.manage')],
        ]);
    }

    public function clockIn(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $own = $actor->employeeProfile;

        if ($own === null) {
            return back()->withErrors(['access' => 'Your login is not linked to an active employee record, so attendance cannot be recorded. Ask HR to link it.']);
        }

        try {
            $this->attendance->clockIn($own, $actor);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'You are clocked in.');
    }

    public function clockOut(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $own = $actor->employeeProfile;

        if ($own === null) {
            return back()->withErrors(['access' => 'Your login is not linked to an active employee record, so attendance cannot be recorded. Ask HR to link it.']);
        }

        try {
            $this->attendance->clockOut($own, $actor);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'You are clocked out.');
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
                ->when($own !== null, fn (Builder $q) => $q->where('id', '!=', $own->getKey()))
                ->orderBy('full_name')->limit(500)
                ->get(['id', 'employee_number', 'full_name'])
                ->map(fn ($e) => ['id' => $e->id, 'label' => "{$e->full_name} ({$e->employee_number})"])->all(),
            'preselected' => $request->integer('employee') ?: null,
            'today' => $this->calendar->today(),
            'statuses' => array_values((array) config('hr.attendance.statuses')),
            'adjustments' => [],
        ]);
    }

    public function store(AttendanceRecordRequest $request): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validated();

        $employee = EmployeeProfile::query()->findOrFail($data['employee_profile_id']);
        abort_unless($actor->can('attendance.manage', $employee), 403);

        try {
            $record = $this->attendance->record($employee, $this->payload($data), $actor);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()
            ->route('attendance.index', ['month' => $record->work_date->format('Y-m'), 'employee' => $employee->getKey()])
            ->with('status', 'Attendance record added.');
    }

    public function edit(Request $request, AttendanceRecord $record): Response
    {
        $record->load(['employee:id,employee_number,full_name,user_id,organizational_unit_id,deleted_at', 'adjustments.changer:id,name']);

        return Inertia::render('attendance/form', [
            'record' => [
                'id' => $record->id,
                'work_date' => $record->work_date->toDateString(),
                'status' => $record->status,
                'check_in_at' => $record->check_in_at?->toIso8601String(),
                'check_out_at' => $record->check_out_at?->toIso8601String(),
                'note' => $record->note,
            ],
            'employee' => ['id' => $record->employee->id, 'name' => $record->employee->full_name, 'number' => $record->employee->employee_number],
            'employees' => [],
            'preselected' => null,
            'today' => $this->calendar->today(),
            'statuses' => array_values((array) config('hr.attendance.statuses')),
            'adjustments' => $record->adjustments->map(fn ($a) => [
                'id' => $a->id,
                'action' => $a->action,
                'by' => $a->changer?->name,
                'reason' => $a->reason,
                'before' => $a->before,
                'after' => $a->after,
                'at' => $a->created_at?->toIso8601String(),
            ])->reverse()->values()->all(),
        ]);
    }

    public function update(AttendanceRecordRequest $request, AttendanceRecord $record): RedirectResponse
    {
        try {
            $this->attendance->correct($record, $this->payload($request->validated()), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()
            ->route('attendance.index', ['month' => $record->work_date->format('Y-m'), 'employee' => $record->employee_profile_id])
            ->with('status', 'Attendance record corrected.');
    }

    /**
     * Browser times arrive as ISO-8601 (UTC) and are converted to the application timezone.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payload(array $data): array
    {
        return [
            'work_date' => $data['work_date'] ?? null,
            'status' => $data['status'],
            'check_in_at' => $this->toCarbon($data['check_in_at'] ?? null),
            'check_out_at' => $this->toCarbon($data['check_out_at'] ?? null),
            'note' => $data['note'] ?? null,
            'reason' => $data['reason'],
        ];
    }
}
