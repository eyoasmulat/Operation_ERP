<?php

namespace App\Http\Controllers\Performance;

use App\Http\Controllers\Controller;
use App\Models\PerformanceEvidence;
use App\Models\PerformanceReview;
use App\Services\Performance\EvidenceCollector;
use App\Services\Performance\EvidenceService;
use App\Support\PerformanceSettings;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PerformanceEvidenceController extends Controller
{
    public function __construct(
        private readonly EvidenceCollector $collector,
        private readonly EvidenceService $evidence,
    ) {}

    /** Approved work the viewer may attach. Context only: there is no rating or score in this response. */
    public function candidates(Request $request, PerformanceReview $review): JsonResponse
    {
        $attached = $review->evidence()->get(['source_type', 'source_id'])->map(fn ($e) => $e->source_type.':'.$e->source_id)->all();

        return response()->json([
            'notice' => 'Counts and dates are context for your judgement. They never decide a rating.',
            'candidates' => $this->collector->candidates($review, $request->user())->map(fn (array $c) => [
                ...$c,
                'source_label' => EvidenceCollector::label($c['source_type']),
                'attached' => in_array($c['source_type'].':'.$c['source_id'], $attached, true),
            ])->values()->all(),
        ]);
    }

    public function store(Request $request, PerformanceReview $review): RedirectResponse
    {
        $data = $request->validate([
            'source_type' => ['required', 'string', 'in:'.implode(',', PerformanceSettings::evidenceSources())],
            'source_id' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:2000'],
            'performance_goal_id' => ['nullable', 'integer'],
        ]);

        try {
            $this->evidence->attach($review, $data['source_type'], (int) $data['source_id'], $data['note'] ?? null, $data['performance_goal_id'] ?? null, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['evidence' => $e->getMessage()]);
        }

        return back()->with('status', 'Evidence attached.');
    }

    public function destroy(Request $request, PerformanceReview $review, PerformanceEvidence $evidence): RedirectResponse
    {
        try {
            $this->evidence->remove($evidence);
        } catch (DomainException $e) {
            return back()->withErrors(['evidence' => $e->getMessage()]);
        }

        return back()->with('status', 'Evidence removed.');
    }
}
