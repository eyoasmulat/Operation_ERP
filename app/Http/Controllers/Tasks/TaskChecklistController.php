<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Access\AccessController;
use App\Models\Task;
use App\Models\TaskChecklistItem;
use App\Services\Tasks\TaskService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class TaskChecklistController extends AccessController
{
    public function __construct(private readonly TaskService $tasks) {}

    public function store(Request $request, Task $task): RedirectResponse
    {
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
        try {
            $this->tasks->setChecklistItemDone($task, $checklistItem, ! $checklistItem->is_done, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back();
    }

    public function destroy(Request $request, Task $task, TaskChecklistItem $checklistItem): RedirectResponse
    {
        try {
            $this->tasks->removeChecklistItem($task, $checklistItem, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Checklist item removed.');
    }
}
