<?php

namespace App\Http\Controllers\MonthlyPlans;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\MonthlyPlans\MonthlyCommitmentRequest;
use App\Models\MonthlyCommitment;
use App\Models\MonthlyPlan;
use App\Services\MonthlyPlans\MonthlyPlanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Throwable;

class MonthlyCommitmentController extends AccessController
{
    public function __construct(private readonly MonthlyPlanService $plans) {}

    public function store(MonthlyCommitmentRequest $request, MonthlyPlan $monthlyPlan): RedirectResponse
    {
        Gate::authorize('amendCommitments', $monthlyPlan);

        try {
            $this->plans->saveCommitment($monthlyPlan, null, $request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Commitment added.');
    }

    public function update(MonthlyCommitmentRequest $request, MonthlyPlan $monthlyPlan, MonthlyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('update', $monthlyPlan);
        abort_unless((int) $commitment->monthly_plan_id === (int) $monthlyPlan->id, 404);

        try {
            $this->plans->saveCommitment($monthlyPlan, $commitment, $request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Commitment saved.');
    }

    public function destroy(Request $request, MonthlyPlan $monthlyPlan, MonthlyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('update', $monthlyPlan);
        abort_unless((int) $commitment->monthly_plan_id === (int) $monthlyPlan->id, 404);

        try {
            $this->plans->deleteCommitment($monthlyPlan, $commitment, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Commitment removed.');
    }

    public function start(Request $request, MonthlyPlan $monthlyPlan, MonthlyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('submitCommitment', $monthlyPlan);
        abort_unless((int) $commitment->monthly_plan_id === (int) $monthlyPlan->id, 404);

        try {
            $this->plans->startCommitment($commitment, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Commitment started.');
    }

    public function submit(Request $request, MonthlyPlan $monthlyPlan, MonthlyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('submitCommitment', $monthlyPlan);
        abort_unless((int) $commitment->monthly_plan_id === (int) $monthlyPlan->id, 404);
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:5000']]);

        try {
            $this->plans->submitCommitment($commitment, $data, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Commitment submitted for review.');
    }

    public function approve(Request $request, MonthlyPlan $monthlyPlan, MonthlyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('reviewCommitment', $monthlyPlan);
        abort_unless((int) $commitment->monthly_plan_id === (int) $monthlyPlan->id, 404);
        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:5000'],
            'evidence_acknowledged' => ['nullable', 'boolean'],
        ]);

        try {
            $this->plans->approveCommitment($commitment, $data, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Commitment approved.');
    }

    public function checkIn(Request $request, MonthlyPlan $monthlyPlan, MonthlyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('submitCommitment', $monthlyPlan);
        abort_unless((int) $commitment->monthly_plan_id === (int) $monthlyPlan->id, 404);
        $data = $request->validate([
            'progress_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->plans->checkInCommitment($commitment, $data, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Check-in saved.');
    }

    public function actual(Request $request, MonthlyPlan $monthlyPlan, MonthlyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('submitCommitment', $monthlyPlan);
        abort_unless((int) $commitment->monthly_plan_id === (int) $monthlyPlan->id, 404);
        $data = $request->validate([
            'actual_output' => ['nullable', 'string', 'max:5000'],
            'actual_completed_date' => ['nullable', 'date'],
        ]);

        try {
            $this->plans->updateActualResult($commitment, $data, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Actual result saved.');
    }

    public function returnCommitment(Request $request, MonthlyPlan $monthlyPlan, MonthlyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('reviewCommitment', $monthlyPlan);
        abort_unless((int) $commitment->monthly_plan_id === (int) $monthlyPlan->id, 404);
        $data = $request->validate(['notes' => ['required', 'string', 'max:5000']]);

        try {
            $this->plans->returnCommitment($commitment, $data, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Commitment returned.');
    }

    public function miss(Request $request, MonthlyPlan $monthlyPlan, MonthlyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('reviewCommitment', $monthlyPlan);
        abort_unless((int) $commitment->monthly_plan_id === (int) $monthlyPlan->id, 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        try {
            $this->plans->missCommitment($commitment, $data, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Commitment marked missed.');
    }
}
