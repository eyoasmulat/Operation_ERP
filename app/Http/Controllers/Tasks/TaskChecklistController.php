<?php

namespace App\Http\Controllers\Tasks;

use App\Authorization\AccessResolver;
use App\Http\Controllers\Access\AccessController;
use App\Models\Task;
use App\Models\TaskChecklistItem;
use App\Services\Tasks\TaskService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Throwable;

class TaskChecklistController extends AccessController
{
    public function __construct(private readonly TaskService $tasks) {}

    public function store(Request $request, Task $task): RedirectResponse
    {
        $actor = $request->user();
        $isOwnerOrLead = (int) $task->owner_user_id === (int) $actor->id
            || (int) $task->project?->lead_user_id === (int) $actor->id
            || (int) $task->project?->owner_user_id === (int) $actor->id
            || ($task->project_id === null && $actor->can('tasks.create'));

        $hasOverride = $actor->can('tasks.manage_settings')
            || app(AccessResolver::class)->reach($actor, 'tasks.update')->unrestricted;

        abort_unless($isOwnerOrLead || $hasOverride, 403, 'Only the task owner or project lead can add items to the checklist.');

        $data = $request->validate(['title' => ['required', 'string', 'max:255']]);

        try {
            $this->tasks->addChecklistItem($task, $data['title'], $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Checklist item added.');
    }

    public function toggle(Request $request, Task $task, TaskChecklistItem $checklistItem): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        abort_unless(
            (int) $task->assignee_user_id === $userId
            || $task->collaborators()->where('users.id', $userId)->exists()
            || Gate::forUser($request->user())->allows('update', $task),
            403
        );

        try {
            $this->tasks->setChecklistItemDone($task, $checklistItem, ! $checklistItem->is_done, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back();
    }

    public function destroy(Request $request, Task $task, TaskChecklistItem $checklistItem): RedirectResponse
    {
        Gate::authorize('update', $task);

        try {
            $this->tasks->removeChecklistItem($task, $checklistItem, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Checklist item removed.');
    }
}
