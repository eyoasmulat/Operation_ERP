<?php

namespace App\Http\Controllers\Timesheets;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\Timesheet;
use App\Services\Timesheets\TimesheetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class TimesheetController extends Controller
{
    public function __construct(
        private readonly TimesheetService $timesheets,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        Gate::authorize('viewAny', Timesheet::class);

        $myTimesheets = Timesheet::query()
            ->where('user_id', $actor->id)
            ->with(['decider:id,name', 'organizationalUnit:id,name'])
            ->orderByDesc('week_start_date')
            ->paginate(15, ['*'], 'my_page');

        $canApprove = $actor->can('timesheets.approve') || $actor->can('timesheets.view_all');
        $pendingApproval = null;

        if ($canApprove) {
            $query = Timesheet::query()
                ->where('status', Timesheet::STATUS_SUBMITTED)
                ->with(['user:id,name', 'organizationalUnit:id,name'])
                ->orderBy('submitted_at');

            if (! $actor->hasAnyRole(['Company Administrator', 'Super Admin']) && ! $actor->can('timesheets.view_all')) {
                $query->where('user_id', '!=', $actor->id);
            }

            $pendingApproval = $query->paginate(15, ['*'], 'pending_page');
        }

        return Inertia::render('timesheets/index', [
            'my_timesheets' => $myTimesheets,
            'pending_approval' => $pendingApproval,
            'can_approve' => $canApprove,
        ]);
    }

    public function current(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $dateParam = $request->query('date', now()->toDateString());
        $timesheet = $this->timesheets->getOrCreateForWeek($actor, (string) $dateParam);

        return redirect()->route('timesheets.show', $timesheet);
    }

    public function show(Request $request, Timesheet $timesheet): Response
    {
        $actor = $request->user();
        Gate::authorize('view', $timesheet);

        $timesheet->load([
            'user:id,name',
            'organizationalUnit:id,name',
            'decider:id,name',
            'entries.project:id,project_number,name',
            'entries.task:id,task_number,title',
        ]);

        $projects = Project::query()
            ->visibleTo($actor)
            ->whereNull('archived_at')
            ->whereNotIn('status', (array) config('projects.statuses.closed', []))
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'project_number', 'name'])
            ->map(fn (Project $p) => ['id' => $p->id, 'label' => "{$p->project_number} · {$p->name}"]);

        $tasks = Task::query()
            ->where('assignee_user_id', $timesheet->user_id)
            ->whereNotIn('status', (array) config('tasks.statuses.closed', []))
            ->orderBy('title')
            ->limit(100)
            ->get(['id', 'task_number', 'title', 'project_id'])
            ->map(fn (Task $t) => ['id' => $t->id, 'label' => "{$t->task_number} · {$t->title}", 'project_id' => $t->project_id]);

        // Generate week days from week_start_date
        $startDate = Carbon::parse($timesheet->week_start_date);
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $startDate->copy()->addDays($i);
            $days[] = [
                'date' => $day->toDateString(),
                'day_name' => $day->format('D'),
                'label' => $day->format('D, M j'),
                'is_today' => $day->isToday(),
            ];
        }

        // Previous and next week links
        $prevWeek = $startDate->copy()->subWeek()->toDateString();
        $nextWeek = $startDate->copy()->addWeek()->toDateString();

        return Inertia::render('timesheets/show', [
            'timesheet' => [
                'id' => $timesheet->id,
                'user' => $timesheet->user ? ['id' => $timesheet->user->id, 'name' => $timesheet->user->name] : null,
                'unit' => $timesheet->organizationalUnit?->name,
                'week_start_date' => $timesheet->week_start_date?->toDateString(),
                'week_end_date' => $timesheet->week_end_date?->toDateString(),
                'total_hours' => (float) $timesheet->total_hours,
                'status' => $timesheet->status,
                'submitted_at' => $timesheet->submitted_at?->toIso8601String(),
                'decided_at' => $timesheet->decided_at?->toIso8601String(),
                'decider' => $timesheet->decider?->name,
                'rejection_reason' => $timesheet->rejection_reason,
                'notes' => $timesheet->notes,
                'is_editable' => $timesheet->isEditable(),
            ],
            'entries' => $timesheet->entries->map(fn (TimeEntry $e) => [
                'id' => $e->id,
                'entry_date' => $e->entry_date?->toDateString(),
                'hours' => (float) $e->hours,
                'description' => $e->description,
                'is_billable' => (bool) $e->is_billable,
                'project' => $e->project ? ['id' => $e->project->id, 'label' => "{$e->project->project_number} · {$e->project->name}"] : null,
                'task' => $e->task ? ['id' => $e->task->id, 'label' => "{$e->task->task_number} · {$e->task->title}"] : null,
            ]),
            'days' => $days,
            'prev_week' => $prevWeek,
            'next_week' => $nextWeek,
            'projects' => $projects,
            'tasks' => $tasks,
            'can' => [
                'update' => Gate::allows('update', $timesheet),
                'submit' => Gate::allows('submit', $timesheet),
                'approve' => Gate::allows('approve', $timesheet),
            ],
        ]);
    }

    public function storeEntry(Request $request, Timesheet $timesheet): RedirectResponse
    {
        $actor = $request->user();
        Gate::authorize('update', $timesheet);

        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'hours' => ['required', 'numeric', 'min:0.25', 'max:24'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'task_id' => ['nullable', 'integer', 'exists:tasks,id'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_billable' => ['sometimes', 'boolean'],
        ]);

        try {
            $this->timesheets->logTime($timesheet->user, $data, $actor);
        } catch (Throwable $e) {
            return back()->withErrors(['hours' => $e->getMessage()]);
        }

        return back()->with('status', 'Time logged successfully.');
    }

    public function destroyEntry(Request $request, TimeEntry $entry): RedirectResponse
    {
        $actor = $request->user();
        Gate::authorize('update', $entry->timesheet);

        $this->timesheets->deleteTimeEntry($entry, $actor);

        return back()->with('status', 'Time entry removed.');
    }

    public function submit(Request $request, Timesheet $timesheet): RedirectResponse
    {
        $actor = $request->user();
        Gate::authorize('submit', $timesheet);

        try {
            $this->timesheets->submit($timesheet, $actor);
        } catch (Throwable $e) {
            return back()->withErrors(['submit' => $e->getMessage()]);
        }

        return back()->with('status', 'Timesheet submitted for manager approval.');
    }

    public function approve(Request $request, Timesheet $timesheet): RedirectResponse
    {
        $actor = $request->user();
        Gate::authorize('approve', $timesheet);

        try {
            $this->timesheets->approve($timesheet, $actor);
        } catch (Throwable $e) {
            return back()->withErrors(['approve' => $e->getMessage()]);
        }

        return back()->with('status', 'Timesheet approved.');
    }

    public function reject(Request $request, Timesheet $timesheet): RedirectResponse
    {
        $actor = $request->user();
        Gate::authorize('approve', $timesheet);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $this->timesheets->reject($timesheet, $data['reason'], $actor);
        } catch (Throwable $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        return back()->with('status', 'Timesheet rejected.');
    }
}
