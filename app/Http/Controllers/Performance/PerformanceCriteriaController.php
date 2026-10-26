<?php

namespace App\Http\Controllers\Performance;

use App\Http\Controllers\Controller;
use App\Models\PerformanceCriterion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PerformanceCriteriaController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('performance/criteria', [
            'criteria' => PerformanceCriterion::query()->orderBy('sort_order')->orderBy('id')->get(['id', 'name', 'description', 'sort_order', 'is_active', 'applies_to_self']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        PerformanceCriterion::query()->create($this->validated($request) + ['sort_order' => (int) PerformanceCriterion::query()->max('sort_order') + 1]);

        return back()->with('status', 'Criterion added.');
    }

    public function update(Request $request, PerformanceCriterion $criterion): RedirectResponse
    {
        $criterion->update($this->validated($request));

        return back()->with('status', 'Criterion updated.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'applies_to_self' => ['sometimes', 'boolean'],
        ]);
    }
}
