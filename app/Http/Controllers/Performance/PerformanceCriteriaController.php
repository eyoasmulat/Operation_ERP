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
            'criteria' => PerformanceCriterion::query()->orderBy('sort_order')->orderBy('id')->get(['id', 'name', 'description', 'sort_order', 'is_active', 'applies_to_self']),
            'rating_labels' => PerformanceReview::RATING_LABELS,
        ]);
    }

    /** The criteria as the Yajra table of the design. Switching on/off and the self-assessment flag are row actions. */
    public function data(Request $request): JsonResponse
    {
        $search = $request->input('search.value');
        if (! is_string($search) || $search === '') {
            $search = is_string($request->input('search')) ? $request->input('search') : '';
        }

        $query = PerformanceCriterion::query()
            ->when(filled($search) && is_string($search), fn ($q) => $q->where(fn ($w) => $w->whereRaw('LOWER(name) LIKE ?', ['%'.Str::lower(trim($search)).'%'])
                ->orWhereRaw('LOWER(description) LIKE ?', ['%'.Str::lower(trim($search)).'%'])))
            ->orderBy('sort_order')->orderBy('id');

        return DataTables::eloquent($query)
            ->addColumn('criterion', fn (PerformanceCriterion $c) => '<span class="font-bold text-foreground">'.e($c->name).'</span>')
            ->addColumn('details', fn (PerformanceCriterion $c) => e($c->description ?? '—'))
            ->addColumn('self', fn (PerformanceCriterion $c) => $c->applies_to_self ? 'Yes' : 'No')
            ->addColumn('state', fn (PerformanceCriterion $c) => DataTableHtml::badge($c->is_active ? 'Active' : 'Inactive', $c->is_active ? 'green' : 'slate'))
            ->addColumn('actions', fn (PerformanceCriterion $c) => DataTableHtml::dotted([
                DataTableHtml::action('criterion-edit', 'Edit', ['id' => $c->id, 'name' => $c->name, 'description' => $c->description ?? '', 'self' => $c->applies_to_self ? '1' : '0'], 'link'),
                DataTableHtml::action('criterion-self', $c->applies_to_self ? 'Leave out of self-assessment' : 'Add to self-assessment', ['id' => $c->id], 'link'),
                DataTableHtml::action('criterion-active', $c->is_active ? 'Switch off' : 'Switch on', ['id' => $c->id], 'link'),
            ]))
            ->filter(fn () => null)
            ->rawColumns(['criterion', 'state', 'actions'])
            ->only(['criterion', 'details', 'self', 'state', 'actions'])
            ->toJson();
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
