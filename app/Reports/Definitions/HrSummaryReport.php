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
        $r = ReportResult::make();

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

        $r->card('Active employees', $active, $other.' with another status')
            ->card('Joined in period', $joiners, null, 'good')
            ->card('Left in period', $leavers, null, $leavers > 0 ? 'warn' : 'neutral');

        $unitRows = [];

        foreach ($byUnit as $id => $v) {
            $unitRows[] = ['unit' => $id === 0 ? 'No department' : ($units[$id] ?? 'Unit #'.$id), 'active' => $v['active'], 'other' => $v['other'], 'total' => $v['active'] + $v['other']];
        }

        usort($unitRows, fn (array $a, array $b) => strcasecmp($a['unit'], $b['unit']));
        $r->section('Headcount by department', ['unit' => 'Department', 'active' => 'Active', 'other' => 'Other status', 'total' => 'Total'], $unitRows, 'Home department of each employee record.');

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

            $r->card('Onboarding in progress', $cases->where('type', 'onboarding')->count())
                ->card('Offboarding in progress', $cases->where('type', 'offboarding')->count());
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

            $r->card('On leave today', $onLeave)
                ->card('Leave requests awaiting decision', $pending, 'All dates', $pending > 0 ? 'warn' : 'good')
                ->card('Approved leave days', (float) $types->sum('approved_days'), 'Requests starting in the period');
            $r->section('Leave requests starting in the period', [
                'type' => 'Leave type', 'total' => 'Requests', 'approved' => 'Approved', 'pending' => 'Pending', 'rejected' => 'Rejected', 'days' => 'Approved days',
            ], $types->map(fn ($t) => [
                'type' => $t->type, 'total' => (int) $t->total, 'approved' => (int) $t->approved, 'pending' => (int) $t->pending,
                'rejected' => (int) $t->rejected, 'days' => (float) $t->approved_days,
            ])->all());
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

            $total = (int) $rows->sum('total');
            $late = (int) $rows->sum('late');

            $r->card('Attendance records', $total)
                ->card('Late arrivals', $late, Support::pct($late, $total).' of records', $late > 0 ? 'warn' : 'good')
                ->card('Average minutes late', $late > 0 ? round((int) $rows->sum('late_minutes') / $late) : '—');
            $r->section('Attendance in the period', ['status' => 'Status', 'total' => 'Records', 'late' => 'Late arrivals', 'early' => 'Early departures'], $rows->map(fn ($a) => [
                'status' => Support::humanize($a->status), 'total' => (int) $a->total, 'late' => (int) $a->late, 'early' => (int) $a->early,
            ])->all());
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

        $r->card('Training expired', $expired, null, $expired > 0 ? 'bad' : 'good')
            ->card('Training expiring', $expiring, 'Within '.$window.' days', $expiring > 0 ? 'warn' : 'good');

        if ($user->can('employees.view_documents')) {
            $documents = fn () => DB::table('employee_documents as d')
                ->whereNull('d.deleted_at')
                ->whereNotNull('d.expires_on')
                ->whereIn('d.employee_profile_id', $q->employeeIds());

            $r->card('Employment documents expired', $documents()->where('d.expires_on', '<', $today)->count(), null, 'warn')
                ->card('Employment documents expiring', $documents()->where('d.expires_on', '>=', $today)->where('d.expires_on', '<=', $until)->count(), 'Within '.$window.' days');
        }

        $r->note('Counts only. Open each employee record for details; sensitive fields are never included in reports.');

        return $r;
    }
}
