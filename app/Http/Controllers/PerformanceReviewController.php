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
use App\Services\Performance\ReviewAssessmentService;
use App\Services\Performance\ReviewPresenter;
use App\Support\DataTableHtml;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;
use Yajra\DataTables\Facades\DataTables;

class PerformanceReviewController extends AccessController
{
    public function __construct(
        private readonly WorkCalendar $calendar,
        private readonly ReviewPresenter $presenter,
        private readonly ReviewAssessmentService $assessments,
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

        $query = PerformanceReview::query()->visibleTo($actor)->with(['employee:id,employee_number,full_name,deleted_at', 'cycle:id,name'])
            ->when(in_array($request->query('status'), PerformanceReview::STATUSES, true), fn (Builder $q) => $q->where('status', $request->query('status')))
            ->when($request->integer('cycle_id') > 0, fn (Builder $q) => $q->where('performance_cycle_id', $request->integer('cycle_id')))
            ->when($request->query('role') === 'reviewer', fn (Builder $q) => $q->where('reviewer_id', $actor->getKey()))
            ->when($request->query('role') === 'approver', fn (Builder $q) => $q->where('approver_id', $actor->getKey()))
            ->when($request->boolean('overdue'), fn (Builder $q) => $this->overdue($q, $today))
            ->when(filled($request->query('q')), fn (Builder $q) => $q->whereHas('employee', fn (Builder $e) => $e->withTrashed()
                ->where(fn (Builder $w) => $w->where('full_name', 'ilike', '%'.$request->query('q').'%')->orWhere('employee_number', 'ilike', '%'.$request->query('q').'%'))))
            ->orderByDesc('period_end')->orderByDesc('id');

        return DataTables::eloquent($query)
            ->addColumn('employee', fn (PerformanceReview $r) => '<a href="'.e(route('performance.show', $r)).'" class="font-medium text-primary hover:underline">'.e($r->employee->full_name).'</a><div class="text-xs text-muted-foreground">'.e($r->employee->employee_number).'</div>')
            ->addColumn('review', fn (PerformanceReview $r) => e($r->cycle?->name ?? $r->title))
            ->addColumn('period', fn (PerformanceReview $r) => e($r->period_start?->toDateString().' – '.$r->period_end?->toDateString()))
            ->addColumn('status', fn (PerformanceReview $r) => DataTableHtml::badge(str_replace('_', ' ', $r->status), match ($r->status) {
                PerformanceReview::RELEASED => 'green', PerformanceReview::RETURNED => 'amber', PerformanceReview::CANCELLED => 'slate', default => 'indigo',
            }))
            ->addColumn('due', function (PerformanceReview $r) use ($today): string {
                $due = $r->currentStageDue();

                return $due === null ? '—' : e($due).($r->isOpen() && $due < $today ? ' '.DataTableHtml::badge('overdue', 'red') : '');
            })
            ->addColumn('rating', fn (PerformanceReview $r) => $actor->can('seeManagerContent', $r) && $r->overall_rating !== null ? e((string) $r->overall_rating) : '—')
            ->filter(fn () => null)
            ->rawColumns(['employee', 'status', 'due'])
            ->only(['employee', 'review', 'period', 'status', 'due', 'rating'])
            ->toJson();
    }

    public function create(Request $request): Response
    {
        $actor = $request->user();
        $ownId = $actor->employeeProfile()->value('id');

        return Inertia::render('performance/create', [
            'employees' => EmployeeProfile::query()->accessibleBy($actor, 'performance.create')
                ->when($ownId !== null, fn (Builder $q) => $q->where('employee_profiles.id', '!=', $ownId))
                ->orderBy('full_name')->limit(500)
                ->get(['id', 'employee_number', 'full_name'])
                ->map(fn ($e) => ['id' => $e->id, 'label' => "{$e->full_name} ({$e->employee_number})"])->all(),
            'selected_employee' => $request->integer('employee') ?: null,
            'today' => $this->calendar->today(),
        ]);
    }

    /** An ad-hoc review outside any cycle. Cycle reviews are created when the cycle is opened. */
    public function store(StorePerformanceReviewRequest $request): RedirectResponse
    {
        $actor = $request->user();
        $employee = EmployeeProfile::findOrFail($request->validated('employee_profile_id'));

        abort_unless(
            $actor->can('performance.create', $employee) && (int) $employee->user_id !== (int) $actor->getKey(),
            403,
        );

        $review = PerformanceReview::create([
            ...$request->validated(),
            'reviewer_id' => $actor->getKey(),
            'manager_due' => $request->validated('due_date'),
            'status' => PerformanceReview::DRAFT,
        ]);

        return redirect()->route('performance.show', $review)->with('status', 'Review created as a draft.');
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
