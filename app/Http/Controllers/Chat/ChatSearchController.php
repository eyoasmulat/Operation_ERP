<?php

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Services\Chat\ChatSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Search conversation titles, messages and attached file names the person may open. */
class ChatSearchController extends Controller
{
    public function __construct(private readonly ChatSearch $search) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Conversation::class);

        $data = $request->validate([
            'q' => ['required', 'string', 'min:'.ChatSearch::MIN_LENGTH, 'max:100'],
        ]);

        $result = $this->search->search($request->user(), $data['q']);

        // `data` stays the message hits for backward compatibility with older clients/tests.
        return response()->json([
            'conversations' => $result['conversations'],
            'data' => $result['messages'],
        ]);
    }
}
