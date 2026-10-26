<?php

namespace App\Http\Controllers\Meetings;

use App\Http\Controllers\Access\AccessController;
use App\Models\Meeting;
use App\Models\MeetingAttachment;
use App\Services\Audit\AuditAccessLogger;
use App\Services\Meetings\MeetingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class MeetingAttachmentController extends AccessController
{
    public function __construct(private readonly MeetingService $meetings) {}

    public function store(Request $request, Meeting $meeting): RedirectResponse
    {
        Gate::authorize('manageAttachments', $meeting);

        $maxKb = (int) config('meetings.attachments.max_kb', 5120);
        $mimes = implode(',', (array) config('meetings.attachments.mimes', []));

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'file' => ['required', 'file', "max:{$maxKb}", "mimes:{$mimes}"],
        ]);

        try {
            $this->meetings->addAttachment($meeting, $data['file'], $data['title'], $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Attachment uploaded.');
    }

    public function download(Meeting $meeting, MeetingAttachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $meeting);
        abort_unless((int) $attachment->meeting_id === (int) $meeting->id, 404);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        app(AuditAccessLogger::class)->downloaded('meeting.attachment_downloaded', $attachment, request()->user(), [
            'filename' => $attachment->original_name,
            'meeting_id' => $meeting->id,
        ]);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }

    public function destroy(Request $request, Meeting $meeting, MeetingAttachment $attachment): RedirectResponse
    {
        Gate::authorize('manageAttachments', $meeting);
        abort_unless((int) $attachment->meeting_id === (int) $meeting->id, 404);

        try {
            $this->meetings->removeAttachment($meeting, $attachment, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Attachment removed.');
    }
}
