<?php

namespace App\Http\Controllers\Meetings;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Meetings\MeetingActionItemRequest;
use App\Models\Meeting;
use App\Models\MeetingActionItem;
use App\Services\Meetings\MeetingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Throwable;

class MeetingActionItemController extends AccessController
{
    public function __construct(private readonly MeetingService $meetings) {}

    public function store(MeetingActionItemRequest $request, Meeting $meeting): RedirectResponse
    {
        Gate::authorize('manageActionItems', $meeting);

        try {
            $this->meetings->saveActionItem($meeting, null, $request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Action item added.');
    }

    public function update(MeetingActionItemRequest $request, Meeting $meeting, MeetingActionItem $actionItem): RedirectResponse
    {
        Gate::authorize('manageActionItems', $meeting);
        abort_unless((int) $actionItem->meeting_id === (int) $meeting->id, 404);

        try {
            $this->meetings->saveActionItem($meeting, $actionItem, $request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Action item saved.');
    }

    public function destroy(Request $request, Meeting $meeting, MeetingActionItem $actionItem): RedirectResponse
    {
        Gate::authorize('manageActionItems', $meeting);
        abort_unless((int) $actionItem->meeting_id === (int) $meeting->id, 404);

        try {
            $this->meetings->deleteActionItem($meeting, $actionItem, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Action item removed.');
    }

    public function promote(Request $request, Meeting $meeting, MeetingActionItem $actionItem): RedirectResponse
    {
        Gate::authorize('manageActionItems', $meeting);
        abort_unless($request->user()->can('tasks.create'), 403);
        abort_unless((int) $actionItem->meeting_id === (int) $meeting->id, 404);

        try {
            $task = $this->meetings->promoteActionItemToTask($meeting, $actionItem, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', "Task {$task->task_number} created from the action item.");
    }
}
