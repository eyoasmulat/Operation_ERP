<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use Illuminate\Support\Facades\DB;

/** Aggregates only: no salary, birth date, address, departure reason or document names ever appear here. */
final class HrSummaryReport extends Report
{
    public function key(): string
    {
        return 'hr-summary';
    }

    public function title(): string
    {
        return 'HR summary report';
    }

    public function description(): string
    {
        return 'Headcount, joiners and leavers, onboarding and offboarding, leave, attendance and expiring training. Counts only, no personal details.';
    }

    public function group(): string
    {
        return 'HR';
    }

    public function requires(): array
    {
        return ['reports.view_hr', 'employees.view'];
    }

    public function filters(): array
    {
        return ['period', 'unit'];
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $q = $this->queries($ctx);
        $user = $ctx->user;
        $today = $ctx->todayDate();
        $r = ReportResult::make()->skipSectionCharts();

        // Headcount
        $rows = $q->employees()
            ->selectRaw('employee_profiles.organizational_unit_id as unit_id, employee_profiles.employment_status as status, count(*) as c')
            ->groupBy('employee_profiles.organizational_unit_id', 'employee_profiles.employment_status')
            ->get();

        $units = Support::unitNames($rows->pluck('unit_id'));
        $byUnit = [];

        foreach ($rows as $row) {
            $key = (int) ($row->unit_id ?? 0);
            $byUnit[$key] ??= ['active' => 0, 'other' => 0];
            $byUnit[$key][$row->status === 'active' ? 'active' : 'other'] += (int) $row->c;
        }

        $active = (int) array_sum(array_column($byUnit, 'active'));
        $other = (int) array_sum(array_column($byUnit, 'other'));
        $joiners = $ctx->applyPeriod($q->employees(), 'employee_profiles.start_date')->count();
        $leavers = $ctx->applyPeriod($q->employees(), 'employee_profiles.end_date')->count();

        $r->chart('Workforce', [
            ['key' => 'active', 'label' => 'Active', 'value' => $active],
            ['key' => 'other', 'label' => 'Other status', 'value' => $other],
        ], 'donut');

        $unitRows = [];

        foreach ($byUnit as $id => $v) {
            $unitRows[] = ['unit' => $id === 0 ? 'No department' : ($units[$id] ?? 'Unit #'.$id), 'active' => $v['active'], 'other' => $v['other'], 'total' => $v['active'] + $v['other']];
        }

        usort($unitRows, fn (array $a, array $b) => strcasecmp($a['unit'], $b['unit']));
        $r->section('Headcount by department', ['unit' => 'Department', 'active' => 'Active', 'other' => 'Other status', 'total' => 'Total'], $unitRows, 'Home department of each employee record.');

        $activeByDepartment = [];

        foreach ($unitRows as $row) {
            if ($row['active'] <= 0) {
                continue;
            }

            $activeByDepartment[] = ['key' => $row['unit'], 'label' => $row['unit'], 'value' => $row['active']];
        }

        if ($activeByDepartment !== []) {
            $r->chart('Active employees by department', $activeByDepartment, 'bar');
        }

        if ($unitRows !== []) {
            $r->seriesChart('Headcount by department', array_map(fn (array $row): array => [
                'key' => $row['unit'],
                'label' => $row['unit'],
                'values' => ['active' => $row['active'], 'other' => $row['other']],
            ], $unitRows), [
                ['key' => 'active', 'label' => 'Active', 'color' => '#0057C6'],
                ['key' => 'other', 'label' => 'Other status', 'color' => '#8aa4cf'],
            ]);
        }

        $r->chart('Joined and left', [
            ['key' => 'joined', 'label' => 'Joined', 'value' => $joiners],
            ['key' => 'left', 'label' => 'Left', 'value' => $leavers],
        ], 'column');

        // Onboarding / offboarding in progress
        if ($user->can('employees.onboard') || $user->can('employees.offboard')) {
            $cases = DB::table('employee_lifecycle_cases as c')
                ->join('employee_profiles as e', 'e.id', '=', 'c.employee_profile_id')
                ->whereIn('c.employee_profile_id', $q->employeeIds())
                ->where('c.status', 'open')
                ->selectRaw(
                    'c.type, c.effective_date, e.id as employee_id, e.employee_number, e.full_name, '
                    .'(select count(*) from employee_lifecycle_steps s where s.employee_lifecycle_case_id = c.id) as steps_total, '
                    .'(select count(*) from employee_lifecycle_steps s where s.employee_lifecycle_case_id = c.id and s.completed_at is not null) as steps_done'
                )
                ->orderBy('c.effective_date')
                ->limit($ctx->limit)
                ->get();

            $onboarding = $cases->where('type', 'onboarding')->count();
            $offboarding = $cases->where('type', 'offboarding')->count();
            $r->chart('Onboarding and offboarding', [
                ['key' => 'onboarding', 'label' => 'Onboarding', 'value' => $onboarding],
                ['key' => 'offboarding', 'label' => 'Offboarding', 'value' => $offboarding],
            ], 'column');
            $r->section('Onboarding and offboarding in progress', [
                'employee' => 'Employee', 'number' => 'Number', 'type' => 'Type', 'date' => 'Start / last day', 'steps' => 'Checklist done',
            ], $cases->map(fn ($c) => [
                'employee' => Support::link((string) $c->full_name, '/employees/'.$c->employee_id),
                'number' => $c->employee_number,
                'type' => Support::humanize($c->type),
                'date' => Support::date($c->effective_date),
                'steps' => ((int) $c->steps_done).' / '.((int) $c->steps_total),
            ])->all());
        }

        // Leave
        if ($user->can('leave.view')) {
            $types = $ctx->applyPeriod($q->leave(), 'leave_requests.start_date')
                ->join('leave_types as lt', 'lt.id', '=', 'leave_requests.leave_type_id')
                ->selectRaw(
                    'lt.name as type, count(*) as total, '
                    ."sum(case when leave_requests.status = 'approved' then 1 else 0 end) as approved, "
                    ."sum(case when leave_requests.status = 'pending' then 1 else 0 end) as pending, "
                    ."sum(case when leave_requests.status = 'rejected' then 1 else 0 end) as rejected, "
                    ."sum(case when leave_requests.status = 'approved' then leave_requests.days else 0 end) as approved_days"
                )
                ->groupBy('lt.name')
                ->orderBy('lt.name')
                ->get();

            $onLeave = $q->leave()
                ->where('leave_requests.status', 'approved')
                ->where('leave_requests.start_date', '<=', $today)
                ->whereRaw('coalesce(leave_requests.actual_return_date, leave_requests.end_date) >= ?', [$today])
                ->count();
            $pending = $q->leave()->where('leave_requests.status', 'pending')->count();

            $r->chart('Leave now', [
                ['key' => 'today', 'label' => 'On leave today', 'value' => $onLeave],
                ['key' => 'pending', 'label' => 'Awaiting decision', 'value' => $pending],
            ], 'column');
            $r->section('Leave requests starting in the period', [
                'type' => 'Leave type', 'total' => 'Requests', 'approved' => 'Approved', 'pending' => 'Pending', 'rejected' => 'Rejected', 'days' => 'Approved days',
            ], $types->map(fn ($t) => [
                'type' => $t->type, 'total' => (int) $t->total, 'approved' => (int) $t->approved, 'pending' => (int) $t->pending,
                'rejected' => (int) $t->rejected, 'days' => (float) $t->approved_days,
            ])->all());

            if ($types->isNotEmpty()) {
                $r->chart('Leave requests in the period', [
                    ['key' => 'approved', 'label' => 'Approved', 'value' => (int) $types->sum('approved')],
                    ['key' => 'pending', 'label' => 'Pending', 'value' => (int) $types->sum('pending')],
                    ['key' => 'rejected', 'label' => 'Rejected', 'value' => (int) $types->sum('rejected')],
                ], 'donut');
                $r->chart('Approved leave days by type', $types->map(fn ($t): array => [
                    'key' => (string) $t->type,
                    'label' => (string) $t->type,
                    'value' => (float) $t->approved_days,
                ])->all(), 'column');
                $r->seriesChart('Leave requests by type', $types->map(fn ($t): array => [
                    'key' => (string) $t->type,
                    'label' => (string) $t->type,
                    'values' => ['approved' => (int) $t->approved, 'pending' => (int) $t->pending, 'rejected' => (int) $t->rejected],
                ])->all(), [
                    ['key' => 'approved', 'label' => 'Approved', 'color' => '#0f9d6b'],
                    ['key' => 'pending', 'label' => 'Pending', 'color' => '#f59e0b'],
                    ['key' => 'rejected', 'label' => 'Rejected', 'color' => '#d92d20'],
                ]);
            }
        }

        // Attendance
        if ($user->can('attendance.view')) {
            $rows = $ctx->applyPeriod($q->attendance(), 'attendance_records.work_date')
                ->selectRaw(
                    'attendance_records.status as status, count(*) as total, '
                    .'sum(case when attendance_records.late_minutes > 0 then 1 else 0 end) as late, '
                    .'sum(case when attendance_records.late_minutes > 0 then attendance_records.late_minutes else 0 end) as late_minutes, '
                    .'sum(case when attendance_records.early_departure_minutes > 0 then 1 else 0 end) as early'
                )
                ->groupBy('attendance_records.status')
                ->orderBy('attendance_records.status')
                ->get();

            $late = (int) $rows->sum('late');
            $early = (int) $rows->sum('early');
            $averageLate = $late > 0 ? (string) round((int) $rows->sum('late_minutes') / $late) : '0';

            $r->section('Attendance in the period', ['status' => 'Status', 'total' => 'Records', 'late' => 'Late arrivals', 'early' => 'Early departures'], $rows->map(fn ($a) => [
                'status' => Support::humanize($a->status), 'total' => (int) $a->total, 'late' => (int) $a->late, 'early' => (int) $a->early,
            ])->all());

            if ($rows->isNotEmpty()) {
                $r->chart('Attendance by status', $rows->map(fn ($a): array => [
                    'key' => (string) $a->status,
                    'label' => Support::humanize($a->status),
                    'value' => (int) $a->total,
                ])->all(), 'donut');
            }

            $r->chart('Punctuality', [
                ['key' => 'late', 'label' => 'Late arrivals', 'value' => $late],
                ['key' => 'early', 'label' => 'Early departures', 'value' => $early],
            ], 'column', 'Average '.$averageLate.' minutes late');
        }

        // Training and documents that expire (counts only)
        $window = (int) config('reports.training_expiry_days', 60);
        $until = $ctx->today->addDays($window)->toDateString();
        $training = fn () => DB::table('employee_training_records as t')
            ->whereNull('t.deleted_at')
            ->whereNotNull('t.expires_on')
            ->whereIn('t.employee_profile_id', $q->employeeIds());

        $expired = $training()->where('t.expires_on', '<', $today)->count();
        $expiring = $training()->where('t.expires_on', '>=', $today)->where('t.expires_on', '<=', $until)->count();

        $trainingRows = [
            ['key' => 'training', 'label' => 'Training', 'values' => ['expired' => $expired, 'expiring' => $expiring]],
        ];

        if ($user->can('employees.view_documents')) {
            $documents = fn () => DB::table('employee_documents as d')
                ->whereNull('d.deleted_at')
                ->whereNotNull('d.expires_on')
                ->whereIn('d.employee_profile_id', $q->employeeIds());
            $documentsExpired = $documents()->where('d.expires_on', '<', $today)->count();
            $documentsExpiring = $documents()->where('d.expires_on', '>=', $today)->where('d.expires_on', '<=', $until)->count();

            $trainingRows[] = ['key' => 'documents', 'label' => 'Employment documents', 'values' => ['expired' => $documentsExpired, 'expiring' => $documentsExpiring]];
        }

        $r->seriesChart('Training and documents', $trainingRows, [
            ['key' => 'expired', 'label' => 'Expired', 'color' => '#d92d20'],
            ['key' => 'expiring', 'label' => 'Expiring', 'color' => '#f59e0b'],
        ]);

        $r->note('Training and documents expiring counts the next '.$window.' days. Counts only. Open each employee record for details; sensitive fields are never included in reports.');

        return $r;
    }
}
