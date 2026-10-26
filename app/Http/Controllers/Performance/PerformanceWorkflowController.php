<?php

namespace App\Http\Controllers\Performance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Performance\SelfAssessmentRequest;
use App\Models\PerformanceReview;
use App\Services\Performance\ReviewAssessmentService;
use App\Services\Performance\ReviewWorkflow;
use Closure;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PerformanceWorkflowController extends Controller
{
    public function __construct(
        private readonly ReviewWorkflow $workflow,
        private readonly ReviewAssessmentService $assessments,
    ) {}

    public function start(Request $request, PerformanceReview $review): RedirectResponse
    {
        return $this->run(fn () => $this->workflow->start($review, $request->user()), 'The review has started.');
    }

    public function saveSelf(SelfAssessmentRequest $request, PerformanceReview $review): RedirectResponse
    {
        return $this->run(fn () => $this->assessments->saveSelf($review, (array) $request->validated('ratings', []), $request->validated('summary')), 'Self-assessment saved.');
    }

    public function submitSelf(SelfAssessmentRequest $request, PerformanceReview $review): RedirectResponse
    {
        return $this->run(function () use ($request, $review): void {
            $this->assessments->saveSelf($review, (array) $request->validated('ratings', []), $request->validated('summary'));
            $this->workflow->submitSelf($review->refresh(), $request->user());
        }, 'Your self-assessment was submitted.');
    }

    public function submitManager(Request $request, PerformanceReview $review): RedirectResponse
    {
        return $this->run(fn () => $this->workflow->submitManager($review, $request->user()), 'Submitted for approval.');
    }

    public function approve(Request $request, PerformanceReview $review): RedirectResponse
    {
        return $this->run(fn () => $this->workflow->approve($review, $request->user()), 'Review approved. Release it to share it with the employee.');
    }

    public function returnToManager(Request $request, PerformanceReview $review): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:3000']]);

        return $this->run(fn () => $this->workflow->returnToManager($review, $request->user(), $data['reason']), 'Review returned to the reviewer.');
    }

    public function release(Request $request, PerformanceReview $review): RedirectResponse
    {
        return $this->run(fn () => $this->workflow->release($review, $request->user()), 'Review released to the employee.');
    }

    public function amend(Request $request, PerformanceReview $review): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:3000'],
            'overall_rating' => ['nullable', 'integer', 'between:1,5'],
            'manager_summary' => ['nullable', 'string', 'max:10000'],
            'ratings' => ['nullable', 'array'],
            'ratings.*.rating' => ['nullable', 'integer', 'between:1,5'],
            'ratings.*.comment' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->run(fn () => $this->workflow->amend($review, $request->user(), $data['reason'], isset($data['overall_rating']) ? (int) $data['overall_rating'] : null, $data['manager_summary'] ?? null, $data['ratings'] ?? []), 'Amendment recorded. The earlier version is kept in the history.');
    }

    public function acknowledge(Request $request, PerformanceReview $review): RedirectResponse
    {
        $data = $request->validate(['comment' => ['nullable', 'string', 'max:3000']]);

        return $this->run(fn () => $this->workflow->acknowledge($review, $request->user(), $data['comment'] ?? null), 'Thank you. Your acknowledgement was recorded.');
    }

    public function cancel(Request $request, PerformanceReview $review): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:3000']]);

        return $this->run(fn () => $this->workflow->cancel($review, $request->user(), $data['reason']), 'Review cancelled.');
    }

    public function reassign(Request $request, PerformanceReview $review): RedirectResponse
    {
        $data = $request->validate([
            'reviewer_id' => ['nullable', 'integer', 'exists:users,id'],
            'approver_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        return $this->run(fn () => $this->workflow->reassign($review, $request->user(), $data['reviewer_id'] ?? null, $data['approver_id'] ?? null), 'Reviewer and approver updated.');
    }

    /** @param  Closure(): mixed  $action */
    private function run(Closure $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (DomainException $e) {
            return back()->withErrors(['review' => $e->getMessage()]);
        }

        return back()->with('status', $success);
    }
}
