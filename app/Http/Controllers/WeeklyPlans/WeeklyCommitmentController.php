<?php

namespace App\Http\Controllers\WeeklyPlans;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\WeeklyPlans\WeeklyCommitmentRequest;
use App\Models\WeeklyCommitment;
use App\Models\WeeklyPlan;
use App\Services\WeeklyPlans\WeeklyPlanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Throwable;

class WeeklyCommitmentController extends AccessController
{
    public function __construct(private readonly WeeklyPlanService $plans) {}

    public function store(WeeklyCommitmentRequest $request, WeeklyPlan $weeklyPlan): RedirectResponse
    {
        Gate::authorize('amendCommitments', $weeklyPlan);

        try {
            $this->plans->saveCommitment($weeklyPlan, null, $request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Commitment added.');
    }

    public function update(WeeklyCommitmentRequest $request, WeeklyPlan $weeklyPlan, WeeklyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('update', $weeklyPlan);
        abort_unless((int) $commitment->weekly_plan_id === (int) $weeklyPlan->id, 404);

        try {
            $this->plans->saveCommitment($weeklyPlan, $commitment, $request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Commitment saved.');
    }

    public function destroy(Request $request, WeeklyPlan $weeklyPlan, WeeklyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('update', $weeklyPlan);
        abort_unless((int) $commitment->weekly_plan_id === (int) $weeklyPlan->id, 404);

        try {
            $this->plans->deleteCommitment($weeklyPlan, $commitment, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Commitment removed.');
    }

    public function start(Request $request, WeeklyPlan $weeklyPlan, WeeklyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('submitCommitment', $weeklyPlan);
        abort_unless((int) $commitment->weekly_plan_id === (int) $weeklyPlan->id, 404);

        try {
            $this->plans->startCommitment($commitment, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Commitment started.');
    }

    public function submit(Request $request, WeeklyPlan $weeklyPlan, WeeklyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('submitCommitment', $weeklyPlan);
        abort_unless((int) $commitment->weekly_plan_id === (int) $weeklyPlan->id, 404);
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:5000']]);

        try {
            $this->plans->submitCommitment($commitment, $data, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Commitment submitted for review.');
    }

    public function approve(Request $request, WeeklyPlan $weeklyPlan, WeeklyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('reviewCommitment', $weeklyPlan);
        abort_unless((int) $commitment->weekly_plan_id === (int) $weeklyPlan->id, 404);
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

    public function checkIn(Request $request, WeeklyPlan $weeklyPlan, WeeklyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('submitCommitment', $weeklyPlan);
        abort_unless((int) $commitment->weekly_plan_id === (int) $weeklyPlan->id, 404);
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

    public function actual(Request $request, WeeklyPlan $weeklyPlan, WeeklyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('submitCommitment', $weeklyPlan);
        abort_unless((int) $commitment->weekly_plan_id === (int) $weeklyPlan->id, 404);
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

    public function returnCommitment(Request $request, WeeklyPlan $weeklyPlan, WeeklyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('reviewCommitment', $weeklyPlan);
        abort_unless((int) $commitment->weekly_plan_id === (int) $weeklyPlan->id, 404);
        $data = $request->validate(['notes' => ['required', 'string', 'max:5000']]);

        try {
            $this->plans->returnCommitment($commitment, $data, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Commitment returned.');
    }

    public function miss(Request $request, WeeklyPlan $weeklyPlan, WeeklyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('reviewCommitment', $weeklyPlan);
        abort_unless((int) $commitment->weekly_plan_id === (int) $weeklyPlan->id, 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        try {
            $this->plans->missCommitment($commitment, $data, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Commitment marked missed.');
    }
}
