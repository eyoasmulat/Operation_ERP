<?php

namespace App\Http\Controllers\WeeklyPlans;

use App\Http\Controllers\Access\AccessController;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Models\WeeklyPlanReport;
use App\Services\WeeklyPlans\WeeklyPlanReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class WeeklyPlanReportController extends AccessController
{
    public function __construct(private readonly WeeklyPlanReportService $reports) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();

        abort_unless($actor->can('weekly_plans.view'), 403);

        $reports = WeeklyPlanReport::query()
            ->whereHas('plans', fn ($query) => $query->visibleTo($actor))
            ->with(['owner:id,name', 'reviewer:id,name'])
            ->latest('period_start')
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (WeeklyPlanReport $report): array => [
                'id' => $report->id,
                'report_number' => $report->report_number,
                'period_start' => $report->period_start?->toDateString(),
                'period_end' => $report->period_end?->toDateString(),
                'status' => $report->status,
                'owner' => $report->owner?->name,
                'reviewer' => $report->reviewer?->name,
                'submitted_at' => $report->submitted_at?->toDateTimeString(),
                'metrics' => $report->metrics_snapshot,
            ]);

        return Inertia::render('weekly-plans/reports/index', ['reports' => $reports]);
    }

    public function create(Request $request): Response
    {
        $actor = $request->user();
        abort_unless($actor->can('weekly_plans.submit_report'), 403);

        $plans = WeeklyPlan::query()
            ->visibleTo($actor)
            ->whereIn('status', ['active', 'closed'])
            ->with(['project:id,project_number,name', 'organizationalUnit:id,name'])
            ->latest('period_start')
            ->limit(100)
            ->get()
            ->map(fn (WeeklyPlan $plan): array => [
                'id' => $plan->id,
                'label' => $plan->plan_number.' · '.($plan->title ?: ($plan->project?->name ?? $plan->organizationalUnit?->name ?? 'Weekly plan')),
                'period_start' => $plan->period_start?->toDateString(),
                'period_end' => $plan->period_end?->toDateString(),
            ]);

        return Inertia::render('weekly-plans/reports/create', [
            'plans' => $plans,
            'users' => User::query()->whereNull('deactivated_at')->orderBy('name')->limit(300)->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('weekly_plans.submit_report'), 403);
        $data = $request->validate([
            'plan_ids' => ['required', 'array', 'min:1'],
            'plan_ids.*' => ['integer', 'distinct', 'exists:weekly_plans,id'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'summary' => ['nullable', 'string', 'max:10000'],
            'reviewer_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $plans = WeeklyPlan::query()->visibleTo($actor)->whereKey($data['plan_ids'])->get();
        abort_unless($plans->count() === count($data['plan_ids']), 403);

        try {
            $report = $this->reports->create($plans, $data, $actor);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('weekly-plans.reports.show', $report)->with('status', 'Management report created.');
    }

    public function show(Request $request, WeeklyPlanReport $report): Response
    {
        $actor = $request->user();
        abort_unless($actor->can('weekly_plans.view') && $report->plans()->where(fn ($query) => $query->visibleTo($actor))->exists(), 403);

        return Inertia::render('weekly-plans/reports/show', [
            'report' => $report->load(['plans:id,plan_number,title', 'owner:id,name', 'submitter:id,name', 'reviewer:id,name']),
            'can' => [
                'submit' => $report->status === 'draft' && $actor->can('weekly_plans.submit_report'),
                'review' => $report->status === 'submitted' && $actor->can('weekly_plans.review_report'),
            ],
        ]);
    }

    public function submit(Request $request, WeeklyPlanReport $report): RedirectResponse
    {
        abort_unless($request->user()->can('weekly_plans.submit_report'), 403);
        abort_unless($report->plans()->where(fn ($query) => $query->visibleTo($request->user()))->exists(), 403);

        try {
            $this->reports->submit($report, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Management report submitted.');
    }

    public function review(Request $request, WeeklyPlanReport $report): RedirectResponse
    {
        abort_unless($request->user()->can('weekly_plans.review_report'), 403);
        abort_unless($report->plans()->where(fn ($query) => $query->visibleTo($request->user()))->exists(), 403);
        $data = $request->validate([
            'status' => ['required', 'in:approved,returned'],
            'notes' => ['nullable', 'string', 'max:10000'],
        ]);

        try {
            $this->reports->review($report, $data['status'], $data['notes'] ?? null, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Management report reviewed.');
    }
}
