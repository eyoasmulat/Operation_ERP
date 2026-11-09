<?php

namespace App\Http\Controllers\Performance;

use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Models\PerformanceGoal;
use App\Models\PerformanceReview;
use App\Models\User;
use App\Support\DataTableHtml;
use App\Support\PerformanceHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class EmployeePerformanceController extends Controller
{
    public function __invoke(Request $request, EmployeeProfile $employee): Response
    {
        $actor = $request->user();
        $isOwn = (int) $employee->user_id === (int) $actor->getKey();

        abort_unless($isOwn || $actor->can('performance.view', $employee), 403);

        $reviews = $this->history($actor, $employee);

        return Inertia::render('performance/employee', [
            'employee' => ['id' => $employee->id, 'name' => $employee->full_name, 'number' => $employee->employee_number],
            'reviews' => $reviews,
            'rating_labels' => PerformanceReview::RATING_LABELS,
            'can' => ['create' => ! $isOwn && $actor->can('performance.create', $employee)],
        ]);
    }

    /** The review history as the Yajra table of the design. */
    public function data(Request $request, EmployeeProfile $employee): JsonResponse
    {
        $actor = $request->user();
        $isOwn = (int) $employee->user_id === (int) $actor->getKey();

        abort_unless($isOwn || $actor->can('performance.view', $employee), 403);

        $search = $request->input('search.value');
        if (! is_string($search) || $search === '') {
            $search = is_string($request->input('search')) ? $request->input('search') : '';
        }
        $rawRows = collect($this->history($actor, $employee));

        if (filled($search)) {
            $like = Str::lower(trim($search));
            $rawRows = $rawRows->filter(fn (array $r) => Str::contains(Str::lower($r['title'] ?? ''), $like)
                || Str::contains(Str::lower($r['cycle'] ?? ''), $like)
                || Str::contains(Str::lower($r['reviewer'] ?? ''), $like));
        }

        $rows = $rawRows->map(fn (array $r): array => [
            'review' => '<a data-inertia-link href="'.e(route('performance.show', $r['id'])).'" class="font-bold text-foreground hover:text-primary">'.e($r['cycle'] ?? $r['title']).'</a>',
            'period' => PerformanceHtml::period($r['period_start'], $r['period_end']),
            'status' => PerformanceHtml::reviewStatus($r['status']),
            'rating' => $r['overall_rating'] === null ? '—' : e($r['overall_rating'].' · '.(PerformanceReview::RATING_LABELS[$r['overall_rating']] ?? '')),
            'goals' => e($r['goals_achieved'].' / '.$r['goals_total']),
            'reviewer' => e($r['reviewer'] ?? '—'),
            'actions' => DataTableHtml::eyeLink(route('performance.show', $r['id']), 'Open review'),
        ])->values();

        return DataTables::collection($rows)
            ->filter(fn () => null)
            ->rawColumns(['review', 'period', 'status', 'actions'])
            ->toJson();
    }

    /** @return list<array<string, mixed>> */
    private function history(User $actor, EmployeeProfile $employee): array
    {
        return PerformanceReview::query()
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
    }
}
