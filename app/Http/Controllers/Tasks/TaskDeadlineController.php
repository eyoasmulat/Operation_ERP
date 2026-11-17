<?php

namespace App\Http\Controllers\Tasks;

use App\Authorization\AccessResolver;
use App\Http\Controllers\Access\AccessController;
use App\Models\Task;
use App\Models\TaskDeadlineChange;
use App\Services\Tasks\TaskService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Throwable;

class TaskDeadlineController extends AccessController
{
    public function __construct(private readonly TaskService $tasks) {}

    public function store(Request $request, Task $task): RedirectResponse
    {
        $data = $request->validate([
            'to_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $actor = $request->user();

        $hasOverride = $actor->can('tasks.manage_settings')
            || app(AccessResolver::class)->reach($actor, 'tasks.update')->unrestricted;

        $canAutoApprove = (int) $task->owner_user_id === (int) $actor->id
            || (int) $task->project?->lead_user_id === (int) $actor->id
            || (int) $task->project?->owner_user_id === (int) $actor->id
            || $hasOverride
            || (Gate::forUser($actor)->allows('update', $task) && (int) $task->assignee_user_id !== (int) $actor->id);

        try {
            $change = $this->tasks->requestDeadlineChange($task, $data['to_date'], $data['reason'], $actor, $canAutoApprove);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', $change->status === TaskDeadlineChange::APPROVED ? 'Deadline changed and recorded.' : 'Deadline change requested.');
    }

    public function decide(Request $request, Task $task, TaskDeadlineChange $deadlineChange): RedirectResponse
    {
        $actor = $request->user();

        if ((int) $deadlineChange->requested_by === (int) $actor->id
            && ! $actor->can('tasks.manage_settings')
            && ! app(AccessResolver::class)->reach($actor, 'tasks.update')->unrestricted) {
            abort(403, 'You cannot approve your own deadline change request.');
        }

        abort_unless(Gate::forUser($actor)->allows('update', $task), 403, 'You are not authorized to decide deadline changes on this task.');

        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->tasks->decideDeadlineChange($task, $deadlineChange, $data['decision'] === 'approve', $data['note'] ?? null, $actor);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', $data['decision'] === 'approve' ? 'Deadline change approved.' : 'Deadline change rejected.');
    }
}
