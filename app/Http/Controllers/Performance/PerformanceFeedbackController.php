<?php

namespace App\Http\Controllers\Performance;

use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Models\PerformanceFeedback;
use App\Models\PerformanceFeedbackRequest;
use App\Models\PerformanceReview;
use App\Services\Audit\AuditAccessLogger;
use App\Services\Performance\FeedbackService;
use App\Support\DataTableHtml;
use App\Support\PerformanceHtml;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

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

        return Inertia::render('performance/feedback', [
            'requests' => PerformanceFeedbackRequest::query()->where('requested_from_user_id', $actor->getKey())->where('status', PerformanceFeedbackRequest::PENDING)
                ->with('employee:id,full_name')->get()->map(fn ($r) => ['id' => $r->id, 'employee' => $r->employee?->full_name, 'due_date' => $r->due_date?->toDateString()])->all(),
            'employees' => $actor->can('performance.feedback')
                ? EmployeeProfile::query()->where('employment_status', 'active')->where('user_id', '!=', $actor->getKey())->orderBy('full_name')->limit(500)->get(['id', 'full_name', 'employee_number'])
                    ->map(fn ($e) => ['value' => (string) $e->id, 'label' => "{$e->full_name} ({$e->employee_number})"])->all()
                : [],
            'can' => ['give' => $actor->can('performance.feedback')],
        ]);
    }

    /** Feedback the viewer may read, as a Yajra card list. */
    public function data(Request $request): JsonResponse
    {
        $actor = $request->user();
        $search = $request->input('search.value');
        if (! is_string($search) || $search === '') {
            $search = is_string($request->input('search')) ? $request->input('search') : '';
        }

        $query = $this->feedback->visibleTo(PerformanceFeedback::query(), $actor)
            ->with(['employee:id,full_name,employee_number,user_id', 'giver:id,name'])
            ->when($request->integer('employee') > 0, fn ($q) => $q->where('employee_profile_id', $request->integer('employee')))
            ->when(filled($search) && is_string($search), fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('employee', fn ($e) => $e->withTrashed()->whereRaw('LOWER(full_name) LIKE ?', ['%'.Str::lower(trim($search)).'%']))
                ->orWhereHas('giver', fn ($g) => $g->whereRaw('LOWER(name) LIKE ?', ['%'.Str::lower(trim($search)).'%']))))
            ->latest('id');

        return DataTables::eloquent($query)
            ->addColumn('feedback', function (PerformanceFeedback $f) use ($actor): string {
                $giver = $this->feedback->giverVisibleTo($f, $actor) ? ($f->giver?->name ?? 'A colleague') : 'A colleague';
                $kind = match ($f->kind) {
                    'praise' => ['Praise', 'green'],
                    'constructive' => ['Constructive', 'amber'],
                    default => [ucfirst($f->kind), 'slate'],
                };
                $visibility = match ($f->visibility) {
                    PerformanceFeedback::PRIVATE_TO_REVIEWER => 'Private to reviewer',
                    PerformanceFeedback::MANAGER_ONLY => 'Managers only',
                    default => 'Shared with employee',
                };
                $when = $f->created_at === null ? '' : ' · '.strip_tags(PerformanceHtml::shortDate($f->created_at));

                return '<div class="space-y-2">'
                    .'<div class="flex items-start justify-between gap-3"><span class="font-bold text-foreground">'.e($giver).'</span>'
                    .DataTableHtml::badge($kind[0], $kind[1]).'</div>'
                    .'<p class="whitespace-pre-wrap text-sm text-foreground">'.e($f->body).'</p>'
                    .'<p class="text-xs text-muted-foreground">About '.e($f->employee?->full_name ?? '—').' · '.e($visibility).e($when).'</p>'
                    .'</div>';
            })
            ->filter(fn () => null)
            ->rawColumns(['feedback'])
            ->only(['feedback'])
            ->toJson();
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
