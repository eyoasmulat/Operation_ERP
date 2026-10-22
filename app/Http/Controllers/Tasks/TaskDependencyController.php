<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Access\AccessController;
use App\Models\Task;
use App\Models\TaskDependency;
use App\Services\Tasks\TaskService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class TaskDependencyController extends AccessController
{
    public function __construct(private readonly TaskService $tasks) {}

    public function store(Request $request, Task $task): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validate(['depends_on_task_id' => ['required', 'integer']]);

        // A person may only link to a task they can see themselves.
        $other = Task::query()->visibleTo($actor)->whereKey($data['depends_on_task_id'])->first();

        if ($other === null) {
            throw ValidationException::withMessages(['depends_on_task_id' => 'Please choose a task from the list.']);
        }

        try {
            $this->tasks->addDependency($task, $other, $actor);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Dependency added.');
    }

    public function destroy(Request $request, Task $task, TaskDependency $dependency): RedirectResponse
    {
        try {
            $this->tasks->removeDependency($task, $dependency, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Dependency removed.');
    }
}
