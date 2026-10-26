<?php

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Services\Chat\ChatSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Search across the messages (and attached file names) of the conversations the person may open. */
class ChatSearchController extends Controller
{
    public function __construct(private readonly ChatSearch $search) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Conversation::class);

        $data = $request->validate([
            'q' => ['required', 'string', 'min:'.ChatSearch::MIN_LENGTH, 'max:100'],
        ]);

        return response()->json(['data' => $this->search->search($request->user(), $data['q'])]);
    }
}
