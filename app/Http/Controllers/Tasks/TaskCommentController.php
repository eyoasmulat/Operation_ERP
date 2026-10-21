<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Access\AccessController;
use App\Models\Task;
use App\Services\Tasks\TaskService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class TaskCommentController extends AccessController
{
    public function __construct(private readonly TaskService $tasks) {}

    public function store(Request $request, Task $task): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        try {
            $this->tasks->addComment($task, $data['body'], $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Comment added.');
    }
}
