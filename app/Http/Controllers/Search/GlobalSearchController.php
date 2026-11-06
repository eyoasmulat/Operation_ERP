<?php

namespace App\Http\Controllers\Search;

use App\Http\Controllers\Controller;
use App\Services\Search\GlobalSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Feeds the global ⌘K command palette with permission-scoped, cross-module results. */
class GlobalSearchController extends Controller
{
    public function __construct(private readonly GlobalSearch $search) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:'.GlobalSearch::MIN_LENGTH, 'max:100'],
        ]);

        return response()->json([
            'query' => $data['q'],
            'groups' => $this->search->search($request->user(), $data['q']),
        ]);
    }
}
