<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Access\AccessController;
use App\Models\AttendanceRecord;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Services\Attendance\AttendanceExceptionDetector;
use App\Services\Hr\WorkCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Attendance exceptions: records with something wrong or worth a look, for one month at a time.
 * Exceptions are derived from the stored records (AttendanceExceptionDetector); viewing them never
 * changes the evidence. Only records the viewer may see (attendance.view) are considered.
 */
class AttendanceExceptionController extends AccessController
{
    private const PER_PAGE = 31;

    public function __construct(
        private readonly AttendanceExceptionDetector $detector,
        private readonly WorkCalendar $calendar,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();

        $month = (string) $request->query('month', '');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = $this->calendar->localNow()->format('Y-m');
        }

        $from = "{$month}-01";
        $to = Carbon::parse($from)->endOfMonth()->toDateString();
        $employeeId = $request->integer('employee') ?: null;
        $unitId = $request->integer('unit') ?: null;
        $code = array_key_exists((string) $request->query('exception'), AttendanceExceptionDetector::labels()) ? (string) $request->query('exception') : '';
        $reviewOnly = $request->boolean('review_only');

        $found = AttendanceRecord::query()
            ->whereHas('employee', fn (Builder $e) => $e->withTrashed()->accessibleBy($actor, 'attendance.view'))
            ->whereBetween('work_date', [$from, $to])
            ->when($employeeId !== null, fn (Builder $q) => $q->where('employee_profile_id', $employeeId))
            ->when($unitId !== null, fn (Builder $q) => $q->whereHas('employee', fn (Builder $e) => $e->withTrashed()->where('organizational_unit_id', $unitId)))
            ->with([
                'employee:id,employee_number,full_name,user_id,organizational_unit_id,deleted_at',
                'breaks',
                'correctionRequests' => fn ($q) => $q->where('status', 'pending'),
            ])
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (AttendanceRecord $r) => ['record' => $r, 'codes' => $this->detector->detect($r)])
            ->filter(fn (array $row) => $row['codes'] !== []);

        $counts = [];
        foreach ($found as $row) {
            foreach ($row['codes'] as $each) {
                $counts[$each] = ($counts[$each] ?? 0) + 1;
            }
        }

        $rows = $found
            ->when($code !== '', fn ($c) => $c->filter(fn (array $row) => in_array($code, $row['codes'], true)))
            ->when($reviewOnly, fn ($c) => $c->filter(fn (array $row) => $this->detector->needsReview($row['codes'])))
            ->values();

        $page = max(1, $request->integer('page', 1));
        $paginator = new LengthAwarePaginator(
            $rows->forPage($page, self::PER_PAGE)->values()->map(fn (array $row) => [
                'id' => $row['record']->id,
                'work_date' => $row['record']->work_date->toDateString(),
                'employee' => ['id' => $row['record']->employee->id, 'name' => $row['record']->employee->full_name, 'number' => $row['record']->employee->employee_number],
                'status' => $row['record']->status,
                'check_in_at' => $row['record']->check_in_at?->toIso8601String(),
                'check_out_at' => $row['record']->check_out_at?->toIso8601String(),
                'late_minutes' => $row['record']->late_minutes,
                'early_departure_minutes' => $row['record']->early_departure_minutes,
                'exceptions' => $row['codes'],
                'needs_review' => $this->detector->needsReview($row['codes']),
                'can_edit' => $actor->can('update', $row['record']),
                'can_request_correction' => $actor->can('requestCorrection', $row['record']),
            ])->all(),
            $rows->count(),
            self::PER_PAGE,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return Inertia::render('attendance/exceptions', [
            'records' => $paginator,
            'counts' => (object) $counts,
            'labels' => AttendanceExceptionDetector::labels(),
            'filters' => ['month' => $month, 'employee' => $employeeId, 'unit' => $unitId, 'exception' => $code, 'review_only' => $reviewOnly],
            'options' => [
                'units' => OrganizationalUnit::query()->orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
                'employees' => EmployeeProfile::query()->accessibleBy($actor, 'attendance.view')->orderBy('full_name')->limit(500)
                    ->get(['id', 'employee_number', 'full_name'])
                    ->map(fn ($e) => ['id' => $e->id, 'label' => "{$e->full_name} ({$e->employee_number})"])->all(),
            ],
        ]);
    }
}
