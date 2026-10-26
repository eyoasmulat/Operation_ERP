<?php

namespace App\Http\Controllers\Performance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Performance\PerformanceCycleRequest;
use App\Models\EmployeeProfile;
use App\Models\PerformanceCriterion;
use App\Models\PerformanceCycle;
use App\Models\PerformanceReview;
use App\Services\Performance\CycleService;
use App\Support\DataTableHtml;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class PerformanceCycleController extends Controller
{
    public function __construct(private readonly CycleService $cycles) {}

    public function index(Request $request): Response
    {
        return Inertia::render('performance/cycles/index', [
            'can' => ['manage' => $request->user()->can('performance.configure')],
            'options' => $this->formOptions(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = PerformanceCycle::query()->withCount([
            'reviews',
            'reviews as released_count' => fn ($q) => $q->where('status', PerformanceReview::RELEASED),
        ])->orderByDesc('period_end');

        return DataTables::eloquent($query)
            ->addColumn('name', fn (PerformanceCycle $c) => '<a href="'.e(route('performance.cycles.show', $c)).'" class="font-medium text-primary hover:underline">'.e($c->name).'</a>')
            ->addColumn('period', fn (PerformanceCycle $c) => e($c->period_start->toDateString().' – '.$c->period_end->toDateString()))
            ->addColumn('status', fn (PerformanceCycle $c) => DataTableHtml::badge($c->status, $c->status === PerformanceCycle::OPEN ? 'green' : ($c->status === PerformanceCycle::CLOSED ? 'slate' : 'amber')))
            ->addColumn('progress', fn (PerformanceCycle $c) => e("{$c->released_count} of {$c->reviews_count} released"))
            ->addColumn('due', fn (PerformanceCycle $c) => e('Manager '.$c->manager_due->toDateString().' · approval '.$c->approval_due->toDateString()))
            ->filter(fn () => null)
            ->rawColumns(['name', 'status'])
            ->only(['name', 'period', 'status', 'progress', 'due'])
            ->toJson();
    }

    public function show(Request $request, PerformanceCycle $cycle): Response
    {
        $cycle->load(['participants', 'criteria:id,name']);

        return Inertia::render('performance/cycles/show', [
            'cycle' => [
                'id' => $cycle->id, 'name' => $cycle->name, 'status' => $cycle->status, 'scope_type' => $cycle->scope_type,
                'period_start' => $cycle->period_start->toDateString(), 'period_end' => $cycle->period_end->toDateString(),
                'self_assessment_due' => $cycle->self_assessment_due?->toDateString(), 'manager_due' => $cycle->manager_due->toDateString(), 'approval_due' => $cycle->approval_due->toDateString(),
                'requires_self_assessment' => $cycle->requires_self_assessment,
                'unit_ids' => $cycle->participants->pluck('organizational_unit_id')->filter()->values()->all(),
                'employee_ids' => $cycle->participants->pluck('employee_profile_id')->filter()->values()->all(),
                'criteria_ids' => $cycle->criteria->pluck('id')->all(),
            ],
            'counts' => $cycle->reviews()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all(),
            'preview' => $cycle->status === PerformanceCycle::CLOSED ? null : $this->cycles->preview($cycle),
            'can' => ['manage' => $request->user()->can('performance.configure')],
            'options' => $this->formOptions(),
        ]);
    }

    public function store(PerformanceCycleRequest $request): RedirectResponse
    {
        try {
            $cycle = $this->cycles->save(null, $this->details($request), $request->validated('criteria_ids', []), $request->validated('unit_ids', []), $request->validated('employee_ids', []), $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['cycle' => $e->getMessage()]);
        }

        return redirect()->route('performance.cycles.show', $cycle)->with('status', 'Cycle created as a draft. Open it to create the reviews.');
    }

    public function update(PerformanceCycleRequest $request, PerformanceCycle $cycle): RedirectResponse
    {
        try {
            $this->cycles->save($cycle, $this->details($request), $request->validated('criteria_ids', []), $request->validated('unit_ids', []), $request->validated('employee_ids', []), $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['cycle' => $e->getMessage()]);
        }

        return back()->with('status', 'Cycle saved.');
    }

    public function open(Request $request, PerformanceCycle $cycle): RedirectResponse
    {
        try {
            $report = $this->cycles->open($cycle, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['cycle' => $e->getMessage()]);
        }

        $message = "Cycle open: {$report['created']} review(s) created";
        $message .= $report['existing'] > 0 ? ", {$report['existing']} already existed" : '';
        $message .= $report['skipped'] !== [] ? ', '.count($report['skipped']).' employee(s) could not get a review (see the list on this page).' : '.';

        return back()->with('status', $message);
    }

    public function close(Request $request, PerformanceCycle $cycle): RedirectResponse
    {
        try {
            $this->cycles->close($cycle, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['cycle' => $e->getMessage()]);
        }

        return back()->with('status', 'Cycle closed.');
    }

    /** @return array<string, mixed> */
    private function details(PerformanceCycleRequest $request): array
    {
        return $request->safe()->except(['unit_ids', 'employee_ids', 'criteria_ids']);
    }

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        return [
            'units' => $this->cycles->unitOptions()->map(fn ($u) => ['value' => (string) $u->id, 'label' => $u->name])->all(),
            'employees' => EmployeeProfile::query()->where('employment_status', 'active')->orderBy('full_name')->limit(500)->get(['id', 'full_name', 'employee_number'])
                ->map(fn ($e) => ['value' => (string) $e->id, 'label' => "{$e->full_name} ({$e->employee_number})"])->all(),
            'criteria' => PerformanceCriterion::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'name'])->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name])->all(),
        ];
    }
}
