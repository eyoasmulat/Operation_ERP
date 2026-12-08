<?php

namespace App\Http\Controllers\MonthlyPlans;

use App\Http\Controllers\Access\AccessController;
use App\Models\MonthlyCommitment;
use App\Models\MonthlyCommitmentEvidence;
use App\Models\MonthlyPlan;
use App\Services\Audit\AuditAccessLogger;
use App\Services\MonthlyPlans\MonthlyPlanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class MonthlyCommitmentEvidenceController extends AccessController
{
    public function __construct(private readonly MonthlyPlanService $plans) {}

    public function store(Request $request, MonthlyPlan $monthlyPlan, MonthlyCommitment $commitment): RedirectResponse
    {
        Gate::authorize('manageEvidence', $monthlyPlan);
        abort_unless((int) $commitment->monthly_plan_id === (int) $monthlyPlan->id, 404);

        $maxKb = (int) config('monthly_plans.evidence.max_kb', 5120);
        $mimes = implode(',', (array) config('monthly_plans.evidence.mimes', []));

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

    public function download(MonthlyPlan $monthlyPlan, MonthlyCommitment $commitment, MonthlyCommitmentEvidence $evidence): StreamedResponse
    {
        Gate::authorize('view', $monthlyPlan);
        abort_unless((int) $commitment->monthly_plan_id === (int) $monthlyPlan->id, 404);
        abort_unless((int) $evidence->monthly_commitment_id === (int) $commitment->id, 404);
        abort_unless(Storage::disk('local')->exists($evidence->path), 404);

        app(AuditAccessLogger::class)->downloaded('monthly_plan.evidence_downloaded', $evidence, request()->user(), [
            'filename' => $evidence->original_name,
            'monthly_plan_id' => $monthlyPlan->id,
            'commitment_id' => $commitment->id,
        ]);

        return Storage::disk('local')->download($evidence->path, $evidence->original_name);
    }

    public function destroy(Request $request, MonthlyPlan $monthlyPlan, MonthlyCommitment $commitment, MonthlyCommitmentEvidence $evidence): RedirectResponse
    {
        Gate::authorize('manageEvidence', $monthlyPlan);
        abort_unless((int) $commitment->monthly_plan_id === (int) $monthlyPlan->id, 404);

        try {
            $this->plans->removeEvidence($commitment, $evidence, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Evidence removed.');
    }
}
