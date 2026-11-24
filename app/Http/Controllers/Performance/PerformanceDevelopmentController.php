<?php

namespace App\Http\Controllers\Performance;

use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Models\PerformanceCycle;
use App\Models\PerformanceDevelopmentItem;
use App\Models\PerformanceDevelopmentPlan;
use App\Models\PerformanceTrainingRecommendation;
use App\Models\User;
use App\Services\Performance\DevelopmentService;
use App\Support\DataTableHtml;
use App\Support\PerformanceHtml;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class PerformanceDevelopmentController extends Controller
{
    public function __construct(private readonly DevelopmentService $development) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $ownId = $actor->employeeProfile()->value('id');

        return Inertia::render('performance/development', [
            'own_employee_id' => $ownId,
            'employees' => EmployeeProfile::query()->accessibleBy($actor, 'performance.update')->when($ownId !== null, fn (Builder $q) => $q->where('employee_profiles.id', '!=', $ownId))
                ->orderBy('full_name')->limit(500)->get(['id', 'full_name', 'employee_number'])->map(fn ($e) => ['value' => (string) $e->id, 'label' => "{$e->full_name} ({$e->employee_number})"])->all(),
            'cycles' => PerformanceCycle::query()->orderByDesc('period_end')->limit(30)->get(['id', 'name'])->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name])->all(),
            'options' => ['item_types' => PerformanceDevelopmentItem::TYPES, 'item_statuses' => PerformanceDevelopmentItem::STATUSES, 'priorities' => PerformanceTrainingRecommendation::PRIORITIES],
        ]);
    }

    /** Development plans the viewer may see, as a Yajra card list. */
    public function plansData(Request $request): JsonResponse
    {
        $actor = $request->user();
        $search = $request->input('search.value');
        if (! is_string($search) || $search === '') {
            $search = is_string($request->input('search')) ? $request->input('search') : '';
        }

        $query = $this->planQuery($actor)
            ->with(['employee:id,full_name,employee_number,user_id'])
            ->when($request->integer('employee') > 0, fn (Builder $q) => $q->where('employee_profile_id', $request->integer('employee')))
            ->when(filled($search) && is_string($search), fn ($q) => $q->where(fn ($w) => $w->whereRaw('LOWER(title) LIKE ?', ['%'.Str::lower(trim($search)).'%'])
                ->orWhereRaw('LOWER(summary) LIKE ?', ['%'.Str::lower(trim($search)).'%'])
                ->orWhereHas('employee', fn ($e) => $e->withTrashed()->whereRaw('LOWER(full_name) LIKE ?', ['%'.Str::lower(trim($search)).'%']))))
            ->latest('id');

        return DataTables::eloquent($query)
            ->addColumn('plan', function (PerformanceDevelopmentPlan $p) use ($actor): string {
                $own = (int) $p->employee?->user_id === (int) $actor->getKey();
                $tone = match ($p->status) {
                    'agreed' => 'green',
                    'draft' => 'amber',
                    default => 'slate',
                };
                $waiting = $p->status === 'draft' && (int) $p->created_by === (int) $actor->getKey()
                    ? '<span class="text-muted-foreground"> · Waiting for the other side to agree.</span>'
                    : '';

                $actions = DataTableHtml::iconAction(
                    'open-plan',
                    '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>',
                    'Open',
                    [
                        'id' => $p->id,
                        'title' => $p->title,
                        'status' => $p->status,
                        'summary' => $p->summary ?? '',
                        'employee-name' => $p->employee?->full_name ?? '',
                        'own' => $own ? '1' : '0',
                        'created-by-me' => (int) $p->created_by === (int) $actor->getKey() ? '1' : '0',
                        'can-update' => $actor->can('update', $p) ? '1' : '0',
                        'can-agree' => $actor->can('agree', $p) ? '1' : '0',
                    ]
                );

                if ($actor->can('agree', $p)) {
                    $actions .= DataTableHtml::post(route('performance.development.plans.agree', $p), 'Agree', 'success');
                }

                return '<div class="flex flex-wrap items-start justify-between gap-3"><div class="min-w-0">'
                    .'<span class="block font-bold text-foreground">'.e($p->title).'</span>'
                    .'<span class="mt-1 flex flex-wrap items-center gap-2 text-sm text-muted-foreground">'
                    .DataTableHtml::badge(ucfirst(str_replace('_', ' ', $p->status)), $tone)
                    .'<span>'.e($own ? 'You' : ($p->employee?->full_name ?? '—')).'</span>'.$waiting.'</span>'
                    .($p->summary ? '<p class="mt-2 text-sm whitespace-pre-wrap text-foreground">'.e(Str::limit($p->summary, 180)).'</p>' : '')
                    .'</div><div class="flex shrink-0 items-center gap-2">'.$actions.'</div></div>';
            })
            ->filter(fn () => null)
            ->rawColumns(['plan'])
            ->only(['plan'])
            ->toJson();
    }

    /** @return Builder<PerformanceDevelopmentPlan> */
    private function planQuery(User $actor): Builder
    {
        $ownId = $actor->employeeProfile()->value('id');

        return PerformanceDevelopmentPlan::query()->where(function (Builder $q) use ($actor, $ownId): void {
            $q->whereHas('employee', fn (Builder $e) => $e->withTrashed()->accessibleBy($actor, 'performance.view')->when($ownId !== null, fn (Builder $x) => $x->where('employee_profiles.id', '!=', $ownId)));

            if ($ownId !== null) {
                $q->orWhere('employee_profile_id', $ownId);
            }
        });
    }

    /** The actions of one plan as the Yajra table of the design (area, action, type, target, status). */
    public function itemsData(Request $request, PerformanceDevelopmentPlan $plan): JsonResponse
    {
        $canUpdate = $request->user()->can('update', $plan);
        $search = $request->input('search.value');
        if (! is_string($search) || $search === '') {
            $search = is_string($request->input('search')) ? $request->input('search') : '';
        }

        $query = $plan->items()->getQuery()
            ->when(filled($search) && is_string($search), fn ($q) => $q->where(fn ($w) => $w->whereRaw('LOWER(area) LIKE ?', ['%'.Str::lower(trim($search)).'%'])
                ->orWhereRaw('LOWER(action) LIKE ?', ['%'.Str::lower(trim($search)).'%'])));

        return DataTables::eloquent($query)
            ->addColumn('area', fn (PerformanceDevelopmentItem $i) => '<span class="block font-medium text-foreground">'.e($i->area).'</span>')
            ->addColumn('step', fn (PerformanceDevelopmentItem $i) => e($i->action))
            ->addColumn('type', fn (PerformanceDevelopmentItem $i) => e(ucfirst(str_replace('_', ' ', $i->item_type))))
            ->addColumn('target', fn (PerformanceDevelopmentItem $i) => $i->target_date === null ? '—' : PerformanceHtml::shortDate($i->target_date))
            ->addColumn('state', fn (PerformanceDevelopmentItem $i) => DataTableHtml::badge(match ($i->status) {
                'planned' => 'Not started', 'in_progress' => 'In progress', 'done' => 'Done', default => ucfirst(str_replace('_', ' ', $i->status)),
            }, match ($i->status) {
                'in_progress' => 'indigo', 'done' => 'green', default => 'slate',
            }))
            ->addColumn('actions', fn (PerformanceDevelopmentItem $i) => $canUpdate ? DataTableHtml::dotted([
                DataTableHtml::action('item-edit', 'Edit', [
                    'plan' => $plan->id, 'id' => $i->id, 'area' => $i->area, 'text' => $i->action, 'kind' => $i->item_type,
                    'target' => $i->target_date?->toDateString() ?? '', 'status' => $i->status,
                ], 'link'),
                DataTableHtml::action('item-remove', 'Remove', ['plan' => $plan->id, 'id' => $i->id], 'danger'),
            ]) : '')
            ->filter(fn () => null)
            ->rawColumns(['area', 'state', 'actions'])
            ->only(['area', 'step', 'type', 'target', 'state', 'actions'])
            ->toJson();
    }

    /** Training recommendations the viewer may see, as a Yajra list of cards (Accept / Decline / Mark completed per row). */
    public function recommendationsData(Request $request): JsonResponse
    {
        $actor = $request->user();
        $search = $request->input('search.value');
        if (! is_string($search) || $search === '') {
            $search = is_string($request->input('search')) ? $request->input('search') : '';
        }

        $query = $this->recommendationQuery($actor)->with('employee:id,full_name,user_id')
            ->when(filled($search) && is_string($search), fn ($q) => $q->where(fn ($w) => $w->whereRaw('LOWER(title) LIKE ?', ['%'.Str::lower(trim($search)).'%'])
                ->orWhereRaw('LOWER(provider) LIKE ?', ['%'.Str::lower(trim($search)).'%'])
                ->orWhereHas('employee', fn ($e) => $e->withTrashed()->whereRaw('LOWER(full_name) LIKE ?', ['%'.Str::lower(trim($search)).'%']))))
            ->latest('id');

        return DataTables::eloquent($query)
            ->addColumn('recommendation', function (PerformanceTrainingRecommendation $r) use ($actor): string {
                $mine = (int) $r->employee?->user_id === (int) $actor->getKey();
                $meta = array_filter([$r->provider ? 'Provider: '.$r->provider : null, $mine ? null : 'For '.$r->employee?->full_name]);
                $buttons = '';

                if ($mine && $r->status === 'recommended') {
                    $buttons = DataTableHtml::action('rec-accept', 'Accept', ['id' => $r->id], 'success').DataTableHtml::action('rec-decline', 'Decline', ['id' => $r->id]);
                } elseif ($mine && $r->status === 'accepted') {
                    $buttons = DataTableHtml::action('rec-complete', 'Mark completed', ['id' => $r->id], 'success');
                }

                $state = $r->status === 'recommended' ? '' : DataTableHtml::badge(ucfirst($r->status), match ($r->status) {
                    'accepted' => 'indigo', 'completed' => 'green', default => 'slate',
                });

                return '<div class="flex flex-wrap items-start justify-between gap-3"><div class="min-w-0">'
                    .'<span class="block font-bold text-foreground">'.e($r->title).'</span>'
                    .($meta === [] ? '' : '<span class="block text-xs text-muted-foreground">'.e(implode(' · ', $meta)).'</span>')
                    .($r->rationale ? '<span class="mt-1 block text-xs text-muted-foreground">'.e($r->rationale).'</span>' : '')
                    .'</div><div class="flex shrink-0 flex-col items-end gap-2"><div class="flex items-center gap-2">'
                    .DataTableHtml::badge(ucfirst($r->priority), match ($r->priority) {
                        'high' => 'red', 'medium' => 'amber', default => 'slate'
                    })
                    .$state.'</div>'.($buttons === '' ? '' : '<div class="flex items-center gap-1">'.$buttons.'</div>').'</div></div>';
            })
            ->filter(fn () => null)
            ->rawColumns(['recommendation'])
            ->only(['recommendation'])
            ->toJson();
    }

    /** Recommendations for the people the viewer may see, plus the viewer's own. */
    private function recommendationQuery(User $actor): Builder
    {
        $ownId = $actor->employeeProfile()->value('id');

        return PerformanceTrainingRecommendation::query()->where(function (Builder $q) use ($actor, $ownId): void {
            $q->whereHas('employee', fn (Builder $e) => $e->withTrashed()->accessibleBy($actor, 'performance.view')->when($ownId !== null, fn (Builder $x) => $x->where('employee_profiles.id', '!=', $ownId)));

            if ($ownId !== null) {
                $q->orWhere('employee_profile_id', $ownId);
            }
        });
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validate([
            'employee_profile_id' => ['required', 'integer', 'exists:employee_profiles,id'],
            'performance_cycle_id' => ['nullable', 'integer', 'exists:performance_cycles,id'],
            'title' => ['required', 'string', 'max:150'],
            'summary' => ['nullable', 'string', 'max:5000'],
        ]);

        $employee = EmployeeProfile::query()->findOrFail($data['employee_profile_id']);
        $own = (int) $employee->user_id === (int) $actor->getKey();
        abort_unless($own || $actor->can('performance.update', $employee), 403);

        if (isset($data['performance_cycle_id']) && PerformanceDevelopmentPlan::query()->where('employee_profile_id', $employee->getKey())->where('performance_cycle_id', $data['performance_cycle_id'])->exists()) {
            return back()->withErrors(['plan' => 'There is already a development plan for this person in this cycle.']);
        }

        $this->development->savePlan(null, $employee, $data, $actor);

        return back()->with('status', 'Development plan created. The other side needs to agree it.');
    }

    public function updatePlan(Request $request, PerformanceDevelopmentPlan $plan): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:150'],
            'summary' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(['in_progress', 'completed', 'cancelled'])],
        ]);

        return $this->run(fn () => $this->development->savePlan($plan, $plan->employee, $data, $request->user()), 'Plan updated.');
    }

    public function agreePlan(Request $request, PerformanceDevelopmentPlan $plan): RedirectResponse
    {
        return $this->run(fn () => $this->development->agree($plan, $request->user()), 'Plan agreed.');
    }

    public function storeItem(Request $request, PerformanceDevelopmentPlan $plan): RedirectResponse
    {
        return $this->run(fn () => $this->development->saveItem($plan, null, $this->itemData($request)), 'Action added.');
    }

    public function updateItem(Request $request, PerformanceDevelopmentPlan $plan, PerformanceDevelopmentItem $item): RedirectResponse
    {
        return $this->run(fn () => $this->development->saveItem($plan, $item, $this->itemData($request, false)), 'Action updated.');
    }

    public function destroyItem(PerformanceDevelopmentPlan $plan, PerformanceDevelopmentItem $item): RedirectResponse
    {
        $item->delete();

        return back()->with('status', 'Action removed.');
    }

    /** A manager recommends training for one of their people. */
    public function recommend(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'employee_profile_id' => ['required', 'integer', 'exists:employee_profiles,id'],
            'performance_review_id' => ['nullable', 'integer', 'exists:performance_reviews,id'],
            'performance_development_item_id' => ['nullable', 'integer', 'exists:performance_development_items,id'],
            'title' => ['required', 'string', 'max:150'],
            'provider' => ['nullable', 'string', 'max:150'],
            'rationale' => ['nullable', 'string', 'max:3000'],
            'priority' => ['required', Rule::in(PerformanceTrainingRecommendation::PRIORITIES)],
        ]);

        $employee = EmployeeProfile::query()->findOrFail($data['employee_profile_id']);
        abort_unless($request->user()->can('recommend', [PerformanceDevelopmentPlan::class, $employee]), 403);

        $this->development->recommend($employee, $data, $request->user());

        return back()->with('status', 'Training recommended.');
    }

    public function respondRecommendation(Request $request, PerformanceTrainingRecommendation $recommendation): RedirectResponse
    {
        abort_unless($request->user()->can('respondToRecommendation', [PerformanceDevelopmentPlan::class, $recommendation]), 403);
        $data = $request->validate(['accept' => ['required', 'boolean']]);

        return $this->run(fn () => $this->development->respond($recommendation, (bool) $data['accept']), $data['accept'] ? 'Recommendation accepted.' : 'Recommendation declined.');
    }

    public function completeRecommendation(Request $request, PerformanceTrainingRecommendation $recommendation): RedirectResponse
    {
        abort_unless($request->user()->can('respondToRecommendation', [PerformanceDevelopmentPlan::class, $recommendation]), 403);
        $data = $request->validate(['completed_on' => ['required', 'date', 'before_or_equal:today']]);

        return $this->run(fn () => $this->development->complete($recommendation, $data['completed_on'], $request->user()), 'Training completed and added to your training record.');
    }

    /** @return array<string, mixed> */
    private function itemData(Request $request, bool $required = true): array
    {
        $presence = $required ? 'required' : 'sometimes';

        return $request->validate([
            'area' => [$presence, 'string', 'max:150'],
            'action' => [$presence, 'string', 'max:255'],
            'item_type' => [$presence, Rule::in(PerformanceDevelopmentItem::TYPES)],
            'target_date' => ['nullable', 'date'],
            'status' => ['sometimes', Rule::in(PerformanceDevelopmentItem::STATUSES)],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);
    }

    private function run(\Closure $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (DomainException $e) {
            return back()->withErrors(['plan' => $e->getMessage()]);
        }

        return back()->with('status', $success);
    }
}
