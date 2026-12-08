<?php

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ChatPageController extends Controller
{
    public function index(): Response
    {
        $this->authorize('viewAny', Conversation::class);

        return Inertia::render('chat/index');
    }

    /**
     * Find people to start a chat with. Only names are returned (no emails), and only people
     * who can use chat themselves, so deactivated accounts never show up.
     */
    public function people(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Conversation::class);

        $term = mb_strtolower(trim((string) $request->query('q', '')));

        if (mb_strlen($term) < 2) {
            return response()->json(['data' => []]);
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $people = User::query()
            ->where('id', '!=', $request->user()->id)
            ->whereRaw("LOWER(name) LIKE ? ESCAPE '\\\\'", [$like])
            ->orderBy('name')
            ->limit(200)
            ->get(['id', 'name'])
            ->filter(fn (User $user) => $user->can('chat.view'))
            ->take(10)
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])
            ->values();

        return response()->json(['data' => $people]);
    }
}
