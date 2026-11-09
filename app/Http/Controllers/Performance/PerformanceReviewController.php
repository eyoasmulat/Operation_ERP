<?php

namespace App\Http\Controllers\Performance;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Performance\StorePerformanceReviewRequest;
use App\Http\Requests\Performance\UpdatePerformanceReviewRequest;
use App\Models\EmployeeProfile;
use App\Models\PerformanceCycle;
use App\Models\PerformanceReview;
use App\Services\Audit\AuditAccessLogger;
use App\Services\Hr\WorkCalendar;
use App\Services\Performance\CycleService;
use App\Services\Performance\PerformanceReviewExportService;
use App\Services\Performance\ReviewAssessmentService;
use App\Services\Performance\ReviewPresenter;
use App\Support\DataTableHtml;
use App\Support\PerformanceHtml;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use Yajra\DataTables\Facades\DataTables;

class PerformanceReviewController extends AccessController
{
    public function __construct(
        private readonly WorkCalendar $calendar,
        private readonly ReviewPresenter $presenter,
        private readonly ReviewAssessmentService $assessments,
        private readonly CycleService $cycles,
        private readonly AuditAccessLogger $access,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $today = $this->calendar->today();
        $visible = fn (): Builder => PerformanceReview::query()->visibleTo($actor);

        return Inertia::render('performance/index', [
            'filters' => $request->only(['status', 'cycle_id', 'overdue', 'role', 'q']),
            'overview' => [
                'pending' => $visible()->whereIn('status', PerformanceReview::OPEN_STATUSES)->count(),
                'awaiting_me' => $visible()->where(fn (Builder $q) => $q
                    ->where(fn (Builder $r) => $r->where('reviewer_id', $actor->getKey())->whereIn('status', [PerformanceReview::MANAGER_ASSESSMENT, PerformanceReview::RETURNED]))
                    ->orWhere(fn (Builder $a) => $a->where('approver_id', $actor->getKey())->where('status', PerformanceReview::PENDING_APPROVAL)))->count(),
                'released' => $visible()->where('status', PerformanceReview::RELEASED)->count(),
                'overdue' => $this->overdue($visible(), $today)->count(),
            ],
            'options' => [
                'statuses' => PerformanceReview::STATUSES,
                'cycles' => PerformanceCycle::query()->orderByDesc('period_end')->limit(50)->get(['id', 'name'])->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name])->all(),
            ],
            'can' => [
                'create' => $actor->can('performance.create'),
                'configure' => $actor->can('performance.configure'),
            ],
        ]);
    }

    /** Server-side table of the reviews the viewer may see. */
    public function data(Request $request): JsonResponse
    {
        $actor = $request->user();
        $today = $this->calendar->today();
        $search = $request->input('search.value');
        if (! is_string($search) || $search === '') {
            $search = is_string($request->input('search')) ? $request->input('search') : ($request->query('q') ?? '');
        }
        $like = filled($search) && is_string($search) ? '%'.Str::lower(trim($search)).'%' : null;

        $query = PerformanceReview::query()->visibleTo($actor)->with(['employee:id,employee_number,full_name,deleted_at,organizational_unit_id', 'employee.organizationalUnit:id,name', 'cycle:id,name'])
            ->when(in_array($request->query('status'), PerformanceReview::STATUSES, true), fn (Builder $q) => $q->where('status', $request->query('status')))
            ->when($request->integer('cycle_id') > 0, fn (Builder $q) => $q->where('performance_cycle_id', $request->integer('cycle_id')))
            ->when($request->query('role') === 'reviewer', fn (Builder $q) => $q->where('reviewer_id', $actor->getKey()))
            ->when($request->query('role') === 'approver', fn (Builder $q) => $q->where('approver_id', $actor->getKey()))
            ->when($request->boolean('overdue'), fn (Builder $q) => $this->overdue($q, $today))
            ->when($like !== null, fn (Builder $q) => $q->where(function (Builder $w) use ($like) {
                $w->whereHas('employee', fn (Builder $e) => $e->withTrashed()
                    ->where(fn (Builder $ew) => $ew->whereRaw('LOWER(full_name) LIKE ?', [$like])->orWhereRaw('LOWER(employee_number) LIKE ?', [$like])))
                    ->orWhereHas('cycle', fn (Builder $c) => $c->whereRaw('LOWER(name) LIKE ?', [$like]))
                    ->orWhereRaw('LOWER(title) LIKE ?', [$like]);
            }))
            ->orderByDesc('period_end')->orderByDesc('id');

        return DataTables::eloquent($query)
            ->addColumn('employee', fn (PerformanceReview $r) => PerformanceHtml::personLink(
                route('performance.show', $r),
                $r->employee->full_name,
                trim($r->employee->employee_number.($r->employee->organizationalUnit?->name ? ' · '.$r->employee->organizationalUnit->name : '')),
            ))
            ->addColumn('review', fn (PerformanceReview $r) => '<span class="font-medium text-foreground">'.e($r->cycle?->name ?? $r->title).'</span>')
            ->addColumn('period', fn (PerformanceReview $r) => PerformanceHtml::period($r->period_start, $r->period_end))
            ->addColumn('status', fn (PerformanceReview $r) => PerformanceHtml::reviewStatus($r->status, $r->isOpen() && $r->currentStageDue() !== null && $r->currentStageDue() < $today))
            ->addColumn('due', fn (PerformanceReview $r) => $r->currentStageDue() === null ? '—' : PerformanceHtml::shortDate($r->currentStageDue()))
            ->addColumn('rating', fn (PerformanceReview $r) => $actor->can('seeManagerContent', $r) && $r->overall_rating !== null ? e(PerformanceReview::RATING_LABELS[$r->overall_rating] ?? (string) $r->overall_rating) : '—')
            ->addColumn('actions', fn (PerformanceReview $r) => DataTableHtml::eyeLink(
                route('performance.show', $r),
                'Open review',
            ))
            ->filter(fn () => null)
            ->rawColumns(['employee', 'review', 'period', 'status', 'due', 'actions'])
            ->only(['employee', 'review', 'period', 'status', 'due', 'rating', 'actions'])
            ->toJson();
    }

    /** Export visible reviews to CSV or XLSX. */
    public function export(
        Request $request,
        PerformanceReviewExportService $exportService
    ): StreamedResponse {
        $actor = $request->user();
        abort_unless($actor->can('viewAny', PerformanceReview::class), 403);

        $today = $this->calendar->today();
        $format = (string) $request->input('format', 'csv');
        $search = $request->input('search.value');
        if (! is_string($search) || $search === '') {
            $search = is_string($request->input('search')) ? $request->input('search') : ($request->query('q') ?? '');
        }
        $like = filled($search) && is_string($search) ? '%'.Str::lower(trim($search)).'%' : null;

        $query = PerformanceReview::query()->visibleTo($actor)->with(['employee:id,employee_number,full_name,deleted_at,organizational_unit_id', 'employee.organizationalUnit:id,name', 'cycle:id,name'])
            ->when(in_array($request->query('status'), PerformanceReview::STATUSES, true), fn (Builder $q) => $q->where('status', $request->query('status')))
            ->when($request->integer('cycle_id') > 0, fn (Builder $q) => $q->where('performance_cycle_id', $request->integer('cycle_id')))
            ->when($request->query('role') === 'reviewer', fn (Builder $q) => $q->where('reviewer_id', $actor->getKey()))
            ->when($request->query('role') === 'approver', fn (Builder $q) => $q->where('approver_id', $actor->getKey()))
            ->when($request->boolean('overdue'), fn (Builder $q) => $this->overdue($q, $today))
            ->when($like !== null, fn (Builder $q) => $q->where(function (Builder $w) use ($like) {
                $w->whereHas('employee', fn (Builder $e) => $e->withTrashed()
                    ->where(fn (Builder $ew) => $ew->whereRaw('LOWER(full_name) LIKE ?', [$like])->orWhereRaw('LOWER(employee_number) LIKE ?', [$like])))
                    ->orWhereHas('cycle', fn (Builder $c) => $c->whereRaw('LOWER(name) LIKE ?', [$like]))
                    ->orWhereRaw('LOWER(title) LIKE ?', [$like]);
            }))
            ->orderByDesc('period_end')->orderByDesc('id');

        $filename = 'performance-reviews-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'xlsx') {
            return $exportService->streamXlsx($query, $filename);
        }

        return $exportService->streamCsv($query, $filename);
    }

    public function create(Request $request): Response
    {
        $actor = $request->user();
        $ownId = $actor->employeeProfile()->value('id');
        $cycle = $this->cycleForCreate($request->integer('cycle_id'));

        $employees = $cycle === null
            ? EmployeeProfile::query()->accessibleBy($actor, 'performance.create')
                ->when($ownId !== null, fn (Builder $q) => $q->where('employee_profiles.id', '!=', $ownId))
                ->orderBy('full_name')->limit(500)
                ->get(['id', 'employee_number', 'full_name'])
            : $this->cycles->availableEmployees($cycle)
                ->filter(fn (EmployeeProfile $employee): bool => (int) $employee->user_id !== (int) $actor->getKey()
                    && $actor->can('performance.create', $employee))
                ->sortBy('full_name')
                ->values();

        return Inertia::render('performance/create', [
            'employees' => $employees->map(fn (EmployeeProfile $e) => ['id' => $e->id, 'label' => "{$e->full_name} ({$e->employee_number})"])->all(),
            'selected_employee' => $request->integer('employee') ?: null,
            'today' => $this->calendar->today(),
            'cycle' => $cycle === null ? null : [
                'id' => $cycle->id,
                'name' => $cycle->name,
                'status' => $cycle->status,
                'period_start' => $cycle->period_start->toDateString(),
                'period_end' => $cycle->period_end->toDateString(),
                'self_assessment_due' => $cycle->self_assessment_due?->toDateString(),
                'manager_due' => $cycle->manager_due->toDateString(),
                'approval_due' => $cycle->approval_due->toDateString(),
                'requires_self_assessment' => $cycle->requires_self_assessment,
            ],
        ]);
    }

    /** Ad-hoc draft, or a cycle review (same rules as opening the cycle) when performance_cycle_id is sent. */
    public function store(StorePerformanceReviewRequest $request): RedirectResponse
    {
        $actor = $request->user();
        $employee = EmployeeProfile::findOrFail($request->validated('employee_profile_id'));

        abort_unless(
            $actor->can('performance.create', $employee) && (int) $employee->user_id !== (int) $actor->getKey(),
            403,
        );

        if ($request->filled('performance_cycle_id')) {
            $cycle = PerformanceCycle::query()->findOrFail($request->integer('performance_cycle_id'));

            try {
                $review = $this->cycles->addReview($cycle, $employee, $actor);
            } catch (DomainException $e) {
                return back()->withErrors(['performance_cycle_id' => $e->getMessage()]);
            }

            return redirect()->route('performance.show', $review)->with('status', 'Cycle review created.');
        }

        $review = PerformanceReview::create([
            ...$request->safe()->only(['employee_profile_id', 'title', 'period_start', 'period_end', 'due_date']),
            'reviewer_id' => $actor->getKey(),
            'manager_due' => $request->validated('due_date'),
            'status' => PerformanceReview::DRAFT,
        ]);

        return redirect()->route('performance.show', $review)->with('status', 'Review created as a draft.');
    }

    private function cycleForCreate(int $cycleId): ?PerformanceCycle
    {
        return $cycleId > 0 ? PerformanceCycle::query()->findOrFail($cycleId) : null;
    }

    public function show(Request $request, PerformanceReview $review): Response
    {
        $actor = $request->user();
        $this->access->viewed('performance_review.viewed', $review, $actor);

        return Inertia::render('performance/show', ['review' => $this->presenter->present($review, $actor)]);
    }

    /** Saves the manager's working copy while the manager stage is open. */
    public function update(UpdatePerformanceReviewRequest $request, PerformanceReview $review): RedirectResponse
    {
        try {
            $details = $request->safe()->only(['title', 'period_start', 'period_end', 'due_date']);

            if ($details !== []) {
                if ($details !== [] && ! in_array($review->status, [PerformanceReview::DRAFT, PerformanceReview::MANAGER_ASSESSMENT, PerformanceReview::RETURNED], true)) {
                    throw new DomainException('Details can no longer be changed.');
                }

                $review->fill($details)->save();
            }

            if ($request->hasAny(['ratings', 'overall_rating', 'manager_summary', 'considerations', 'manager_comments'])
                && in_array($review->status, [PerformanceReview::MANAGER_ASSESSMENT, PerformanceReview::RETURNED], true)) {
                $this->assessments->saveManager(
                    $review,
                    (array) $request->validated('ratings', []),
                    $request->filled('overall_rating') ? (int) $request->validated('overall_rating') : null,
                    $request->validated('manager_summary'),
                    (array) $request->validated('considerations', []),
                    $request->validated('manager_comments'),
                );
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (DomainException $e) {
            return back()->withErrors(['review' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['review' => 'The review could not be saved.']);
        }

        return back()->with('status', 'Saved.');
    }

    /** @param  Builder<PerformanceReview>  $query  @return Builder<PerformanceReview> */
    private function overdue(Builder $query, string $today): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $a) => $a->where('status', PerformanceReview::SELF_ASSESSMENT)->whereDate('self_assessment_due', '<', $today))
            ->orWhere(fn (Builder $b) => $b->whereIn('status', [PerformanceReview::MANAGER_ASSESSMENT, PerformanceReview::RETURNED])->whereDate('manager_due', '<', $today))
            ->orWhere(fn (Builder $c) => $c->where('status', PerformanceReview::PENDING_APPROVAL)->whereDate('approval_due', '<', $today))
            ->orWhere(fn (Builder $d) => $d->where('status', PerformanceReview::DRAFT)->whereDate('due_date', '<', $today)));
    }
}
