<?php

namespace App\Http\Controllers\Performance;

use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\PerformanceGoal;
use App\Models\PerformanceReview;
use App\Services\Hr\WorkCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TeamPerformanceController extends Controller
{
    public function __construct(private readonly WorkCalendar $calendar) {}

    public function __invoke(Request $request): Response
    {
        $actor = $request->user();
        $own = $actor->employeeProfile()->first();
        $today = $this->calendar->today();

        $people = $own === null ? collect() : EmployeeProfile::query()
            ->accessibleBy($actor, 'performance.view')
            ->where('employee_profiles.id', '!=', $own->id)
            ->where('employment_status', 'active')
            ->where(fn (Builder $q) => $q->where('reporting_manager_id', $own->id)
                ->orWhereIn('organizational_unit_id', OrganizationalUnit::query()->where('lead_employee_profile_id', $own->id)->select('id')))
            ->orderBy('full_name')->limit(200)->get();

        $rows = $people->map(function (EmployeeProfile $e) use ($actor, $today): array {
            $review = PerformanceReview::query()->visibleTo($actor)->where('employee_profile_id', $e->id)->whereIn('status', PerformanceReview::OPEN_STATUSES)->latest('period_end')->first();
            $goals = PerformanceGoal::query()->where('employee_profile_id', $e->id)->whereIn('status', PerformanceGoal::ACTIVE)->get(['deadline', 'status']);

            return [
                'id' => $e->id,
                'name' => $e->full_name,
                'job_title' => $e->job_title,
                'review' => $review === null ? null : [
                    'id' => $review->id,
                    'status' => $review->status,
                    'stage_due' => $review->currentStageDue(),
                    'overdue' => $review->currentStageDue() !== null && $review->currentStageDue() < $today,
                ],
                'goals_active' => $goals->count(),
                'goals_overdue' => $goals->filter(fn ($g) => $g->deadline !== null && $g->deadline->toDateString() < $today)->count(),
            ];
        })->all();

        return Inertia::render('performance/team', [
            'people' => $rows,
            'awaiting_my_approval' => PerformanceReview::query()->visibleTo($actor)->where('approver_id', $actor->getKey())->where('status', PerformanceReview::PENDING_APPROVAL)->count(),
            'awaiting_my_review' => PerformanceReview::query()->where('reviewer_id', $actor->getKey())->whereIn('status', [PerformanceReview::MANAGER_ASSESSMENT, PerformanceReview::RETURNED])->count(),
        ]);
    }
}
