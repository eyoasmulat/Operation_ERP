<?php

namespace App\Http\Controllers\MonthlyPlans;

use App\Http\Controllers\Access\AccessController;
use App\Models\MonthlyCommitment;
use App\Models\MonthlyCommitmentDependency;
use App\Models\MonthlyPlan;
use App\Services\MonthlyPlans\MonthlyPlanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Throwable;

class MonthlyCommitmentDependencyController extends AccessController
{
    public function __construct(private readonly MonthlyPlanService $plans) {}

    public function store(Request $request, MonthlyPlan $monthlyPlan, MonthlyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('manageDependencies', $monthlyPlan);
        abort_unless((int) $commitment->monthly_plan_id === (int) $monthlyPlan->id, 404);
        $data = $request->validate(['depends_on_commitment_id' => ['required', 'integer', 'exists:monthly_commitments,id']]);
        $dependency = MonthlyCommitment::query()->findOrFail($data['depends_on_commitment_id']);

        try {
            $this->plans->addDependency($commitment, $dependency, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Dependency added.');
    }

    public function destroy(Request $request, MonthlyPlan $monthlyPlan, MonthlyCommitment $commitment, MonthlyCommitmentDependency $dependency): RedirectResponse
    {
        Gate::authorize('manageDependencies', $monthlyPlan);
        abort_unless((int) $commitment->monthly_plan_id === (int) $monthlyPlan->id, 404);

        try {
            $this->plans->removeDependency($commitment, $dependency, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Dependency removed.');
    }
}
