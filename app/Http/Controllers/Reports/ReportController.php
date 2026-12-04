<?php

namespace App\Http\Controllers\Reports;

use App\Authorization\AccessResolver;
use App\Authorization\UnitLeadScope;
use App\Http\Controllers\Controller;
use App\Models\OrganizationalUnit;
use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportQueries;
use App\Reports\ReportRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportRegistry $reports,
        private readonly UnitLeadScope $leadScope,
    ) {}

    public function index(Request $request): Response
    {
        $available = $this->reports->availableTo($request->user());
        $groups = [];

        foreach (ReportRegistry::GROUPS as $group) {
            $items = [];

            foreach ($available as $report) {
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
            if ($group !== '' && $report->group() !== $group) {
                continue;
            }

            $rows[] = [
                'group' => $report->group(),
                'title' => $report->title(),
                'description' => $report->description(),
                '_href_title' => '/reports/'.$report->key(),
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
            'presets' => collect(ReportContext::PRESETS)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'options' => $this->options($ctx, $definition),
            'periodLabel' => $definition->filters() === [] || (! in_array('period', $definition->filters(), true) && ! in_array('date', $definition->filters(), true))
                ? null
                : $ctx->periodLabel(),
            'generatedAt' => now()->format('Y-m-d H:i'),
            'result' => $result->toArray(),
            'can' => ['export' => $request->user()->can('reports.export')],
        ]);
    }

    public function data(Request $request, string $report): JsonResponse
    {
        $definition = $this->resolve($request, $report);
        $ctx = ReportContext::make($request->user(), $definition, $request->query(), (int) config('reports.row_limit', 500));

        return $definition->run($ctx)->toDataTable(max(0, $request->integer('section')));
    }

    public function export(Request $request, string $report): StreamedResponse
    {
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

        $filename = $definition->key().'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($definition, $ctx, $result): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [$definition->title()], ',', '"', '\\');
            fputcsv($out, ['Period', $ctx->periodLabel()], ',', '"', '\\');
            fputcsv($out, ['Generated', now()->format('Y-m-d H:i')], ',', '"', '\\');
            fputcsv($out, [], ',', '"', '\\');
            $result->writeCsv($out);
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function resolve(Request $request, string $key): Report
    {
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

            if (! $user->can('organizational_units.view')) {
                if ($user->can('own_organizational_units.view')) {
                    $units->whereIn('id', $this->leadScope->viewableUnitIds($user) ?? []);
                } else {
                    $units->whereIn('id', app(AccessResolver::class)->unitIdsOf($user));
                }
            }

            $options['units'] = $units->get(['id', 'name'])->map(fn ($u) => ['value' => (int) $u->id, 'label' => (string) $u->name])->all();
        }

        if (in_array('project', $filters, true) && $user->can('projects.view')) {
            $options['projects'] = $q->projects()->orderBy('projects.project_number')->limit(300)
                ->get(['projects.id', 'projects.project_number', 'projects.name'])
                ->map(fn ($p) => ['value' => (int) $p->id, 'label' => $p->project_number.' · '.$p->name])->all();
        }

        if (in_array('user', $filters, true) && $user->can('employees.view')) {
            $options['users'] = $q->employees()->whereNotNull('employee_profiles.user_id')->orderBy('employee_profiles.full_name')->limit(500)
                ->get(['employee_profiles.user_id', 'employee_profiles.full_name'])
                ->map(fn ($e) => ['value' => (int) $e->user_id, 'label' => (string) $e->full_name])->all();
        }

        return $options;
    }
}
