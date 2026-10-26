<?php

namespace App\Http\Controllers\Performance;

use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Models\PerformanceFeedback;
use App\Models\PerformanceFeedbackRequest;
use App\Models\PerformanceReview;
use App\Services\Audit\AuditAccessLogger;
use App\Services\Performance\FeedbackService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PerformanceFeedbackController extends Controller
{
    public function __construct(
        private readonly FeedbackService $feedback,
        private readonly AuditAccessLogger $access,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $this->access->viewed('performance_feedback.viewed', null, $actor, null, 'feedback');

        $rows = $this->feedback->visibleTo(PerformanceFeedback::query(), $actor)->with(['employee:id,full_name,employee_number', 'giver:id,name'])
            ->when($request->integer('employee') > 0, fn ($q) => $q->where('employee_profile_id', $request->integer('employee')))
            ->latest('id')->paginate(20)->withQueryString()
            ->through(fn (PerformanceFeedback $f) => [
                'id' => $f->id,
                'employee' => ['id' => $f->employee?->id, 'name' => $f->employee?->full_name],
                'giver' => $this->feedback->giverVisibleTo($f, $actor) ? $f->giver?->name : null,
                'kind' => $f->kind,
                'visibility' => $f->visibility,
                'body' => $f->body,
                'at' => $f->created_at?->toIso8601String(),
            ]);

        return Inertia::render('performance/feedback', [
            'feedback' => $rows,
            'requests' => PerformanceFeedbackRequest::query()->where('requested_from_user_id', $actor->getKey())->where('status', PerformanceFeedbackRequest::PENDING)
                ->with('employee:id,full_name')->get()->map(fn ($r) => ['id' => $r->id, 'employee' => $r->employee?->full_name, 'due_date' => $r->due_date?->toDateString()])->all(),
            'employees' => $actor->can('performance.feedback')
                ? EmployeeProfile::query()->where('employment_status', 'active')->where('user_id', '!=', $actor->getKey())->orderBy('full_name')->limit(500)->get(['id', 'full_name', 'employee_number'])
                    ->map(fn ($e) => ['value' => (string) $e->id, 'label' => "{$e->full_name} ({$e->employee_number})"])->all()
                : [],
            'can' => ['give' => $actor->can('performance.feedback')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'employee_profile_id' => ['required', 'integer', 'exists:employee_profiles,id'],
            'kind' => ['required', 'in:praise,constructive'],
            'visibility' => ['required', 'in:'.implode(',', PerformanceFeedback::VISIBILITIES)],
            'body' => ['required', 'string', 'min:5', 'max:5000'],
            'performance_review_id' => ['nullable', 'integer', 'exists:performance_reviews,id'],
            'performance_goal_id' => ['nullable', 'integer', 'exists:performance_goals,id'],
        ]);

        $employee = EmployeeProfile::query()->findOrFail($data['employee_profile_id']);
        abort_unless($request->user()->can('giveTo', [PerformanceFeedback::class, $employee]), 403);

        try {
            $this->feedback->give($employee, $data, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['feedback' => $e->getMessage()]);
        }

        return back()->with('status', 'Feedback sent.');
    }

    /** The reviewer asks colleagues for feedback on the employee. */
    public function request(Request $request, PerformanceReview $review): RedirectResponse
    {
        $data = $request->validate([
            'user_ids' => ['required', 'array', 'min:1', 'max:10'],
            'user_ids.*' => ['integer', 'exists:users,id'],
            'due_date' => ['nullable', 'date'],
        ]);

        try {
            $created = $this->feedback->request($review, $data['user_ids'], $data['due_date'] ?? null, $request->user());
        } catch (ValidationException $e) {
            throw $e;
        } catch (DomainException $e) {
            return back()->withErrors(['feedback' => $e->getMessage()]);
        }

        return back()->with('status', $created === 0 ? 'Everyone you chose had already been asked.' : "Feedback requested from {$created} colleague(s).");
    }

    public function respond(Request $request, PerformanceFeedbackRequest $feedbackRequest): RedirectResponse
    {
        abort_unless((int) $feedbackRequest->requested_from_user_id === (int) $request->user()->getKey(), 403);
        $data = $request->validate(['body' => ['required', 'string', 'min:5', 'max:5000']]);

        try {
            $this->feedback->respond($feedbackRequest, $data['body'], $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['feedback' => $e->getMessage()]);
        }

        return back()->with('status', 'Thank you. Your feedback was sent.');
    }

    public function decline(Request $request, PerformanceFeedbackRequest $feedbackRequest): RedirectResponse
    {
        try {
            $this->feedback->decline($feedbackRequest, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['feedback' => $e->getMessage()]);
        }

        return back()->with('status', 'Request declined.');
    }
}
