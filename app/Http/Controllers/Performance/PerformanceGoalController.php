<?php

namespace App\Http\Controllers\Performance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Performance\PerformanceGoalRequest;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\PerformanceCycle;
use App\Models\PerformanceGoal;
use App\Models\User;
use App\Services\Performance\GoalService;
use App\Services\Performance\PerformanceGoalExportService;
use App\Services\Performance\ReviewPresenter;
use App\Support\DataTableHtml;
use App\Support\PerformanceHtml;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class PerformanceGoalController extends Controller
{
    public function __construct(
        private readonly GoalService $goals,
        private readonly ReviewPresenter $presenter,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $own = $actor->employeeProfile()->first();

        return Inertia::render('performance/goals', [
            'filters' => $request->only(['type', 'status', 'cycle_id', 'mine', 'q']),
            'options' => [
                'statuses' => PerformanceGoal::STATUSES,
                'cycles' => PerformanceCycle::query()->orderByDesc('period_end')->limit(50)->get(['id', 'name'])->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name])->all(),
                'employees' => EmployeeProfile::query()->accessibleBy($actor, 'performance.update')->orderBy('full_name')->limit(500)->get(['id', 'full_name', 'employee_number', 'user_id'])
                    ->reject(fn ($e) => (int) $e->user_id === (int) $actor->getKey())
                    ->map(fn ($e) => ['value' => (string) $e->id, 'label' => "{$e->full_name} ({$e->employee_number})"])->values()->all(),
                'units' => OrganizationalUnit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['value' => (string) $u->id, 'label' => $u->name])->all(),
                'parents' => PerformanceGoal::query()->where('goal_type', PerformanceGoal::TEAM)->whereNotNull('agreed_at')->whereNotIn('status', PerformanceGoal::FINISHED)->orderBy('title')->limit(200)->get(['id', 'title'])->map(fn ($g) => ['value' => (string) $g->id, 'label' => $g->title])->all(),
            ],
            'own_employee_id' => $own?->id,
            'can' => ['manage_employees' => $actor->can('performance.update'), 'team' => $actor->can('performance.update') || $actor->employeeProfile()->exists()],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $actor = $request->user();
        $ownId = $actor->employeeProfile()->value('id');
        $ownUnit = $actor->employeeProfile()->value('organizational_unit_id');
        $search = $request->input('search.value');

        if (! is_string($search) || $search === '') {
            $search = is_string($request->input('search')) ? $request->input('search') : ($request->query('q') ?? '');
        }

        $like = filled($search) && is_string($search) ? '%'.Str::lower(trim($search)).'%' : null;

        $query = PerformanceGoal::query()->with(['employee:id,full_name,employee_number,deleted_at', 'unit:id,name'])
            ->where(function (Builder $q) use ($actor, $ownId, $ownUnit): void {
                $q->whereHas('employee', fn (Builder $e) => $e->withTrashed()->accessibleBy($actor, 'performance.view'));

                if ($ownId !== null) {
                    $q->orWhere('employee_profile_id', $ownId);
                }

                if ($ownUnit !== null) {
                    $q->orWhere(fn (Builder $t) => $t->where('goal_type', PerformanceGoal::TEAM)->where('organizational_unit_id', $ownUnit));
                }

                if ($actor->can('performance.update')) {
                    $q->orWhere('goal_type', PerformanceGoal::TEAM);
                }
            })
            ->when(in_array($request->query('type'), PerformanceGoal::TYPES, true), fn (Builder $q) => $q->where('goal_type', $request->query('type')))
            ->when(in_array($request->query('status'), PerformanceGoal::STATUSES, true), fn (Builder $q) => $q->where('status', $request->query('status')))
            ->when($request->integer('cycle_id') > 0, fn (Builder $q) => $q->where('performance_cycle_id', $request->integer('cycle_id')))
            ->when($request->boolean('mine') && $ownId !== null, fn (Builder $q) => $q->where('employee_profile_id', $ownId))
            ->when($like !== null, fn (Builder $q) => $q->where(function (Builder $w) use ($like) {
                $w->whereRaw('LOWER(title) LIKE ?', [$like])
                    ->orWhereHas('employee', fn (Builder $e) => $e->withTrashed()->whereRaw('LOWER(full_name) LIKE ?', [$like]))
                    ->orWhereHas('unit', fn (Builder $u) => $u->whereRaw('LOWER(name) LIKE ?', [$like]));
            }))
            ->orderBy('deadline')->orderBy('id');

        return DataTables::eloquent($query)
            ->addColumn('goal', fn (PerformanceGoal $g) => '<button type="button" data-action="open" data-id="'.e((string) $g->id).'" class="block max-w-full text-left font-bold text-foreground hover:text-primary">'.e($g->title).'</button>'
                .($g->deadline !== null ? '<span class="block text-xs text-muted-foreground">Due '.PerformanceHtml::shortDate($g->deadline).'</span>' : ''))
            ->addColumn('type', fn (PerformanceGoal $g) => e($g->isTeam() ? 'Team' : 'Employee'))
            ->addColumn('owner', fn (PerformanceGoal $g) => e($g->isTeam() ? ($g->unit?->name ?? '—') : ($g->employee?->full_name ?? '—')))
            ->addColumn('target', fn (PerformanceGoal $g) => e($this->targetText($g)))
            ->addColumn('progress', fn (PerformanceGoal $g) => $g->isAgreed() ? PerformanceHtml::progress($g->progressPercent()) : PerformanceHtml::progress(0))
            ->addColumn('status', fn (PerformanceGoal $g) => DataTableHtml::badge(ucfirst(str_replace('_', ' ', $g->status)), match ($g->status) {
                PerformanceGoal::ACHIEVED, PerformanceGoal::AGREED => 'green',
                PerformanceGoal::MISSED => 'red',
                PerformanceGoal::PROPOSED, PerformanceGoal::PARTIALLY_ACHIEVED => 'amber',
                PerformanceGoal::IN_PROGRESS => 'indigo',
                default => 'slate',
            }))
            ->addColumn('weight', fn (PerformanceGoal $g) => $g->weight !== null ? e($g->weight.'%') : '—')
            ->addColumn('actions', fn (PerformanceGoal $g) => DataTableHtml::iconAction(
                'open',
                '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>',
                'View',
                ['id' => $g->id]
            ))
            ->filter(fn () => null)
            ->rawColumns(['goal', 'progress', 'status', 'actions'])
            ->only(['goal', 'type', 'owner', 'target', 'progress', 'status', 'weight', 'actions'])
            ->toJson();
    }

    /** Export goals to CSV or XLSX. */
    public function export(
        Request $request,
        PerformanceGoalExportService $exportService
    ): StreamedResponse {
        $actor = $request->user();
        abort_unless($actor->can('viewAny', PerformanceGoal::class), 403);

        $format = (string) $request->input('format', 'csv');
        $ownId = $actor->employeeProfile()->value('id');
        $ownUnit = $actor->employeeProfile()->value('organizational_unit_id');
        $search = $request->input('search.value');

        if (! is_string($search) || $search === '') {
            $search = is_string($request->input('search')) ? $request->input('search') : ($request->query('q') ?? '');
        }

        $like = filled($search) && is_string($search) ? '%'.Str::lower(trim($search)).'%' : null;

        $query = PerformanceGoal::query()->with(['employee:id,full_name,employee_number,deleted_at', 'unit:id,name'])
            ->where(function (Builder $q) use ($actor, $ownId, $ownUnit): void {
                $q->whereHas('employee', fn (Builder $e) => $e->withTrashed()->accessibleBy($actor, 'performance.view'));

                if ($ownId !== null) {
                    $q->orWhere('employee_profile_id', $ownId);
                }

                if ($ownUnit !== null) {
                    $q->orWhere(fn (Builder $t) => $t->where('goal_type', PerformanceGoal::TEAM)->where('organizational_unit_id', $ownUnit));
                }

                if ($actor->can('performance.update')) {
                    $q->orWhere('goal_type', PerformanceGoal::TEAM);
                }
            })
            ->when(in_array($request->query('type'), PerformanceGoal::TYPES, true), fn (Builder $q) => $q->where('goal_type', $request->query('type')))
            ->when(in_array($request->query('status'), PerformanceGoal::STATUSES, true), fn (Builder $q) => $q->where('status', $request->query('status')))
            ->when($request->integer('cycle_id') > 0, fn (Builder $q) => $q->where('performance_cycle_id', $request->integer('cycle_id')))
            ->when($request->boolean('mine') && $ownId !== null, fn (Builder $q) => $q->where('employee_profile_id', $ownId))
            ->when($like !== null, fn (Builder $q) => $q->where(function (Builder $w) use ($like) {
                $w->whereRaw('LOWER(title) LIKE ?', [$like])
                    ->orWhereHas('employee', fn (Builder $e) => $e->withTrashed()->whereRaw('LOWER(full_name) LIKE ?', [$like]))
                    ->orWhereHas('unit', fn (Builder $u) => $u->whereRaw('LOWER(name) LIKE ?', [$like]));
            }))
            ->orderBy('deadline')->orderBy('id');

        $filename = 'performance-goals-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'xlsx') {
            return $exportService->streamXlsx($query, $filename);
        }

        return $exportService->streamCsv($query, $filename);
    }

    /** "10 → 5 days", "100% released", "Done / not done": what the goal is measured against. */
    private function targetText(PerformanceGoal $g): string
    {
        if ($g->measure_type === 'boolean') {
            return 'Done / not done';
        }

        if ($g->measure_type === 'milestone') {
            return 'Milestones';
        }

        $number = fn ($value): string => $value === null || $value === '' ? '—' : (str_contains((string) $value, '.') ? rtrim(rtrim((string) $value, '0'), '.') : (string) $value);
        $unit = $g->unit ?? ($g->measure_type === 'percentage' ? '%' : '');
        $target = trim($number($g->target_value).' '.$unit);

        return $g->baseline !== null && $g->baseline !== '' ? $number($g->baseline).' → '.$target : $target;
    }

    /** A goal as JSON for the detail panel, including its progress history. */
    public function show(Request $request, PerformanceGoal $goal): JsonResponse
    {
        abort_unless($request->user()->can('view', $goal), 403);

        $actor = $request->user();

        return response()->json([
            ...$this->presenter->goalRows([$goal])[0],
            'can' => [
                'agree' => $actor->can('agree', $goal),
                'progress' => $actor->can('recordProgress', $goal),
                'finish' => $actor->can('finish', $goal),
                'propose' => $actor->can('propose', $goal),
                'delete' => $actor->can('delete', $goal),
            ],
            'updates' => $goal->updates()->with('author:id,name')->limit(50)->get()->map(fn ($u) => [
                'id' => $u->id,
                'value' => $u->value,
                'note' => $u->note,
                'by' => $u->author?->name,
                'at' => $u->created_at?->toIso8601String(),
            ])->all(),
        ]);
    }

    public function store(PerformanceGoalRequest $request): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validated();
        $employee = ($data['goal_type'] === PerformanceGoal::EMPLOYEE) ? EmployeeProfile::query()->findOrFail($data['employee_profile_id']) : null;

        abort_unless($actor->can('createFor', [PerformanceGoal::class, $employee, $data['organizational_unit_id'] ?? null]), 403);

        try {
            $goal = $this->goals->create([...$data, 'status' => PerformanceGoal::DRAFT], $actor);
            $this->goals->propose($goal, $actor, $employee?->user_id === null ? null : User::query()->find($employee->user_id));
        } catch (DomainException $e) {
            return back()->withErrors(['goal' => $e->getMessage()]);
        }

        return back()->with('status', 'Goal proposed. The other side needs to agree it before it counts.');
    }

    public function update(PerformanceGoalRequest $request, PerformanceGoal $goal): RedirectResponse
    {
        try {
            $this->goals->update($goal, $request->safe()->except(['goal_type', 'employee_profile_id', 'organizational_unit_id']), $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['goal' => $e->getMessage()]);
        }

        return back()->with('status', 'Goal updated.');
    }

    public function destroy(PerformanceGoal $goal): RedirectResponse
    {
        $goal->delete();

        return back()->with('status', 'Goal removed.');
    }

    public function propose(Request $request, PerformanceGoal $goal): RedirectResponse
    {
        return $this->run(fn () => $this->goals->propose($goal, $request->user()), 'Goal proposed.');
    }

    public function agree(Request $request, PerformanceGoal $goal): RedirectResponse
    {
        return $this->run(fn () => $this->goals->agree($goal, $request->user()), 'Goal agreed. It now counts in the review.');
    }

    public function progress(Request $request, PerformanceGoal $goal): RedirectResponse
    {
        $data = $request->validate(['value' => ['required', 'numeric'], 'note' => ['nullable', 'string', 'max:2000']]);

        return $this->run(fn () => $this->goals->recordProgress($goal, (float) $data['value'], $data['note'] ?? null, $request->user()), 'Progress recorded.');
    }

    public function finish(Request $request, PerformanceGoal $goal): RedirectResponse
    {
        $data = $request->validate(['outcome' => ['required', 'in:'.implode(',', PerformanceGoal::FINISHED)]]);

        return $this->run(fn () => $this->goals->finish($goal, $data['outcome'], $request->user()), 'Goal closed.');
    }

    private function run(\Closure $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (DomainException $e) {
            return back()->withErrors(['goal' => $e->getMessage()]);
        }

        return back()->with('status', $success);
    }
}
