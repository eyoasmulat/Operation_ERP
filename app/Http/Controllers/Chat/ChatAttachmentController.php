<?php

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\MessageAttachment;
use App\Services\Chat\ChatAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChatAttachmentController extends Controller
{
    /**
     * The only way to the bytes of a chat file. Access is checked on EVERY request, so a removed member,
     * a stranger or a deactivated account gets 403 even with the exact URL.
     *
     * The attachment is looked up through this conversation, so an id from another chat is a 404.
     * (The id is taken as a plain number, not route-bound, so a stranger cannot tell a real id from a missing one.)
     */
    public function download(Request $request, Conversation $conversation, int $attachment): StreamedResponse
    {
        $this->authorize('view', $conversation);

        $row = MessageAttachment::query()
            ->whereKey($attachment)
            // Only messages that still exist: a deleted message takes its files out of reach.
            ->whereHas('message', fn ($message) => $message->where('conversation_id', $conversation->getKey()))
            ->first();

        abort_if($row === null, 404);
        abort_unless(
            app(ChatAccess::class)->canSeeMessage($request->user(), $row->message),
            404,
        );

        $disk = Storage::disk($row->disk);

        abort_unless($disk->exists($row->path), 404);

        // Always a forced download with a neutral type: an uploaded HTML or SVG file can never run in this site's origin.
        return $disk->download($row->path, $row->original_name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
