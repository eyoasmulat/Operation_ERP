<?php

namespace App\Http\Controllers\Tasks;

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

        try {
            $change = $this->tasks->requestDeadlineChange($task, $data['to_date'], $data['reason'], $actor, Gate::forUser($actor)->allows('update', $task));
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', $change->status === TaskDeadlineChange::APPROVED ? 'Deadline changed and recorded.' : 'Deadline change requested.');
    }

    public function decide(Request $request, Task $task, TaskDeadlineChange $deadlineChange): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->tasks->decideDeadlineChange($task, $deadlineChange, $data['decision'] === 'approve', $data['note'] ?? null, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', $data['decision'] === 'approve' ? 'Deadline change approved.' : 'Deadline change rejected.');
    }
}
