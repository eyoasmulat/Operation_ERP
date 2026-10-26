<?php

namespace App\Http\Controllers\WeeklyPlans;

use App\Http\Controllers\Access\AccessController;
use App\Models\WeeklyCommitment;
use App\Models\WeeklyCommitmentEvidence;
use App\Models\WeeklyPlan;
use App\Services\Audit\AuditAccessLogger;
use App\Services\WeeklyPlans\WeeklyPlanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class WeeklyCommitmentEvidenceController extends AccessController
{
    public function __construct(private readonly WeeklyPlanService $plans) {}

    public function store(Request $request, WeeklyPlan $weeklyPlan, WeeklyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('manageEvidence', $weeklyPlan);
        abort_unless((int) $commitment->weekly_plan_id === (int) $weeklyPlan->id, 404);

        $maxKb = (int) config('weekly_plans.evidence.max_kb', 5120);
        $mimes = implode(',', (array) config('weekly_plans.evidence.mimes', []));

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'file' => ['required', 'file', "max:{$maxKb}", "mimes:{$mimes}"],
        ]);

        try {
            $this->plans->addEvidence($commitment, $data['file'], $data['title'], $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Evidence uploaded.');
    }

    public function download(WeeklyPlan $weeklyPlan, WeeklyCommitment $commitment, WeeklyCommitmentEvidence $evidence): StreamedResponse
    {
        Gate::authorize('view', $weeklyPlan);
        abort_unless((int) $commitment->weekly_plan_id === (int) $weeklyPlan->id, 404);
        abort_unless((int) $evidence->weekly_commitment_id === (int) $commitment->id, 404);
        abort_unless(Storage::disk('local')->exists($evidence->path), 404);

        app(AuditAccessLogger::class)->downloaded('weekly_plan.evidence_downloaded', $evidence, request()->user(), [
            'filename' => $evidence->original_name,
            'weekly_plan_id' => $weeklyPlan->id,
            'commitment_id' => $commitment->id,
        ]);

        return Storage::disk('local')->download($evidence->path, $evidence->original_name);
    }

    public function destroy(Request $request, WeeklyPlan $weeklyPlan, WeeklyCommitment $commitment, WeeklyCommitmentEvidence $evidence): RedirectResponse
    {
        Gate::authorize('manageEvidence', $weeklyPlan);
        abort_unless((int) $commitment->weekly_plan_id === (int) $weeklyPlan->id, 404);

        try {
            $this->plans->removeEvidence($commitment, $evidence, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Evidence removed.');
    }
}
