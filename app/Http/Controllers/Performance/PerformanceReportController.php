<?php

namespace App\Http\Controllers\Performance;

use App\Http\Controllers\Controller;
use App\Models\OrganizationalUnit;
use App\Models\PerformanceCycle;
use App\Models\PerformanceReview;
use App\Services\Audit\AuditAccessLogger;
use App\Services\Hr\WorkCalendar;
use App\Services\Performance\PerformanceReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class PerformanceReportController extends Controller
{
    public function __construct(
        private readonly PerformanceReportService $report,
        private readonly AuditAccessLogger $access,
        private readonly WorkCalendar $calendar,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        abort_unless($actor->can('performance.view'), 403);

        $filters = $this->filters($request);
        $this->access->viewed('report.viewed', null, $actor, ['report' => 'performance_review'], 'performance-report');

        return Inertia::render('performance/reports', [
            'filters' => $filters,
            'summary' => $this->report->summary($actor, $filters),
            'options' => [
                'cycles' => PerformanceCycle::query()->orderByDesc('period_end')->limit(50)->get(['id', 'name'])->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name])->all(),
                'units' => OrganizationalUnit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['value' => (string) $u->id, 'label' => $u->name])->all(),
                'statuses' => PerformanceReview::STATUSES,
            ],
            'export_limit' => (int) config('performance.report_export_max_rows'),
            'rating_labels' => PerformanceReview::RATING_LABELS,
        ]);
    }

    /** The per-unit table of the report (unit, reviews, released, overdue) as a Yajra table, with the same filters as the page. */
    public function units(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('performance.view'), 403);

        $search = $request->input('search.value');
        if (! is_string($search) || $search === '') {
            $search = is_string($request->input('search')) ? $request->input('search') : '';
        }
        $rawUnits = collect($this->report->summary($actor, $this->filters($request))['units']);

        if (filled($search)) {
            $like = Str::lower(trim($search));
            $rawUnits = $rawUnits->filter(fn (array $u) => Str::contains(Str::lower($u['unit'] ?? ''), $like));
        }

        $rows = $rawUnits->map(fn (array $u): array => [
            'unit' => '<span class="font-bold text-foreground">'.e($u['unit']).'</span>',
            'total' => e((string) $u['total']),
            'released' => e((string) $u['released']),
            'overdue' => e((string) $u['overdue']),
        ])->values();

        return DataTables::collection($rows)
            ->filter(fn () => null)
            ->rawColumns(['unit'])
            ->toJson();
    }

    /** CSV of the reviews in the report. No narrative text and no ratings of unreleased reviews. */
    public function export(Request $request): StreamedResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('performance.view'), 403);

        $filters = $this->filters($request);
        $query = $this->report->reviews($actor, $filters);
        $max = (int) config('performance.report_export_max_rows');
        $count = (clone $query)->count();

        if ($count > $max) {
            throw ValidationException::withMessages(['export' => "This export would contain {$count} reviews, more than the limit of {$max}. Narrow the filters and try again."]);
        }

        $this->access->exported('performance_review_report', $filters, $count, $actor);
        $today = $this->calendar->today();

        return response()->streamDownload(function () use ($query, $actor, $filters, $count, $today): void {
            $hash = hash_init('sha256');
            $emit = function (array $cells) use ($hash): void {
                $stream = fopen('php://memory', 'r+');
                fputcsv($stream, array_map(fn ($c) => is_string($c) && preg_match('/^[=+\-@\t\r]/', $c) === 1 ? "'".$c : $c, $cells), ',', '"', '');
                rewind($stream);
                $line = (string) stream_get_contents($stream);
                fclose($stream);
                hash_update($hash, $line);
                echo $line;
            };

            $emit(['employee_number', 'employee', 'cycle', 'period_start', 'period_end', 'status', 'current_stage_due', 'overdue', 'overall_rating_released']);

            (clone $query)->with(['employee:id,employee_number,full_name,deleted_at', 'cycle:id,name'])->orderBy('id')->chunkById(500, function ($reviews) use ($emit, $today): void {
                foreach ($reviews as $r) {
                    $due = $r->currentStageDue();
                    $emit([$r->employee->employee_number, $r->employee->full_name, $r->cycle?->name ?? $r->title, $r->period_start?->toDateString(), $r->period_end?->toDateString(),
                        $r->status, $due, $r->isOpen() && $due !== null && $due < $today ? 'yes' : 'no', $r->status === PerformanceReview::RELEASED ? $r->overall_rating : '']);
                }
            });

            echo implode("\n", [
                '# generated_by: '.$actor->name.' (#'.$actor->getKey().')',
                '# generated_at_utc: '.now()->utc()->toIso8601String(),
                '# filters: '.json_encode($filters),
                '# row_count: '.$count,
                '# sha256_of_content_above: '.hash_final($hash),
            ])."\n";
        }, 'performance-report-'.now()->utc()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        return array_filter($request->validate([
            'cycle_id' => ['nullable', 'integer'],
            'unit_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'max:30'],
        ]), fn ($v) => $v !== null && $v !== '');
    }
}
