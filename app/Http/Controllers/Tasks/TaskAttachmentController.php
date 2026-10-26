<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Access\AccessController;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Services\Audit\AuditAccessLogger;
use App\Services\Tasks\TaskService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class TaskAttachmentController extends AccessController
{
    public function __construct(private readonly TaskService $tasks) {}

    public function store(Request $request, Task $task): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'file' => ['required', 'file', 'max:'.(int) config('tasks.attachments.max_kb'), 'mimes:'.implode(',', (array) config('tasks.attachments.mimes'))],
        ]);

        try {
            $this->tasks->addAttachment($task, $request->file('file'), $data['title'], $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Attachment uploaded.');
    }

    public function download(Task $task, TaskAttachment $attachment): StreamedResponse
    {
        abort_if($attachment->trashed() || ! Storage::disk('local')->exists($attachment->path), 404);

        app(AuditAccessLogger::class)->downloaded('task.attachment_downloaded', $attachment, request()->user(), [
            'filename' => $attachment->original_name,
            'task_id' => $task->id,
        ]);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }

    public function destroy(Request $request, Task $task, TaskAttachment $attachment): RedirectResponse
    {
        try {
            $this->tasks->removeAttachment($task, $attachment, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Attachment removed. The file is retained.');
    }
}
