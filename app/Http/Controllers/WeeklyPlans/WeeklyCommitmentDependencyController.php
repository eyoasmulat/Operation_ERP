<?php

namespace App\Http\Controllers\WeeklyPlans;

use App\Http\Controllers\Access\AccessController;
use App\Models\WeeklyCommitment;
use App\Models\WeeklyCommitmentDependency;
use App\Models\WeeklyPlan;
use App\Services\WeeklyPlans\WeeklyPlanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Throwable;

class WeeklyCommitmentDependencyController extends AccessController
{
    public function __construct(private readonly WeeklyPlanService $plans) {}

    public function store(Request $request, WeeklyPlan $weeklyPlan, WeeklyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('manageDependencies', $weeklyPlan);
        abort_unless((int) $commitment->weekly_plan_id === (int) $weeklyPlan->id, 404);
        $data = $request->validate(['depends_on_commitment_id' => ['required', 'integer', 'exists:weekly_commitments,id']]);
        $dependency = WeeklyCommitment::query()->findOrFail($data['depends_on_commitment_id']);

        try {
            $this->plans->addDependency($commitment, $dependency, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Dependency added.');
    }

    public function destroy(Request $request, WeeklyPlan $weeklyPlan, WeeklyCommitment $commitment, WeeklyCommitmentDependency $dependency): RedirectResponse
    {
        Gate::authorize('manageDependencies', $weeklyPlan);
        abort_unless((int) $commitment->weekly_plan_id === (int) $weeklyPlan->id, 404);

        try {
            $this->plans->removeDependency($commitment, $dependency, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Dependency removed.');
    }
}
