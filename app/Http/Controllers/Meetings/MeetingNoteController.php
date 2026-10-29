<?php

namespace App\Http\Controllers\Meetings;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Meetings\MeetingNoteRequest;
use App\Models\Meeting;
use App\Models\MeetingNote;
use App\Services\Meetings\MeetingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Throwable;

class MeetingNoteController extends AccessController
{
    public function __construct(private readonly MeetingService $meetings) {}

    public function store(MeetingNoteRequest $request, Meeting $meeting): RedirectResponse
    {
        Gate::authorize('createNote', $meeting);

        try {
            $this->meetings->addNote($meeting, $request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Note added.');
    }

    public function update(MeetingNoteRequest $request, Meeting $meeting, MeetingNote $meetingNote): RedirectResponse
    {
        abort_unless((int) $meetingNote->meeting_id === (int) $meeting->id, 404);
        Gate::authorize('update', $meetingNote);

        try {
            $this->meetings->updateNote($meetingNote, $request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Note saved.');
    }

    public function destroy(Request $request, Meeting $meeting, MeetingNote $meetingNote): RedirectResponse
    {
        abort_unless((int) $meetingNote->meeting_id === (int) $meeting->id, 404);
        Gate::authorize('delete', $meetingNote);

        try {
            $this->meetings->deleteNote($meetingNote, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Note removed.');
    }
}
