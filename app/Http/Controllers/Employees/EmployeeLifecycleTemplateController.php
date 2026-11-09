<?php

namespace App\Http\Controllers\Employees;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Employees\LifecycleTemplateRequest;
use App\Models\EmployeeLifecycleCase;
use App\Models\EmployeeLifecycleTemplate;
use App\Services\Employees\EmployeeLifecycleTemplateService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;
use Yajra\DataTables\Facades\DataTables;

class EmployeeLifecycleTemplateController extends AccessController
{
    public function __construct(
        private readonly EmployeeLifecycleTemplateService $templates,
    ) {}

    public function index(): Response
    {
        $rows = EmployeeLifecycleTemplate::query()
            ->with(['steps'])
            ->withCount('cases')
            ->orderBy('type')
            ->orderByDesc('is_active')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get()
            ->map(fn (EmployeeLifecycleTemplate $t) => [
                'id' => $t->id,
                'type' => $t->type,
                'name' => $t->name,
                'code' => $t->code,
                'description' => $t->description,
                'is_active' => $t->is_active,
                'is_default' => $t->is_default,
                'cases_count' => $t->cases_count,
                'steps' => $t->steps->map(fn ($s) => [
                    'title' => $s->title,
                    'is_required' => $s->is_required,
                ])->all(),
            ])->all();

        return Inertia::render('employees/lifecycle-templates/index', [
            'templates' => $rows,
            'types' => [
                ['value' => EmployeeLifecycleCase::ONBOARDING, 'label' => 'Onboarding'],
                ['value' => EmployeeLifecycleCase::OFFBOARDING, 'label' => 'Offboarding'],
            ],
        ]);
    }

    /** Server-side data for the templates list (Yajra DataTables): search, sort, paging and the filters below. */
    public function data(Request $request): JsonResponse
    {
        $type = in_array($request->query('type'), [EmployeeLifecycleCase::ONBOARDING, EmployeeLifecycleCase::OFFBOARDING], true) ? (string) $request->query('type') : '';
        $status = (string) $request->query('status');

        $templates = EmployeeLifecycleTemplate::query()
            ->with('steps')
            ->withCount(['cases', 'steps'])
            ->when($type !== '', fn ($q) => $q->where('type', $type))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            // Default order until the user clicks a column header.
            ->orderBy('type')
            ->orderByDesc('is_active')
            ->orderByDesc('is_default')
            ->orderBy('name');

        return DataTables::eloquent($templates)
            ->filter(function ($query) use ($request): void {
                $search = $request->input('search.value') ?? $request->input('search');
                if ($search && is_string($search)) {
                    $like = '%'.Str::lower($search).'%';
                    $query->where(fn ($w) => $w->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(code) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(description) LIKE ?', [$like]));
                }
            }, true)
            ->editColumn('name', fn (EmployeeLifecycleTemplate $t) => '<div class="min-w-0"><div class="font-semibold text-foreground">'.e($t->name).'</div>'
                .'<div class="font-mono text-xs text-muted-foreground">'.e($t->code).'</div>'
                .($t->description ? '<div class="mt-1 max-w-sm truncate text-xs text-muted-foreground">'.e($t->description).'</div>' : '').'</div>')
            ->addColumn('process', fn (EmployeeLifecycleTemplate $t) => DataTableHtml::badge(ucfirst($t->type), $t->type === EmployeeLifecycleCase::ONBOARDING ? 'green' : 'amber'))
            ->addColumn('steps_preview', function (EmployeeLifecycleTemplate $t): string {
                if ($t->steps->isEmpty()) {
                    return '<span class="text-xs text-muted-foreground">No steps</span>';
                }

                $chips = $t->steps->take(3)->map(fn ($step) => '<span class="inline-flex h-6 max-w-40 items-center truncate rounded-md bg-muted px-2 text-xs font-medium text-[#33466b]">'.e($step->title).'</span>')->implode('');
                $more = $t->steps->count() - 3;

                return '<div class="flex flex-wrap items-center gap-1.5"><span class="mr-1 text-xs font-semibold text-foreground">'.$t->steps->count().' steps</span>'
                    .$chips.($more > 0 ? '<span class="text-xs text-muted-foreground">+'.$more.' more</span>' : '').'</div>';
            })
            ->editColumn('cases_count', fn (EmployeeLifecycleTemplate $t) => '<span class="text-muted-foreground">'.(int) $t->cases_count.($t->cases_count === 1 ? ' case' : ' cases').'</span>')
            ->addColumn('status', fn (EmployeeLifecycleTemplate $t) => '<span class="inline-flex flex-wrap items-center gap-1.5">'
                .DataTableHtml::badge($t->is_active ? 'Active' : 'Inactive', $t->is_active ? 'green' : 'slate')
                .($t->is_default ? DataTableHtml::badge('Default', 'amber') : '').'</span>')
            ->addColumn('actions', fn (EmployeeLifecycleTemplate $t) => DataTableHtml::rowMenu([
                'id' => $t->id,
                'name' => $t->name,
                'is-active' => $t->is_active ? '1' : '0',
            ]))
            // The name column shows name + code + description, so search all three (case-insensitive on any database).
            ->filterColumn('name', function ($query, string $keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $query->where(fn ($w) => $w->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(code) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$like]));
            })
            ->orderColumn('process', 'type $1')
            ->orderColumn('steps_preview', 'steps_count $1')
            ->orderColumn('status', 'is_active $1')
            ->rawColumns(['name', 'process', 'steps_preview', 'cases_count', 'status', 'actions']) // only these are HTML
            ->only(['name', 'process', 'steps_preview', 'cases_count', 'status', 'actions'])
            ->toJson();
    }

    public function store(LifecycleTemplateRequest $request): RedirectResponse
    {
        try {
            $template = $this->templates->create($request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()
            ->route('employees.lifecycle-templates.index')
            ->with('status', "Template {$template->name} created.");
    }

    public function update(LifecycleTemplateRequest $request, EmployeeLifecycleTemplate $lifecycleTemplate): RedirectResponse
    {
        try {
            $this->templates->update($lifecycleTemplate, $request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()
            ->route('employees.lifecycle-templates.index')
            ->with('status', "Template {$lifecycleTemplate->name} saved. Open cases keep the steps they already have.");
    }

    public function activate(EmployeeLifecycleTemplate $lifecycleTemplate): RedirectResponse
    {
        $this->templates->activate($lifecycleTemplate);

        return redirect()
            ->route('employees.lifecycle-templates.index')
            ->with('status', "{$lifecycleTemplate->name} is available when starting a process.");
    }

    public function deactivate(EmployeeLifecycleTemplate $lifecycleTemplate): RedirectResponse
    {
        try {
            $this->templates->deactivate($lifecycleTemplate);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()
            ->route('employees.lifecycle-templates.index')
            ->with('status', "{$lifecycleTemplate->name} can no longer be selected. Existing cases are unchanged.");
    }
}
