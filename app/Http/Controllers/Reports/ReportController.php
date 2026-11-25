<?php

namespace App\Http\Controllers\Reports;

use App\Authorization\AccessResolver;
use App\Http\Controllers\Controller;
use App\Models\OrganizationalUnit;
use App\Models\TicketCategory;
use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportQueries;
use App\Reports\ReportRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class ReportController extends Controller
{
    public function __construct(private readonly ReportRegistry $reports)
    {
    }

    public function index(Request $request): Response
    {
        $available = $this->reports->availableTo($request->user());
        $groups = [];

        foreach (ReportRegistry::GROUPS as $group) {
            $items = [];

            foreach ($available as $report) {
                if ($report->key() === 'timesheet-hours-utilization') {
                    continue;
                }

                if ($report->group() === $group) {
                    $items[] = ['key' => $report->key(), 'title' => $report->title(), 'description' => $report->description()];
                }
            }

            if ($items !== []) {
                $groups[] = ['name' => $group, 'reports' => $items];
            }
        }

        return Inertia::render('reports/index', ['groups' => $groups]);
    }

    public function catalog(Request $request): JsonResponse
    {
        $group = trim((string) $request->query('group', ''));
        $rows = [];

        foreach ($this->reports->availableTo($request->user()) as $report) {
            if ($report->key() === 'timesheet-hours-utilization') {
                continue;
            }

            if ($group !== '' && $report->group() !== $group) {
                continue;
            }

            $rows[] = [
                'group' => $report->group(),
                'title' => $report->title(),
                'description' => $report->description(),
                '_href_title' => '/reports/' . $report->key(),
            ];
        }

        return DataTables::of($rows)->make(true);
    }

    public function show(Request $request, string $report): Response
    {
        $definition = $this->resolve($request, $report);
        $ctx = ReportContext::make($request->user(), $definition, $request->query(), (int) config('reports.row_limit', 500));
        $result = $definition->run($ctx);

        return Inertia::render('reports/show', [
            'report' => [
                'key' => $definition->key(),
                'title' => $definition->title(),
                'description' => $definition->description(),
                'group' => $definition->group(),
                'filters' => $definition->filters(),
            ],
            'filters' => $ctx->toFilterArray(),
            'presets' => collect(ReportContext::PRESETS)->map(fn(string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'options' => $this->options($ctx, $definition),
            'periodLabel' => $definition->filters() === [] || (!in_array('period', $definition->filters(), true) && !in_array('date', $definition->filters(), true))
                ? null
                : $ctx->periodLabel(),
            'generatedAt' => now()->format('Y-m-d H:i'),
            'result' => $result->toArray(),
            'can' => ['export' => $request->user()->can('reports.export')],
        ]);
    }

    public function data(Request $request, string $report): JsonResponse
    {
        if ($report === 'timesheet-hours-utilization') {
            $report = 'timesheet-compliance';
        }

        $definition = $this->resolve($request, $report);
        $ctx = ReportContext::make($request->user(), $definition, $request->query(), (int) config('reports.row_limit', 500));

        return $definition->run($ctx)->toDataTable(max(0, $request->integer('section')));
    }

    public function export(Request $request, string $report): StreamedResponse
    {
        if ($report === 'timesheet-hours-utilization') {
            $report = 'timesheet-compliance';
        }

        $definition = $this->resolve($request, $report);
        $ctx = ReportContext::make($request->user(), $definition, $request->query(), (int) config('reports.export_row_limit', 10000));

        // Built before streaming, so a failure is a normal error page and not a half-written file.
        $result = $definition->run($ctx);

        Log::notice('Report exported', [
            'report' => $definition->key(),
            'user_id' => $request->user()->getKey(),
            'filters' => $ctx->toFilterArray(),
            'ip' => $request->ip(),
        ]);

        $sectionIndex = $request->has('section') ? $request->integer('section') : null;
        $search = trim((string) $request->input('search', ''));

        if ($sectionIndex !== null && $search !== '') {
            $result->filterSectionRows($sectionIndex, $search);
        }

        $sectionSuffix = '';

        $sectionSuffix = '';

        if ($sectionIndex !== null && isset($result->sections[$sectionIndex])) {
            $sectionSuffix = '-' . Str::slug($result->sections[$sectionIndex]['title']);
        }

        $format = strtolower((string) $request->input('format', 'csv'));
        $extension = $format === 'xlsx' ? 'xlsx' : 'csv';
        $filename = $definition->key() . $sectionSuffix . '-' . now()->format('Ymd-His') . '.' . $extension;
        $unitLabel = null;
        $projectLabel = null;
        $filename = $definition->key() . $sectionSuffix . '-' . now()->format('Ymd-His') . '.csv';
        $unitLabel = null;

        if (in_array('unit', $definition->filters(), true)) {
            if ($ctx->unitId === null) {
                $unitLabel = 'All accessible departments';
            } else {
                $units = OrganizationalUnit::query()->where('is_active', true);

                if (!$request->user()->can('organizational_units.view')) {
                if (! $request->user()->can('organizational_units.view')) {
                    $units->whereIn('id', app(AccessResolver::class)->unitIdsOf($request->user()));
                }

                $unitLabel = (string) ($units->where('id', $ctx->unitId)->value('name') ?? 'Selected department');
            }
        }

        if (in_array('project', $definition->filters(), true) && $ctx->projectId !== null) {
            $proj = DB::table('projects')->where('id', $ctx->projectId)->first(['project_number', 'name']);
            if ($proj) {
                $projectLabel = "{$proj->project_number} · {$proj->name}";
            }
        }

        $meta = [
            'title' => $definition->title(),
            'period' => $ctx->periodLabel(),
            'unit' => $unitLabel,
            'project' => $projectLabel,
            'generated' => now()->format('Y-m-d H:i'),
        ];

        if ($format === 'xlsx') {
            return response()->streamDownload(function () use ($result, $sectionIndex, $meta): void {
                $tempFile = tempnam(sys_get_temp_dir(), 'report_xlsx_');
                $result->writeXlsx($tempFile, $sectionIndex, $meta);

                $stream = fopen($tempFile, 'rb');
                fpassthru($stream);
                fclose($stream);

                @unlink($tempFile);
            }, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            ]);
        }

        return response()->streamDownload(function () use ($definition, $ctx, $result, $unitLabel, $projectLabel, $sectionIndex, $meta): void {
        return response()->streamDownload(function () use ($definition, $ctx, $result, $unitLabel, $sectionIndex): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            if ($sectionIndex === null) {
                if ($definition->key() === 'monthly-management') {
                    fputcsv($out, ['AIT Technology Operation ERP'], ',', '"', '\\');
                }

                fputcsv($out, [$definition->title()], ',', '"', '\\');
                fputcsv($out, ['Period', $ctx->periodLabel()], ',', '"', '\\');
                if ($unitLabel !== null) {
                    fputcsv($out, ['Department', $unitLabel], ',', '"', '\\');
                }
                if ($projectLabel !== null) {
                    fputcsv($out, ['Project', $projectLabel], ',', '"', '\\');
                }
                fputcsv($out, ['Generated', now()->format('Y-m-d H:i')], ',', '"', '\\');
                fputcsv($out, [], ',', '"', '\\');
            }

            $result->writeCsv($out, $sectionIndex, $meta);
            $result->writeCsv($out, $sectionIndex, [
                'title' => $definition->title(),
                'period' => $ctx->periodLabel(),
                'unit' => $unitLabel,
                'generated' => now()->format('Y-m-d H:i'),
            ]);

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function resolve(Request $request, string $key): Report
    {
        if ($key === 'timesheet-hours-utilization') {
            $key = 'timesheet-compliance';
        }

        $report = $this->reports->find($key);

        abort_if($report === null, 404);
        abort_unless($report->availableTo($request->user()), 403);

        return $report;
    }

    /**
     * Values for the filter drop-downs, limited to what the person may see.
     *
     * @return array{units: list<array<string, mixed>>, projects: list<array<string, mixed>>, users: list<array<string, mixed>>}
     */
    private function options(ReportContext $ctx, Report $report): array
    {
        $user = $ctx->user;
        $filters = $report->filters();
        $options = ['units' => [], 'projects' => [], 'users' => []];
        $q = new ReportQueries($ctx->neutral());

        if (in_array('unit', $filters, true)) {
            $units = OrganizationalUnit::query()->where('is_active', true)->orderBy('name');

            if (!$user->can('organizational_units.view')) {
                $units->whereIn('id', app(AccessResolver::class)->unitIdsOf($user));
            }

            $options['units'] = $units->get(['id', 'name'])->map(fn($u) => ['value' => (int) $u->id, 'label' => (string) $u->name])->all();
        }

        if (in_array('project', $filters, true)) {
            if ($user->can('projects.view')) {
                $options['projects'] = $q->projects()->orderBy('projects.project_number')->limit(300)
                    ->get(['projects.id', 'projects.project_number', 'projects.name'])
                    ->map(fn($p) => ['value' => (int) $p->id, 'label' => $p->project_number . ' · ' . $p->name])->all();
            } else {
                $visibleProjectIds = DB::table('time_entries')
                    ->whereIn('timesheet_id', $q->timesheets()->select('timesheets.id'))
                    ->whereNotNull('project_id')
                    ->distinct()
                    ->pluck('project_id');

                $options['projects'] = DB::table('projects')
                    ->whereIn('id', $visibleProjectIds)
                    ->whereNull('archived_at')
                    ->orderBy('project_number')
                    ->limit(300)
                    ->get(['id', 'project_number', 'name'])
                    ->map(fn($p) => ['value' => (int) $p->id, 'label' => $p->project_number . ' · ' . $p->name])->all();
            }

            if ($ctx->projectId !== null && !collect($options['projects'])->contains('value', $ctx->projectId)) {
                $sel = DB::table('projects')->where('id', $ctx->projectId)->first(['id', 'project_number', 'name']);
                if ($sel) {
                    array_unshift($options['projects'], ['value' => (int) $sel->id, 'label' => $sel->project_number . ' · ' . $sel->name]);
                }
            }
        }

        if (in_array('user', $filters, true) && $user->can('employees.view')) {
            $options['users'] = $q->employees()->whereNotNull('employee_profiles.user_id')->orderBy('employee_profiles.full_name')->limit(500)
                ->get(['employee_profiles.user_id', 'employee_profiles.full_name'])
                ->map(fn($e) => ['value' => (int) $e->user_id, 'label' => (string) $e->full_name])->all();
        }

        if (in_array('project_status', $filters, true)) {
            $options['project_statuses'] = $this->workflowStatusOptions('project', 'projects.statuses', [
                'planning' => 'Planning',
                'active' => 'Active',
                'in_progress' => 'In Progress',
                'on_hold' => 'On Hold',
                'at_risk' => 'At Risk',
                'completed' => 'Completed',
                'cancelled' => 'Cancelled',
            ]);
        }

        if (in_array('task_status', $filters, true)) {
            $options['task_statuses'] = $this->workflowStatusOptions('task', 'tasks.statuses');
        }

        if (in_array('ticket_priority', $filters, true)) {
            $options['ticket_priorities'] = $this->lookupOrConfigOptions('ticket_priorities', 'tickets.priorities', [
                'low' => 'Low',
                'medium' => 'Medium',
                'high' => 'High',
                'critical' => 'Critical',
            ]);
        }

        if (in_array('ticket_status', $filters, true)) {
            $options['ticket_statuses'] = $this->workflowStatusOptions('ticket', 'tickets.statuses');
        }

        if (in_array('ticket_category', $filters, true)) {
            $options['ticket_categories'] = TicketCategory::query()->where('is_active', true)
                ->orderBy('name')
                ->get(['id as value', 'name as label'])
                ->map(fn($c) => ['value' => (int) $c->value, 'label' => (string) $c->label])
                ->all();
        }

        if (in_array('workflow_area', $filters, true)) {
            $options['workflow_areas'] = [
                ['value' => 'department', 'label' => 'Department'],
                ['value' => 'project', 'label' => 'Project'],
                ['value' => 'bpo', 'label' => 'BPO / Client Service'],
            ];
        }

        if (in_array('meeting_status', $filters, true)) {
            $options['meeting_statuses'] = $this->workflowStatusOptions('meeting', 'meetings.statuses');
        }

        if (in_array('meeting_type', $filters, true)) {
            $options['meeting_types'] = [
                ['value' => 'department', 'label' => 'Department Meeting'],
                ['value' => 'project', 'label' => 'Project Meeting'],
                ['value' => 'crm', 'label' => 'CRM Meeting'],
            ];
        }

        if (in_array('action_item_status', $filters, true)) {
            $options['action_item_statuses'] = $this->lookupOrConfigOptions('action_item_statuses', 'meetings.action_item_statuses', [
                'open' => 'Open / Pending',
                'in_progress' => 'In Progress',
                'done' => 'Done / Completed',
                'overdue' => 'Overdue',
            ]);
        }

        if (in_array('commitment_status', $filters, true)) {
            $options['commitment_statuses'] = $this->lookupOrConfigOptions('commitment_statuses', 'weekly_plans.commitment_statuses', [
                'planned' => 'Planned',
                'in_progress' => 'In Progress',
                'completed' => 'Completed',
                'approved' => 'Approved',
                'missed' => 'Missed',
                'carried_over' => 'Carried Over',
                'cancelled' => 'Cancelled',
            ]);
        }

        if (in_array('carry_over_status', $filters, true)) {
            $options['carry_over_statuses'] = [
                ['value' => 'carried', 'label' => 'Carried Over'],
                ['value' => 'chronic', 'label' => 'Chronic Carry-Over (2+ wks)'],
                ['value' => 'not_carried', 'label' => 'Not Carried Over'],
            ];
        }

        if (in_array('delivery_health', $filters, true)) {
            $options['delivery_healths'] = [
                ['value' => 'on_track', 'label' => 'On Track'],
                ['value' => 'at_risk', 'label' => 'At Risk'],
                ['value' => 'delayed', 'label' => 'Delayed'],
                ['value' => 'completed', 'label' => 'Completed'],
            ];
        }

        if (in_array('milestone_status', $filters, true)) {
            $options['milestone_statuses'] = $this->lookupOrConfigOptions('milestone_statuses', 'projects.milestone_statuses', [
                'pending' => 'Pending',
                'in_progress' => 'In Progress',
                'completed' => 'Completed',
                'cancelled' => 'Cancelled',
            ]);
        }

        if (in_array('milestone_outcome', $filters, true)) {
            $options['milestone_outcomes'] = [
                ['value' => 'overdue', 'label' => 'Overdue'],
                ['value' => 'due_soon', 'label' => 'Due Soon (<= 7 days)'],
                ['value' => 'upcoming', 'label' => 'Upcoming'],
                ['value' => 'completed_on_time', 'label' => 'Completed On Time'],
                ['value' => 'completed_late', 'label' => 'Completed Late'],
                ['value' => 'cancelled', 'label' => 'Cancelled'],
                ['value' => 'no_date', 'label' => 'No Due Date'],
            ];
        }

        if (in_array('pipeline_stage', $filters, true)) {
            $options['pipeline_stages'] = DB::table('pipeline_stages')
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get(['id as value', 'name as label'])
                ->map(fn($s) => ['value' => (int) $s->value, 'label' => (string) $s->label])
                ->all();
        }

        if (in_array('deal_status', $filters, true)) {
            $options['deal_statuses'] = $this->lookupOrConfigOptions('deal_statuses', 'crm.deal_statuses', [
                'open' => 'Open',
                'won' => 'Won',
                'lost' => 'Lost',
            ]);
        }

        if (in_array('lead_source', $filters, true)) {
            $options['lead_sources'] = DB::table('lead_sources')
                ->where('is_active', true)
                ->orderBy('position')
                ->get(['id as value', 'name as label'])
                ->map(fn($s) => ['value' => (int) $s->value, 'label' => (string) $s->label])
                ->all();
        }

        if (in_array('organization', $filters, true)) {
            $options['organizations'] = DB::table('organizations')
                ->whereNull('deleted_at')
                ->orderBy('name')
                ->limit(300)
                ->get(['id as value', 'name as label'])
                ->map(fn($o) => ['value' => (int) $o->value, 'label' => (string) $o->label])
                ->all();
        }

        if (in_array('school_stage', $filters, true)) {
            $stages = (array) config('crm_schools.stages', []);
            $options['school_stages'] = collect($stages)->map(fn($s, $k) => ['value' => (string) $k, 'label' => (string) ($s['label'] ?? $k)])->values()->all();
        }

        if (in_array('school_status', $filters, true)) {
            $statuses = (array) config('crm_schools.statuses', []);
            $options['school_statuses'] = collect($statuses)->map(fn($lbl, $val) => ['value' => (string) $val, 'label' => (string) $lbl])->values()->all();
        }

        if (in_array('kyc_status', $filters, true)) {
            $kyc = (array) config('crm_schools.kyc_statuses', []);
            $options['kyc_statuses'] = collect($kyc)->map(fn($lbl, $val) => ['value' => (string) $val, 'label' => (string) $lbl])->values()->all();
        }

        if (in_array('school_type', $filters, true)) {
            $options['school_types'] = DB::table('lookups')
                ->where('type', 'school_types')
                ->where('is_active', true)
                ->orderBy('position')
                ->get(['id as value', 'name as label'])
                ->map(fn($t) => ['value' => (int) $t->value, 'label' => (string) $t->label])
                ->all();
        }

        if (in_array('checklist_status', $filters, true)) {
            $options['checklist_statuses'] = $this->lookupOrConfigOptions('checklist_statuses', 'crm_schools.checklist_statuses', [
                'pending' => 'Pending',
                'completed' => 'Completed',
                'skipped' => 'Skipped',
                'overdue' => 'Overdue',
            ]);
        }

        if (in_array('campaign', $filters, true)) {
            $options['campaigns'] = DB::table('campaigns')
                ->whereNull('deleted_at')
                ->orderBy('name')
                ->get(['id as value', 'name as label'])
                ->map(fn($c) => ['value' => (int) $c->value, 'label' => (string) $c->label])
                ->all();
        }

        if (in_array('contract_status', $filters, true)) {
            $options['contract_statuses'] = $this->lookupOrConfigOptions('contract_statuses', 'crm.contract_statuses', [
                'active' => 'Active',
                'renewing_30' => 'Renewing in 30 Days',
                'renewing_60' => 'Renewing in 60 Days',
                'renewing_90' => 'Renewing in 90 Days',
                'expired' => 'Expired / At Risk',
                'terminated' => 'Terminated',
            ]);
        }

        if (in_array('timesheet_status', $filters, true)) {
            $options['timesheet_statuses'] = $this->lookupOrConfigOptions('timesheet_statuses', 'timesheets.statuses', [
                'draft' => 'Draft',
                'submitted' => 'Submitted / Pending Approval',
                'approved' => 'Approved',
                'rejected' => 'Rejected',
            ]);
        }

        if (in_array('document_status', $filters, true)) {
            $options['document_statuses'] = $this->workflowStatusOptions('document', 'documents.statuses');
        }

        if (in_array('confidentiality', $filters, true)) {
            $options['confidentialities'] = [
                ['value' => 'public', 'label' => 'Public'],
                ['value' => 'internal', 'label' => 'Internal'],
                ['value' => 'confidential', 'label' => 'Confidential'],
                ['value' => 'restricted', 'label' => 'Restricted / Secret'],
            ];
        }

        if (in_array('campaign_status', $filters, true)) {
            $options['campaign_statuses'] = $this->lookupOrConfigOptions('campaign_statuses', 'campaigns.statuses', [
                'planning' => 'Planning',
                'active' => 'Active / Running',
                'completed' => 'Completed',
                'cancelled' => 'Cancelled',
            ]);
        }

        if (in_array('task_status', $filters, true)) {
            $options['task_statuses'] = [
                ['value' => 'pending', 'label' => 'Pending'],
                ['value' => 'in_progress', 'label' => 'In Progress'],
                ['value' => 'under_review', 'label' => 'Under Review'],
                ['value' => 'completed', 'label' => 'Completed'],
                ['value' => 'blocked', 'label' => 'Blocked'],
                ['value' => 'cancelled', 'label' => 'Cancelled'],
            ];
        }

        if (in_array('ticket_priority', $filters, true)) {
            $options['ticket_priorities'] = [
                ['value' => 'critical', 'label' => 'Critical'],
                ['value' => 'urgent', 'label' => 'Urgent'],
                ['value' => 'high', 'label' => 'High'],
                ['value' => 'medium', 'label' => 'Medium'],
                ['value' => 'low', 'label' => 'Low'],
            ];
        }

        if (in_array('ticket_status', $filters, true)) {
            $options['ticket_statuses'] = DB::table('statuses')->where('type', 'ticket')->where('is_active', true)
                ->orderBy('sort_order')
                ->get(['key as value', 'label'])
                ->map(fn ($s) => ['value' => (string) $s->value, 'label' => (string) $s->label])
                ->all();
            if ($options['ticket_statuses'] === []) {
                $options['ticket_statuses'] = [
                    ['value' => 'new', 'label' => 'New'],
                    ['value' => 'triaged', 'label' => 'Triaged'],
                    ['value' => 'in_progress', 'label' => 'In Progress'],
                    ['value' => 'on_hold', 'label' => 'On Hold'],
                    ['value' => 'resolved', 'label' => 'Resolved'],
                    ['value' => 'closed', 'label' => 'Closed'],
                ];
            }
        }

        if (in_array('ticket_category', $filters, true)) {
            $options['ticket_categories'] = TicketCategory::query()->where('is_active', true)
                ->orderBy('name')
                ->get(['id as value', 'name as label'])
                ->map(fn ($c) => ['value' => (int) $c->value, 'label' => (string) $c->label])
                ->all();
        }

        if (in_array('workflow_area', $filters, true)) {
            $options['workflow_areas'] = [
                ['value' => 'department', 'label' => 'Department'],
                ['value' => 'project', 'label' => 'Project'],
                ['value' => 'bpo', 'label' => 'BPO / Client Service'],
            ];
        }

        if (in_array('meeting_status', $filters, true)) {
            $options['meeting_statuses'] = [
                ['value' => 'draft', 'label' => 'Draft'],
                ['value' => 'scheduled', 'label' => 'Scheduled'],
                ['value' => 'completed', 'label' => 'Completed'],
                ['value' => 'cancelled', 'label' => 'Cancelled'],
            ];
        }

        if (in_array('meeting_type', $filters, true)) {
            $options['meeting_types'] = [
                ['value' => 'department', 'label' => 'Department Meeting'],
                ['value' => 'project', 'label' => 'Project Meeting'],
                ['value' => 'crm', 'label' => 'CRM Meeting'],
            ];
        }

        if (in_array('action_item_status', $filters, true)) {
            $options['action_item_statuses'] = [
                ['value' => 'open', 'label' => 'Open / Pending'],
                ['value' => 'in_progress', 'label' => 'In Progress'],
                ['value' => 'done', 'label' => 'Done / Completed'],
                ['value' => 'overdue', 'label' => 'Overdue'],
            ];
        }

        if (in_array('commitment_status', $filters, true)) {
            $options['commitment_statuses'] = [
                ['value' => 'planned', 'label' => 'Planned'],
                ['value' => 'in_progress', 'label' => 'In Progress'],
                ['value' => 'completed', 'label' => 'Completed'],
                ['value' => 'approved', 'label' => 'Approved'],
                ['value' => 'missed', 'label' => 'Missed'],
                ['value' => 'carried_over', 'label' => 'Carried Over'],
                ['value' => 'cancelled', 'label' => 'Cancelled'],
            ];
        }

        if (in_array('carry_over_status', $filters, true)) {
            $options['carry_over_statuses'] = [
                ['value' => 'carried', 'label' => 'Carried Over'],
                ['value' => 'chronic', 'label' => 'Chronic Carry-Over (2+ wks)'],
                ['value' => 'not_carried', 'label' => 'Not Carried Over'],
            ];
        }

        if (in_array('delivery_health', $filters, true)) {
            $options['delivery_healths'] = [
                ['value' => 'on_track', 'label' => 'On Track'],
                ['value' => 'at_risk', 'label' => 'At Risk'],
                ['value' => 'delayed', 'label' => 'Delayed'],
                ['value' => 'completed', 'label' => 'Completed'],
            ];
        }

        if (in_array('milestone_status', $filters, true)) {
            $options['milestone_statuses'] = [
                ['value' => 'pending', 'label' => 'Pending'],
                ['value' => 'in_progress', 'label' => 'In Progress'],
                ['value' => 'completed', 'label' => 'Completed'],
                ['value' => 'cancelled', 'label' => 'Cancelled'],
            ];
        }

        if (in_array('milestone_outcome', $filters, true)) {
            $options['milestone_outcomes'] = [
                ['value' => 'overdue', 'label' => 'Overdue'],
                ['value' => 'due_soon', 'label' => 'Due Soon (<= 7 days)'],
                ['value' => 'upcoming', 'label' => 'Upcoming'],
                ['value' => 'completed_on_time', 'label' => 'Completed On Time'],
                ['value' => 'completed_late', 'label' => 'Completed Late'],
                ['value' => 'cancelled', 'label' => 'Cancelled'],
                ['value' => 'no_date', 'label' => 'No Due Date'],
            ];
        }

        if (in_array('pipeline_stage', $filters, true)) {
            $options['pipeline_stages'] = DB::table('pipeline_stages')
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get(['id as value', 'name as label'])
                ->map(fn ($s) => ['value' => (int) $s->value, 'label' => (string) $s->label])
                ->all();
        }

        if (in_array('deal_status', $filters, true)) {
            $options['deal_statuses'] = [
                ['value' => 'open', 'label' => 'Open'],
                ['value' => 'won', 'label' => 'Won'],
                ['value' => 'lost', 'label' => 'Lost'],
            ];
        }

        if (in_array('lead_source', $filters, true)) {
            $options['lead_sources'] = DB::table('lead_sources')
                ->where('is_active', true)
                ->orderBy('position')
                ->get(['id as value', 'name as label'])
                ->map(fn ($s) => ['value' => (int) $s->value, 'label' => (string) $s->label])
                ->all();
        }

        if (in_array('organization', $filters, true)) {
            $options['organizations'] = DB::table('organizations')
                ->whereNull('deleted_at')
                ->orderBy('name')
                ->limit(300)
                ->get(['id as value', 'name as label'])
                ->map(fn ($o) => ['value' => (int) $o->value, 'label' => (string) $o->label])
                ->all();
        }

        if (in_array('school_stage', $filters, true)) {
            $stages = (array) config('crm_schools.stages', []);
            $options['school_stages'] = collect($stages)->map(fn ($s, $k) => ['value' => (string) $k, 'label' => (string) ($s['label'] ?? $k)])->values()->all();
        }

        if (in_array('school_status', $filters, true)) {
            $statuses = (array) config('crm_schools.statuses', []);
            $options['school_statuses'] = collect($statuses)->map(fn ($lbl, $val) => ['value' => (string) $val, 'label' => (string) $lbl])->values()->all();
        }

        if (in_array('kyc_status', $filters, true)) {
            $kyc = (array) config('crm_schools.kyc_statuses', []);
            $options['kyc_statuses'] = collect($kyc)->map(fn ($lbl, $val) => ['value' => (string) $val, 'label' => (string) $lbl])->values()->all();
        }

        if (in_array('school_type', $filters, true)) {
            $options['school_types'] = DB::table('lookups')
                ->where('type', 'school_types')
                ->where('is_active', true)
                ->orderBy('position')
                ->get(['id as value', 'name as label'])
                ->map(fn ($t) => ['value' => (int) $t->value, 'label' => (string) $t->label])
                ->all();
        }

        if (in_array('checklist_status', $filters, true)) {
            $options['checklist_statuses'] = [
                ['value' => 'pending', 'label' => 'Pending'],
                ['value' => 'completed', 'label' => 'Completed'],
                ['value' => 'skipped', 'label' => 'Skipped'],
                ['value' => 'overdue', 'label' => 'Overdue'],
            ];
        }

        if (in_array('campaign', $filters, true)) {
            $options['campaigns'] = DB::table('campaigns')
                ->whereNull('deleted_at')
                ->orderBy('name')
                ->get(['id as value', 'name as label'])
                ->map(fn ($c) => ['value' => (int) $c->value, 'label' => (string) $c->label])
                ->all();
        }

        if (in_array('contract_status', $filters, true)) {
            $options['contract_statuses'] = [
                ['value' => 'active', 'label' => 'Active'],
                ['value' => 'renewing_30', 'label' => 'Renewing in 30 Days'],
                ['value' => 'renewing_60', 'label' => 'Renewing in 60 Days'],
                ['value' => 'renewing_90', 'label' => 'Renewing in 90 Days'],
                ['value' => 'expired', 'label' => 'Expired / At Risk'],
                ['value' => 'terminated', 'label' => 'Terminated'],
            ];
        }

        if (in_array('timesheet_status', $filters, true)) {
            $options['timesheet_statuses'] = [
                ['value' => 'draft', 'label' => 'Draft'],
                ['value' => 'submitted', 'label' => 'Submitted / Pending Approval'],
                ['value' => 'approved', 'label' => 'Approved'],
                ['value' => 'rejected', 'label' => 'Rejected'],
            ];
        }

        if (in_array('document_status', $filters, true)) {
            $options['document_statuses'] = [
                ['value' => 'draft', 'label' => 'Draft'],
                ['value' => 'submitted', 'label' => 'Submitted'],
                ['value' => 'approved', 'label' => 'Approved / Active'],
                ['value' => 'rejected', 'label' => 'Rejected'],
                ['value' => 'review_due', 'label' => 'Review Due'],
                ['value' => 'expired', 'label' => 'Expired'],
            ];
        }

        if (in_array('confidentiality', $filters, true)) {
            $options['confidentialities'] = [
                ['value' => 'public', 'label' => 'Public'],
                ['value' => 'internal', 'label' => 'Internal'],
                ['value' => 'confidential', 'label' => 'Confidential'],
                ['value' => 'restricted', 'label' => 'Restricted / Secret'],
            ];
        }

        if (in_array('campaign_status', $filters, true)) {
            $options['campaign_statuses'] = [
                ['value' => 'planning', 'label' => 'Planning'],
                ['value' => 'active', 'label' => 'Active / Running'],
                ['value' => 'completed', 'label' => 'Completed'],
                ['value' => 'cancelled', 'label' => 'Cancelled'],
            ];
        }

        return $options;
    }

    private function lookupOrConfigOptions(string $lookupType, string $configKey, array $default = []): array
    {
        try {
            if (Schema::hasTable('lookups')) {
                $rows = DB::table('lookups')->where('type', $lookupType)->where('is_active', true)
                    ->orderBy('position')
                    ->get(['code as value', 'name as label'])
                    ->map(fn($r) => ['value' => (string) $r->value, 'label' => (string) $r->label])
                    ->all();
                if ($rows !== []) {
                    return $rows;
                }
            }
        } catch (\Throwable) {
            // fallback
        }

        $cfg = config($configKey, $default);
        if (is_array($cfg)) {
            return collect($cfg)->map(function ($val, $k) {
                if (is_array($val)) {
                    return ['value' => (string) ($val['value'] ?? $k), 'label' => (string) ($val['label'] ?? $k)];
                }
                return is_string($k)
                    ? ['value' => (string) $k, 'label' => (string) $val]
                    : ['value' => (string) $val, 'label' => Str::headline((string) $val)];
            })->values()->all();
        }

        return [];
    }

    private function workflowStatusOptions(string $type, string $configKey, array $default = []): array
    {
        try {
            if (Schema::hasTable('statuses')) {
                $rows = DB::table('statuses')->where('type', $type)->where('is_active', true)
                    ->orderBy('sort_order')
                    ->get(['key as value', 'label'])
                    ->map(fn($r) => ['value' => (string) $r->value, 'label' => (string) $r->label])
                    ->all();
                if ($rows !== []) {
                    return $rows;
                }
            }
        } catch (\Throwable) {
            // fallback
        }

        $cfg = config($configKey, $default);
        if (is_array($cfg)) {
            return collect($cfg)->map(function ($val, $k) {
                if (is_array($val)) {
                    return ['value' => (string) ($val['value'] ?? $k), 'label' => (string) ($val['label'] ?? $k)];
                }
                return is_string($k)
                    ? ['value' => (string) $k, 'label' => (string) $val]
                    : ['value' => (string) $val, 'label' => Str::headline((string) $val)];
            })->values()->all();
        }

        return [];
    }
}
