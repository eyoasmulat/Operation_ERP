<?php

namespace App\Http\Controllers\Performance;

use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Models\PerformanceGoal;
use App\Models\PerformanceReview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmployeePerformanceController extends Controller
{
    public function __invoke(Request $request, EmployeeProfile $employee): Response
    {
        $actor = $request->user();
        $isOwn = (int) $employee->user_id === (int) $actor->getKey();

        abort_unless($isOwn || $actor->can('performance.view', $employee), 403);

        $reviews = PerformanceReview::query()
            ->visibleTo($actor)
            ->where('employee_profile_id', $employee->id)
            ->with(['reviewer:id,name', 'cycle:id,name'])
            ->orderByDesc('period_end')
            ->orderByDesc('id')
            ->get()
            ->map(function (PerformanceReview $r) use ($actor, $employee): array {
                $showRating = $actor->can('seeManagerContent', $r);
                $goals = PerformanceGoal::query()->where('employee_profile_id', $employee->id)->whereNotNull('agreed_at')
                    ->where(fn (Builder $q) => $q->where('performance_review_id', $r->id)->when($r->performance_cycle_id, fn (Builder $c) => $c->orWhere('performance_cycle_id', $r->performance_cycle_id)))
                    ->get(['status']);

                return [
                    'id' => $r->id,
                    'title' => $r->title,
                    'cycle' => $r->cycle?->name,
                    'period_start' => $r->period_start->toDateString(),
                    'period_end' => $r->period_end->toDateString(),
                    'due_date' => $r->due_date?->toDateString(),
                    'status' => $r->status,
                    'legacy' => $r->legacy,
                    'overall_rating' => $showRating ? $r->overall_rating : null,
                    'reviewer' => $showRating ? $r->reviewer?->name : null,
                    'goals_total' => $goals->count(),
                    'goals_achieved' => $goals->where('status', PerformanceGoal::ACHIEVED)->count(),
                ];
            })->all();

        return Inertia::render('performance/employee', [
            'employee' => ['id' => $employee->id, 'name' => $employee->full_name, 'number' => $employee->employee_number],
            'reviews' => $reviews,
            'rating_labels' => PerformanceReview::RATING_LABELS,
            'can' => ['create' => ! $isOwn && $actor->can('performance.create', $employee)],
        ]);
    }
}
