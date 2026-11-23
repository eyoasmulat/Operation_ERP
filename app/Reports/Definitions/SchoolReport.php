<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

final class SchoolReport extends Report
{
    public function key(): string
    {
        return 'school-report';
    }

    public function title(): string
    {
        return 'School Report';
    }

    public function description(): string
    {
        return 'Comprehensive visibility across school onboarding progression, implementation checklist accountability, KYC compliance status, and branch enrollment rollups.';
    }

    public function group(): string
    {
        return 'CRM';
    }

    public function requires(): array
    {
        return ['crm_customers.view'];
    }

    public function defaultPreset(): string
    {
        return 'all';
    }

    /**
     * Supported report filters.
     *
     * @return list<string>
     */
    public function filters(): array
    {
        return [
            'period',
            'unit',
            'project',
            'user',
            'school_stage',
            'kyc_status',
            'school_status',
        ];
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $today = $ctx->todayDate();
        $now = now();
        $cap = (int) config('reports.aggregate_limit', 50000);
        $stageConfigs = (array) config('crm_schools.stages', []);
        $kycLabels = (array) config('crm_schools.kyc_statuses', []);
        $statusLabels = (array) config('crm_schools.statuses', []);

        $hasPeriod = $ctx->hasPeriod();

        /*
         * 1. Query Schools with scope & filters
         */
        $schoolsQuery = $this->queries($ctx)->schools();

        if ($hasPeriod) {
            $schoolsQuery->where('crm_schools.created_at', '>=', $ctx->fromTs())
                ->where('crm_schools.created_at', '<=', $ctx->toTs());
        }

        if ($ctx->schoolStage !== null) {
            $schoolsQuery->where('crm_schools.onboarding_stage', $ctx->schoolStage);
        }

        if ($ctx->kycStatus !== null) {
            $schoolsQuery->where('crm_schools.kyc_status', $ctx->kycStatus);
        }

        if ($ctx->schoolStatus !== null) {
            $schoolsQuery->where('crm_schools.status', $ctx->schoolStatus);
        }

        if ($ctx->district !== null) {
            $schoolsQuery->where('crm_schools.district_name', $ctx->district);
        }

        if ($ctx->schoolTypeId !== null) {
            $schoolsQuery->where('crm_schools.school_type_id', $ctx->schoolTypeId);
        }

        $schools = $schoolsQuery
            ->leftJoin('organizational_units', 'organizational_units.id', '=', 'crm_schools.organizational_unit_id')
            ->leftJoin('projects', 'projects.id', '=', 'crm_schools.project_id')
            ->select([
                'crm_schools.id',
                'crm_schools.number',
                'crm_schools.name',
                'crm_schools.code',
                'crm_schools.district_name',
                'crm_schools.bank_manager_branch_name',
                'crm_schools.bank_manager_name',
                'crm_schools.bank_manager_phone',
                'crm_schools.contact_name',
                'crm_schools.contact_phone',
                'crm_schools.contact_email',
                'crm_schools.total_student_count',
                'crm_schools.grade_from',
                'crm_schools.grade_to',
                'crm_schools.sales_owner_id',
                'crm_schools.implementation_owner_id',
                'crm_schools.onboarding_stage',
                'crm_schools.status',
                'crm_schools.stage_entered_at',
                'crm_schools.go_live_at',
                'crm_schools.kyc_status',
                'crm_schools.kyc_sent_at',
                'crm_schools.kyc_received_at',
                'crm_schools.kyc_verified_at',
                'crm_schools.kyc_verified_by',
                'crm_schools.created_at',
                'organizational_units.name as unit_name',
                'projects.project_number',
                'projects.name as project_name',
            ])
            ->orderByDesc('crm_schools.created_at')
            ->orderByDesc('crm_schools.id')
            ->limit($cap + 1)
            ->get();

        $truncated = $schools->count() > $ctx->limit;
        $allSchools = $schools->take($cap);
        $schoolIds = $allSchools->pluck('id')->map(fn ($id) => (int) $id)->all();

        $r = ReportResult::make()->skipSectionCharts();

        if ($allSchools->isEmpty()) {
            $this->buildEmptyState($r, $ctx->limit);
            $r->note('Reporting period: '.($hasPeriod ? $ctx->periodLabel() : 'All Dates').'. No accessible schools found matching the selected filters.');

            return $r;
        }

        /*
         * 2. Query Child Checklist Items & Branches
         */
        $checklistItems = DB::table('crm_school_checklist_items')
            ->whereIn('school_id', $schoolIds)
            ->select([
                'id',
                'school_id',
                'stage_id',
                'stage_key',
                'group_name',
                'title',
                'description',
                'status',
                'assigned_to_user_id',
                'due_date',
                'completed_at',
                'completed_by_user_id',
                'created_at',
            ])
            ->orderBy('due_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $branches = DB::table('crm_school_branches')
            ->whereIn('school_id', $schoolIds)
            ->select([
                'id',
                'school_id',
                'name',
                'address',
                'contact_name',
                'contact_phone',
                'student_count',
                'grade_from',
                'grade_to',
                'is_main',
                'created_at',
            ])
            ->orderBy('school_id', 'asc')
            ->orderByDesc('is_main')
            ->orderBy('name', 'asc')
            ->get();

        $branchesBySchool = $branches->groupBy('school_id');
        $checklistBySchool = $checklistItems->groupBy('school_id');

        /*
         * 3. Collect User Names for Owners & Assignees
         */
        $userIds = collect();
        foreach ($allSchools as $s) {
            if ($s->sales_owner_id) {
                $userIds->push((int) $s->sales_owner_id);
            }
            if ($s->implementation_owner_id) {
                $userIds->push((int) $s->implementation_owner_id);
            }
            if ($s->kyc_verified_by) {
                $userIds->push((int) $s->kyc_verified_by);
            }
        }
        foreach ($checklistItems as $ci) {
            if ($ci->assigned_to_user_id) {
                $userIds->push((int) $ci->assigned_to_user_id);
            }
            if ($ci->completed_by_user_id) {
                $userIds->push((int) $ci->completed_by_user_id);
            }
        }
        $users = Support::userNames($userIds->unique()->values());

        /*
         * 4. Calculate Aggregate Metrics
         */
        $totalSchools = $allSchools->count();
        $activeSchools = 0;
        $onboardingSchools = 0;
        $overdueStagesCount = 0;
        $totalGoLiveDays = 0;
        $liveDaysCount = 0;

        $kycVerified = 0;
        $kycPending = 0;
        $kycSent = 0;
        $kycNotSent = 0;
        $kycReturned = 0;

        $stageCounts = [];
        foreach ($stageConfigs as $stageKey => $stageInfo) {
            $stageCounts[$stageKey] = [
                'label' => $stageInfo['label'] ?? ucfirst(str_replace('_', ' ', (string) $stageKey)),
                'count' => 0,
            ];
        }

        $totalStudents = 0;
        $multiBranchSchools = 0;

        foreach ($allSchools as $school) {
            $stage = $school->onboarding_stage ?: 'lead';
            $status = $school->status ?: 'onboarding';

            if (! isset($stageCounts[$stage])) {
                $stageCounts[$stage] = [
                    'label' => ucfirst(str_replace('_', ' ', (string) $stage)),
                    'count' => 0,
                ];
            }
            $stageCounts[$stage]['count']++;

            if ($status === 'active' || $stage === 'go_live' || $stage === 'payments_started' || $stage === 'support_customer_success') {
                $activeSchools++;
            } else {
                $onboardingSchools++;
            }

            // Check stage SLA delay
            $stageDueDays = (int) ($stageConfigs[$stage]['default_due_days'] ?? 14);
            $stageEntry = $school->stage_entered_at ?: $school->created_at;
            $daysInStage = $stageEntry ? max(0, (int) Carbon::parse($stageEntry)->diffInDays($now)) : 0;
            if ($daysInStage > $stageDueDays && ! in_array($stage, ['go_live', 'payments_started', 'support_customer_success'], true)) {
                $overdueStagesCount++;
            }

            // Go-live duration
            if ($school->go_live_at && $school->created_at) {
                $glDays = max(0, (int) Carbon::parse($school->created_at)->diffInDays(Carbon::parse($school->go_live_at)));
                $totalGoLiveDays += $glDays;
                $liveDaysCount++;
            }

            // KYC tracking
            $kyc = $school->kyc_status ?: 'not_sent';
            if ($kyc === 'verified') {
                $kycVerified++;
            } elseif ($kyc === 'received') {
                $kycPending++;
            } elseif ($kyc === 'sent') {
                $kycSent++;
            } elseif ($kyc === 'returned') {
                $kycReturned++;
            } else {
                $kycNotSent++;
            }

            // Enrollment & Branches
            $schoolBranches = $branchesBySchool->get($school->id, collect());
            if ($schoolBranches->count() > 1) {
                $multiBranchSchools++;
            }
            $branchStudents = (int) $schoolBranches->sum('student_count');
            $schoolStudents = (int) $school->total_student_count;
            $totalStudents += max($schoolStudents, $branchStudents);
        }

        $avgDaysToGoLive = $liveDaysCount > 0 ? (int) round($totalGoLiveDays / $liveDaysCount) : null;
        $kycVerificationRate = $totalSchools > 0 ? (int) round(($kycVerified / $totalSchools) * 100) : 0;

        // Checklist aggregates
        $totalChecklistTasks = $checklistItems->count();
        $completedChecklistTasks = $checklistItems->where('status', 'completed')->count();
        $overdueChecklistTasks = $checklistItems->filter(function ($item) use ($today) {
            return $item->status !== 'completed' && $item->status !== 'skipped' && $item->due_date && $item->due_date < $today;
        })->count();
        $checklistCompletionRate = $totalChecklistTasks > 0 ? (int) round(($completedChecklistTasks / $totalChecklistTasks) * 100) : 0;
        $totalBranches = $branches->count();

        /*
         * 5. Previous Period Comparisons
         */
        $prevData = null;
        $prevPeriod = $hasPeriod ? $ctx->previousPeriod() : null;
        if ($prevPeriod !== null) {
            $prevSchools = $this->queries($ctx)->schools()
                ->where('crm_schools.created_at', '>=', $prevPeriod[0]->format('Y-m-d').' 00:00:00')
                ->where('crm_schools.created_at', '<=', $prevPeriod[1]->format('Y-m-d').' 23:59:59')
                ->select(['id', 'status', 'onboarding_stage', 'kyc_status', 'total_student_count'])
                ->get();

            $prevTotal = $prevSchools->count();
            $prevActive = $prevSchools->whereIn('status', ['active'])->count();
            $prevOnboarding = $prevTotal - $prevActive;
            $prevKycVerified = $prevSchools->where('kyc_status', 'verified')->count();
            $prevStudents = (int) $prevSchools->sum('total_student_count');
            $prevRate = $prevTotal > 0 ? (int) round(($prevKycVerified / $prevTotal) * 100) : 0;

            $prevData = [
                'total' => $prevTotal,
                'active' => $prevActive,
                'onboarding' => $prevOnboarding,
                'kyc_verified' => $prevKycVerified,
                'students' => $prevStudents,
                'kyc_rate' => $prevRate,
            ];
        }

        $cmp = fn ($key, $curr, $rev = false) => $prevData !== null ? $this->comparison($curr, $prevData[$key] ?? null, $rev) : null;

        /*
         * 6. BUILD THE 14 KPI CARDS (Grouped)
         */
        // Group 1: Onboarding Funnel Summary
        $r->card('Total Schools', $totalSchools, 'Registered schools in current scope', 'neutral', $cmp('total', $totalSchools), 'School Onboarding Summary');
        $r->card('Active (Go-Live)', $activeSchools, 'Schools fully operational in production', 'good', $cmp('active', $activeSchools), 'School Onboarding Summary');
        $r->card('In Onboarding', $onboardingSchools, 'Schools progressing through stages', 'neutral', $cmp('onboarding', $onboardingSchools), 'School Onboarding Summary');
        $r->card('Stage SLA Overdue', $overdueStagesCount, 'Schools exceeding standard days in stage', $overdueStagesCount > 0 ? 'bad' : 'good', null, 'School Onboarding Summary');
        $r->card('Avg Days to Go-Live', $avgDaysToGoLive !== null ? $avgDaysToGoLive.'d' : '—', 'Average speed from kickoff to live production', 'neutral', null, 'School Onboarding Summary');

        // Group 2: KYC & Compliance Health
        $r->card('KYC Verified', $kycVerified, 'Validated with signed compliance agreements', 'good', $cmp('kyc_verified', $kycVerified), 'KYC & Compliance Health');
        $r->card('KYC Pending Review', $kycPending + $kycSent, 'Documents submitted or awaiting bank review', $kycPending > 0 ? 'warn' : 'neutral', null, 'KYC & Compliance Health');
        $r->card(
            'KYC Verification Rate',
            $kycVerificationRate.'%',
            'Percentage of total schools verified for payments',
            $kycVerificationRate >= 80 ? 'good' : ($kycVerificationRate >= 50 ? 'warn' : 'bad'),
            $prevData !== null ? $this->comparison($kycVerificationRate, $prevData['kyc_rate'] ?? null, false, true) : null,
            'KYC & Compliance Health'
        );

        // Group 3: Checklist & Implementation Accountability
        $r->card('Checklist Tasks', $totalChecklistTasks, 'Total required onboarding milestones', 'neutral', null, 'Implementation Accountability');
        $r->card('Tasks Completed', $completedChecklistTasks, 'Successfully signed off implementation tasks', 'good', null, 'Implementation Accountability');
        $r->card('Overdue Tasks', $overdueChecklistTasks, 'Checklist tasks past their milestone target', $overdueChecklistTasks > 0 ? 'bad' : 'good', null, 'Implementation Accountability');
        $r->card(
            'Checklist Completion Rate',
            $checklistCompletionRate.'%',
            'Overall milestone implementation sign-off rate',
            $checklistCompletionRate >= 80 ? 'good' : ($checklistCompletionRate >= 50 ? 'warn' : 'bad'),
            null,
            'Implementation Accountability'
        );

        // Group 4: Campus & Student Capacity
        $r->card('Campus Branches', $totalBranches, 'Registered sub-campuses & branches', 'neutral', null, 'Campus & Student Capacity');
        $r->card('Enrolled Students', number_format($totalStudents), 'Combined student enrollment volume', 'neutral', $cmp('students', $totalStudents), 'Campus & Student Capacity');

        /*
         * 7. CHARTS
         */
        // 1. Stage Funnel Distribution
        $stageChartPoints = [];
        foreach ($stageCounts as $sKey => $sData) {
            $stageChartPoints[] = [
                'key' => $sKey,
                'label' => $sData['label'],
                'value' => $sData['count'],
            ];
        }
        $r->chart('Onboarding stage distribution', $stageChartPoints, 'bar', 'Schools in stage');

        // 2. KYC Compliance Breakdown
        $r->chart('KYC compliance breakdown', [
            ['key' => 'verified', 'label' => 'Verified', 'value' => $kycVerified],
            ['key' => 'received', 'label' => 'Received (Pending)', 'value' => $kycPending],
            ['key' => 'sent', 'label' => 'Sent to School', 'value' => $kycSent],
            ['key' => 'not_sent', 'label' => 'Not Sent', 'value' => $kycNotSent],
            ['key' => 'returned', 'label' => 'Returned for Fixes', 'value' => $kycReturned],
        ], 'donut', 'Schools');

        // 3. Checklist Task Execution Status
        $r->chart('Checklist task execution status', [
            ['key' => 'completed', 'label' => 'Completed', 'value' => $completedChecklistTasks],
            ['key' => 'pending', 'label' => 'Pending / Active', 'value' => max(0, $totalChecklistTasks - $completedChecklistTasks - $overdueChecklistTasks)],
            ['key' => 'overdue', 'label' => 'Overdue', 'value' => $overdueChecklistTasks],
        ], 'bar', 'Milestones');

        /*
         * 8. SECTIONS (Data Tables)
         */
        // Section 1: School Directory & Onboarding Progression
        $schoolRows = $allSchools->take($ctx->limit)->map(function ($s) use ($users, $stageConfigs, $statusLabels, $kycLabels, $now) {
            $stageKey = $s->onboarding_stage ?: 'lead';
            $stageLabel = $stageConfigs[$stageKey]['label'] ?? ucfirst(str_replace('_', ' ', $stageKey));
            $stageEntry = $s->stage_entered_at ?: $s->created_at;
            $daysInStage = $stageEntry ? max(0, (int) Carbon::parse($stageEntry)->diffInDays($now)) : 0;
            $stageDue = (int) ($stageConfigs[$stageKey]['default_due_days'] ?? 14);
            $isOverdue = $daysInStage > $stageDue && ! in_array($stageKey, ['go_live', 'payments_started', 'support_customer_success'], true);

            return [
                'number' => Support::link((string) $s->number, '/crm/schools/'.$s->id),
                'name' => (string) $s->name,
                'district' => (string) ($s->district_name ?: ($s->bank_manager_branch_name ?: '—')),
                'stage' => $stageLabel,
                'stage_days' => $isOverdue ? $daysInStage.'d (Overdue by '.($daysInStage - $stageDue).'d)' : $daysInStage.'d',
                'status' => $statusLabels[$s->status] ?? ucfirst((string) $s->status),
                'kyc' => $kycLabels[$s->kyc_status] ?? ucfirst(str_replace('_', ' ', (string) $s->kyc_status)),
                'sales_owner' => $s->sales_owner_id ? ($users[(int) $s->sales_owner_id] ?? 'User #'.$s->sales_owner_id) : 'Unassigned',
                'impl_owner' => $s->implementation_owner_id ? ($users[(int) $s->implementation_owner_id] ?? 'User #'.$s->implementation_owner_id) : 'Unassigned',
                'students' => number_format((int) $s->total_student_count),
                'created' => Support::date($s->created_at),
            ];
        })->all();

        $r->section(
            'School Onboarding Directory',
            [
                'number' => 'School #',
                'name' => 'School Name',
                'district' => 'District / Branch',
                'stage' => 'Onboarding Stage',
                'stage_days' => 'Days in Stage',
                'status' => 'Status',
                'kyc' => 'KYC Status',
                'sales_owner' => 'Sales Owner',
                'impl_owner' => 'Implementation Lead',
                'students' => 'Students',
                'created' => 'Registered Date',
            ],
            $schoolRows,
            'Active and onboarding schools with stage progression and operational ownership.',
            $truncated
        );

        // Section 2: Implementation Checklist & Milestone Accountability
        $schoolNames = $allSchools->pluck('name', 'id')->all();
        $schoolNumbers = $allSchools->pluck('number', 'id')->all();

        $checklistRows = $checklistItems->take($ctx->limit)->map(function ($item) use ($schoolNames, $schoolNumbers, $users, $today) {
            $sid = (int) $item->school_id;
            $sName = $schoolNames[$sid] ?? 'School #'.$sid;
            $sNumber = $schoolNumbers[$sid] ?? '';
            $isDone = $item->status === 'completed';
            $isLate = ! $isDone && $item->status !== 'skipped' && $item->due_date && $item->due_date < $today;
            $delayDays = $isLate ? max(0, (int) Support::days($item->due_date, $today)) : null;

            return [
                'school' => Support::link($sNumber ? $sNumber.' · '.$sName : $sName, '/crm/schools/'.$sid),
                'stage' => ucfirst(str_replace('_', ' ', (string) $item->stage_key)),
                'task' => (string) $item->title,
                'assignee' => $item->assigned_to_user_id ? ($users[(int) $item->assigned_to_user_id] ?? 'User #'.$item->assigned_to_user_id) : 'Unassigned',
                'due' => Support::date($item->due_date),
                'status' => ucfirst((string) $item->status),
                'completed' => Support::date($item->completed_at),
                'delay' => $delayDays !== null ? $delayDays.'d late' : ($isDone ? 'Completed' : 'On track'),
            ];
        })->all();

        $r->section(
            'Implementation Checklist & Milestone Accountability',
            [
                'school' => 'School',
                'stage' => 'Stage',
                'task' => 'Checklist Task',
                'assignee' => 'Assignee',
                'due' => 'Target Due Date',
                'status' => 'Task Status',
                'completed' => 'Completed On',
                'delay' => 'SLA Status / Delay',
            ],
            $checklistRows,
            'Stage-by-stage implementation milestones, owner assignments, and delay tracking.',
            $checklistItems->count() > $ctx->limit
        );

        // Section 3: School KYC & Compliance Verification Queue
        $kycRows = $allSchools->where('kyc_status', '!=', 'not_sent')->take($ctx->limit)->map(function ($s) use ($users, $kycLabels) {
            return [
                'school' => Support::link((string) $s->name, '/crm/schools/'.$s->id),
                'district' => (string) ($s->district_name ?: '—'),
                'kyc_status' => $kycLabels[$s->kyc_status] ?? ucfirst(str_replace('_', ' ', (string) $s->kyc_status)),
                'sent_at' => Support::date($s->kyc_sent_at),
                'received_at' => Support::date($s->kyc_received_at),
                'verified_at' => Support::date($s->kyc_verified_at),
                'verified_by' => $s->kyc_verified_by ? ($users[(int) $s->kyc_verified_by] ?? 'User #'.$s->kyc_verified_by) : '—',
                'bank_manager' => (string) ($s->bank_manager_name ?: ($s->contact_name ?: '—')),
                'contact_phone' => (string) ($s->bank_manager_phone ?: ($s->contact_phone ?: '—')),
            ];
        })->values()->all();

        $r->section(
            'School KYC Compliance & Verification Queue',
            [
                'school' => 'School',
                'district' => 'District',
                'kyc_status' => 'KYC Status',
                'sent_at' => 'Agreement Sent',
                'received_at' => 'Docs Received',
                'verified_at' => 'Verified At',
                'verified_by' => 'Verified By',
                'bank_manager' => 'Bank / School Contact',
                'contact_phone' => 'Phone',
            ],
            $kycRows,
            'Merchant KYC compliance records, signed agreements, and verification review history.',
            $allSchools->where('kyc_status', '!=', 'not_sent')->count() > $ctx->limit
        );

        // Section 4: School Branches & Campus Enrollment Rollup
        $branchRows = $branches->take($ctx->limit)->map(function ($b) use ($schoolNames) {
            $sid = (int) $b->school_id;
            $sName = $schoolNames[$sid] ?? 'School #'.$sid;

            return [
                'school' => Support::link($sName, '/crm/schools/'.$sid),
                'branch' => (string) $b->name,
                'address' => (string) ($b->address ?: '—'),
                'contact' => (string) ($b->contact_name ?: '—'),
                'phone' => (string) ($b->contact_phone ?: '—'),
                'grades' => ($b->grade_from || $b->grade_to) ? ($b->grade_from ?: 'K').' - '.($b->grade_to ?: '12') : 'All Grades',
                'students' => number_format((int) $b->student_count),
                'is_main' => $b->is_main ? 'Main Campus' : 'Branch Campus',
            ];
        })->all();

        $r->section(
            'School Branches & Campus Enrollment Rollup',
            [
                'school' => 'Parent School',
                'branch' => 'Campus / Branch',
                'address' => 'Location Address',
                'contact' => 'Campus Contact',
                'phone' => 'Phone',
                'grades' => 'Grades Served',
                'students' => 'Enrolled Students',
                'is_main' => 'Campus Type',
            ],
            $branchRows,
            'Multi-campus infrastructure, student distribution, and physical branch facilities.',
            $branches->count() > $ctx->limit
        );

        $r->note('School operations report generated with live database rollups across '.number_format($totalSchools).' schools, '.number_format($totalBranches).' campuses, and '.number_format($totalChecklistTasks).' implementation tasks.');

        return $r;
    }

    private function buildEmptyState(ReportResult $r, int $limit): void
    {
        $r->card('Total Schools', 0, 'No matching records', 'neutral');
        $r->card('Active (Go-Live)', 0, 'No matching records', 'neutral');
        $r->card('In Onboarding', 0, 'No matching records', 'neutral');
        $r->card('KYC Verified', 0, 'No matching records', 'neutral');
        $r->card('Checklist Tasks', 0, 'No matching records', 'neutral');
        $r->card('Enrolled Students', 0, 'No matching records', 'neutral');

        $r->chart('Onboarding stage distribution', [], 'bar', 'Schools');
        $r->chart('KYC compliance breakdown', [], 'donut', 'Schools');

        $r->section('School Onboarding Directory', [
            'number' => 'School #', 'name' => 'School Name', 'district' => 'District / Branch',
            'stage' => 'Stage', 'status' => 'Status', 'kyc' => 'KYC Status', 'students' => 'Students',
        ], [], 'No schools found for the current selection.');

        $r->section('Implementation Checklist & Milestone Accountability', [
            'school' => 'School', 'stage' => 'Stage', 'task' => 'Task', 'assignee' => 'Assignee', 'status' => 'Status',
        ], [], 'No checklist tasks found.');

        $r->section('School KYC Compliance & Verification Queue', [
            'school' => 'School', 'district' => 'District', 'kyc_status' => 'KYC Status', 'verified_at' => 'Verified At',
        ], [], 'No KYC records found.');

        $r->section('School Branches & Campus Enrollment Rollup', [
            'school' => 'Parent School', 'branch' => 'Campus / Branch', 'students' => 'Enrolled Students',
        ], [], 'No campus branches found.');
    }

    private function comparison(
        int|float $current,
        int|float|null $previous,
        bool $lowerIsBetter = false,
        bool $percentagePoints = false,
    ): ?array {
        if ($previous === null) {
            return null;
        }

        $difference = round($current - $previous, 1);
        $direction = $difference > 0 ? 'up' : ($difference < 0 ? 'down' : 'flat');
        $tone = $direction === 'flat'
            ? 'neutral'
            : (($direction === 'up') !== $lowerIsBetter ? 'good' : 'bad');
        $differenceLabel = ($difference > 0 ? '+' : '').$difference.($percentagePoints ? ' pp' : '');

        return [
            'previous' => $previous,
            'difference' => $difference,
            'direction' => $direction,
            'tone' => $tone,
            'label' => 'vs previous period',
            'difference_label' => $differenceLabel,
        ];
    }
}
