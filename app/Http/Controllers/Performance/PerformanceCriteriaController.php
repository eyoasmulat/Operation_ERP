<?php

namespace App\Http\Controllers\Performance;

use App\Http\Controllers\Controller;
use App\Models\PerformanceCriterion;
use App\Models\PerformanceReview;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class PerformanceCriteriaController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('performance/criteria', [
            'criteria' => PerformanceCriterion::query()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['id', 'name', 'description', 'sort_order', 'is_active', 'applies_to_self']),
            'rating_labels' => PerformanceReview::RATING_LABELS,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $search = $request->input('search.value');

        if (! is_string($search) || $search === '') {
            $search = is_string($request->input('search'))
                ? $request->input('search')
                : '';
        }

        $query = PerformanceCriterion::query()
            ->when(
                filled($search) && is_string($search),
                fn ($q) => $q->where(fn ($w) => $w
                    ->whereRaw('LOWER(name) LIKE ?', ['%'.Str::lower(trim($search)).'%'])
                    ->orWhereRaw('LOWER(description) LIKE ?', ['%'.Str::lower(trim($search)).'%'])
                )
            )
            ->orderBy('sort_order')
            ->orderBy('id');

        return DataTables::eloquent($query)
            ->addColumn('criterion', fn (PerformanceCriterion $c) => '<span class="font-bold text-foreground">'.e($c->name).'</span>')
            ->addColumn('details', fn (PerformanceCriterion $c) => e($c->description ?? '—'))
            ->addColumn('self', fn (PerformanceCriterion $c) => $c->applies_to_self ? 'Yes' : 'No')
            ->addColumn('state', fn (PerformanceCriterion $c) => DataTableHtml::badge(
                $c->is_active ? 'Active' : 'Inactive',
                $c->is_active ? 'green' : 'slate'
            ))
            ->addColumn('actions', fn (PerformanceCriterion $c) => DataTableHtml::dotted([
                DataTableHtml::iconAction(
                    'criterion-edit',
                    '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 4 4 4"/><path d="M4 20l4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11L4 20Z"/></svg>',
                    'Edit',
                    [
                        'id' => $c->id,
                        'name' => $c->name,
                        'description' => $c->description ?? '',
                        'self' => $c->applies_to_self ? '1' : '0',
                    ],
                    'default'
                ),
                DataTableHtml::iconAction(
                    'criterion-self',
                    $c->applies_to_self
                        ? '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 3 18 18"/><path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/><path d="M9.9 5.2A10.8 10.8 0 0 1 12 5c5 0 9.3 3.1 10.5 7-.4 1.3-1.2 2.5-2.3 3.5"/><path d="M6.6 6.6C4.1 7.8 2.2 9.7 1.5 12c.5 1.7 1.7 3.2 3.3 4.3A12 12 0 0 0 12 19c1.4 0 2.7-.3 3.9-.8"/></svg>'
                        : '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>',
                    $c->applies_to_self ? 'Leave out of self-assessment' : 'Add to self-assessment',
                    ['id' => $c->id],
                    'default'
                ),
                DataTableHtml::iconAction(
                    'criterion-active',
                    $c->is_active
                        ? '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2v10"/><path d="M18.4 6.6a9 9 0 1 1-12.77.04"/></svg>'
                        : '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2v10"/><path d="M18.4 6.6a9 9 0 1 1-12.77.04"/></svg>',
                    $c->is_active ? 'Switch off' : 'Switch on',
                    ['id' => $c->id],
                    'default'
                ),
            ]))
            ->filter(fn () => null)
            ->rawColumns(['criterion', 'state', 'actions'])
            ->only(['criterion', 'details', 'self', 'state', 'actions'])
            ->toJson();
    }

    public function store(Request $request): RedirectResponse
    {
        PerformanceCriterion::query()->create(
            $this->validated($request) + [
                'sort_order' => (int) PerformanceCriterion::query()->max('sort_order') + 1,
            ]
        );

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
