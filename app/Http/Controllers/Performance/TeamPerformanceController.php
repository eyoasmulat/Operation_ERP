<?php

namespace App\Http\Controllers\Performance;

use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\PerformanceGoal;
use App\Models\PerformanceReview;
use App\Models\User;
use App\Services\Hr\WorkCalendar;
use App\Support\DataTableHtml;
use App\Support\PerformanceHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class TeamPerformanceController extends Controller
{
    public function __construct(private readonly WorkCalendar $calendar) {}

    public function __invoke(Request $request): Response
    {
        $actor = $request->user();
        $rows = $this->rows($actor);
        $awaitingReview = PerformanceReview::query()->where('reviewer_id', $actor->getKey())->whereIn('status', [PerformanceReview::MANAGER_ASSESSMENT, PerformanceReview::RETURNED])->count();

        return Inertia::render('performance/team', [
            'people' => $rows,
            'stats' => [
                'people' => count($rows),
                'need_my_assessment' => $awaitingReview,
                'overdue' => count(array_filter($rows, fn (array $p) => $p['review'] !== null && $p['review']['overdue'])),
                'without_goals' => count(array_filter($rows, fn (array $p) => $p['goals_active'] === 0)),
            ],
            'awaiting_my_approval' => PerformanceReview::query()->visibleTo($actor)->where('approver_id', $actor->getKey())->where('status', PerformanceReview::PENDING_APPROVAL)->count(),
            'awaiting_my_review' => $awaitingReview,
        ]);
    }

    /** The same people as the page, drawn as the Yajra table of the design (person, review, period, stage, goals, Open). */
    public function data(Request $request): JsonResponse
    {
        $search = $request->input('search.value');
        if (! is_string($search) || $search === '') {
            $search = is_string($request->input('search')) ? $request->input('search') : '';
        }
        $rawRows = collect($this->rows($request->user()));

        if (filled($search)) {
            $like = Str::lower(trim($search));
            $rawRows = $rawRows->filter(fn (array $p) => Str::contains(Str::lower($p['name'] ?? ''), $like)
                || Str::contains(Str::lower($p['job_title'] ?? ''), $like)
                || ($p['review'] !== null && Str::contains(Str::lower($p['review']['title'] ?? ''), $like)));
        }

        $rows = $rawRows->map(function (array $p): array {
            $review = $p['review'];
            $goals = $p['goals_active'] === 0
                ? 'No goals yet'
                : $p['goals_active'].' agreed'.($p['goals_overdue'] > 0 ? ' · '.$p['goals_overdue'].' overdue' : '');
            $targetUrl = $review === null ? route('performance.employee', $p['id']) : route('performance.show', $review['id']);

            return [
                'person' => PerformanceHtml::personLink(route('performance.employee', $p['id']), $p['name'], $p['job_title']),
                'review' => $review === null ? '<span class="text-muted-foreground">No open review</span>' : '<span class="font-medium text-foreground">'.e($review['title']).'</span>',
                'period' => $review === null ? '—' : PerformanceHtml::period($review['period_start'], $review['period_end']),
                'status' => $review === null ? '—' : PerformanceHtml::reviewStatus($review['status'], $review['overdue']),
                'goals' => e($goals),
                'open' => DataTableHtml::link($targetUrl, 'Open', 'link'),
                'actions' => DataTableHtml::eyeLink($targetUrl, 'Open'),
            ];
        })->values();

        return DataTables::collection($rows)
            ->filter(fn () => null)
            ->rawColumns(['person', 'review', 'period', 'status', 'open', 'actions'])
            ->toJson();
    }

    /** @return list<array<string, mixed>> */
    private function rows(User $actor): array
    {
        $own = $actor->employeeProfile()->first();
        $today = $this->calendar->today();

        $people = $own === null ? collect() : EmployeeProfile::query()
            ->accessibleBy($actor, 'performance.view')
            ->where('employee_profiles.id', '!=', $own->id)
            ->where('employment_status', 'active')
            ->where(fn (Builder $q) => $q->where('reporting_manager_id', $own->id)
                ->orWhereIn('organizational_unit_id', OrganizationalUnit::query()->where('lead_employee_profile_id', $own->id)->select('id')))
            ->orderBy('full_name')->limit(200)->get();

        return $people->map(function (EmployeeProfile $e) use ($actor, $today): array {
            $review = PerformanceReview::query()->visibleTo($actor)->with('cycle:id,name')->where('employee_profile_id', $e->id)->whereIn('status', PerformanceReview::OPEN_STATUSES)->latest('period_end')->first();
            $goals = PerformanceGoal::query()->where('employee_profile_id', $e->id)->whereIn('status', PerformanceGoal::ACTIVE)->get(['deadline', 'status']);

            return [
                'id' => $e->id,
                'name' => $e->full_name,
                'job_title' => $e->job_title,
                'review' => $review === null ? null : [
                    'id' => $review->id,
                    'title' => $review->cycle?->name ?? $review->title,
                    'period_start' => $review->period_start?->toDateString(),
                    'period_end' => $review->period_end?->toDateString(),
                    'status' => $review->status,
                    'stage_due' => $review->currentStageDue(),
                    'overdue' => $review->currentStageDue() !== null && $review->currentStageDue() < $today,
                ],
                'goals_active' => $goals->count(),
                'goals_overdue' => $goals->filter(fn ($g) => $g->deadline !== null && $g->deadline->toDateString() < $today)->count(),
            ];
        })->all();
    }
}
