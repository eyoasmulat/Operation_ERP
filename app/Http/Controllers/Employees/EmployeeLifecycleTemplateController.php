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
use Throwable;
use Yajra\DataTables\Facades\DataTables;

class EmployeeLifecycleTemplateController extends AccessController
{
    public function __construct(
        private readonly EmployeeLifecycleTemplateService $templates,
    ) {}

    public function index()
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

    /**
     * Server-side data for the templates list.
     */
    public function data(Request $request): JsonResponse
    {
        $type = in_array(
            $request->query('type'),
            [EmployeeLifecycleCase::ONBOARDING, EmployeeLifecycleCase::OFFBOARDING],
            true
        ) ? (string) $request->query('type') : '';

        $status = (string) $request->query('status');

        $templates = EmployeeLifecycleTemplate::query()
            ->with('steps')
            ->withCount(['cases', 'steps'])
            ->when($type !== '', fn ($q) => $q->where('type', $type))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('type')
            ->orderByDesc('is_active')
            ->orderByDesc('is_default')
            ->orderBy('name');

        $viewIcon = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>';

        $editIcon = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 4 4 4"/><path d="M4 20l4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11L4 20Z"/></svg>';

        $deactivateIcon = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18.36 6.64A9 9 0 0 1 20.77 15"/><path d="M6.16 6.16a9 9 0 1 0 12.68 12.68"/><path d="M12 2v4"/><path d="m2 2 20 20"/></svg>';

        $activateIcon = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2v10"/><path d="M18.4 6.6a9 9 0 1 1-12.77.04"/></svg>';

        return DataTables::eloquent($templates)
            ->filter(function ($query) use ($request): void {
                $search = $request->input('search.value') ?? $request->input('search');

                if ($search && is_string($search)) {
                    $like = '%' . Str::lower($search) . '%';

                    $query->where(fn ($w) => $w
                        ->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(code) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(description) LIKE ?', [$like]));
                }
            }, true)
            ->editColumn('name', fn (EmployeeLifecycleTemplate $t) =>
                '<div class="min-w-0">'
                . '<div class="font-semibold text-foreground">' . e($t->name) . '</div>'
                . '<div class="font-mono text-xs text-muted-foreground">' . e($t->code) . '</div>'
                . ($t->description
                    ? '<div class="mt-1 max-w-sm truncate text-xs text-muted-foreground">' . e($t->description) . '</div>'
                    : '')
                . '</div>'
            )
            ->addColumn('process', fn (EmployeeLifecycleTemplate $t) =>
                DataTableHtml::badge(
                    ucfirst($t->type),
                    $t->type === EmployeeLifecycleCase::ONBOARDING ? 'green' : 'amber'
                )
            )
            ->addColumn('steps_preview', function (EmployeeLifecycleTemplate $t): string {
                if ($t->steps->isEmpty()) {
                    return '<span class="text-xs text-muted-foreground">No steps</span>';
                }

                $chips = $t->steps->take(3)
                    ->map(fn ($step) =>
                        '<span class="inline-flex h-6 max-w-40 items-center truncate rounded-md bg-muted px-2 text-xs font-medium text-[#33466b]">'
                        . e($step->title)
                        . '</span>'
                    )
                    ->implode('');

                $more = $t->steps->count() - 3;

                return '<div class="flex flex-wrap items-center gap-1.5">'
                    . '<span class="mr-1 text-xs font-semibold text-foreground">' . $t->steps->count() . ' steps</span>'
                    . $chips
                    . ($more > 0
                        ? '<span class="text-xs text-muted-foreground">+' . $more . ' more</span>'
                        : '')
                    . '</div>';
            })
            ->editColumn('cases_count', fn (EmployeeLifecycleTemplate $t) =>
                '<span class="text-muted-foreground">'
                . (int) $t->cases_count
                . ($t->cases_count === 1 ? ' case' : ' cases')
                . '</span>'
            )
            ->addColumn('status', fn (EmployeeLifecycleTemplate $t) =>
                '<span class="inline-flex flex-wrap items-center gap-1.5">'
                . DataTableHtml::badge(
                    $t->is_active ? 'Active' : 'Inactive',
                    $t->is_active ? 'green' : 'slate'
                )
                . ($t->is_default ? DataTableHtml::badge('Default', 'amber') : '')
                . '</span>'
            )
            ->addColumn('actions', function (EmployeeLifecycleTemplate $t) use (
                $viewIcon,
                $editIcon,
                $deactivateIcon,
                $activateIcon
            ): string {
                $data = [
                    'id' => $t->id,
                    'name' => $t->name,
                    'is-active' => $t->is_active ? '1' : '0',
                ];

                $buttons = [
                    DataTableHtml::iconAction(
                        'lifecycle-template-view',
                        $viewIcon,
                        'View steps',
                        $data
                    ),
                    DataTableHtml::iconAction(
                        'lifecycle-template-edit',
                        $editIcon,
                        'Edit',
                        $data
                    ),
                ];

                if ($t->is_active) {
                    $buttons[] = DataTableHtml::iconAction(
                        'lifecycle-template-deactivate',
                        $deactivateIcon,
                        'Deactivate',
                        $data,
                        'danger'
                    );
                } else {
                    $buttons[] = DataTableHtml::iconAction(
                        'lifecycle-template-activate',
                        $activateIcon,
                        'Activate',
                        $data,
                        'success'
                    );
                }

                return DataTableHtml::actions($buttons);
            })
            ->filterColumn('name', function ($query, string $keyword): void {
                $like = '%' . Str::lower($keyword) . '%';

                $query->where(fn ($w) => $w
                    ->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(code) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$like]));
            })
            ->orderColumn('process', 'type $1')
            ->orderColumn('steps_preview', 'steps_count $1')
            ->orderColumn('status', 'is_active $1')
            ->rawColumns(['name', 'process', 'steps_preview', 'cases_count', 'status', 'actions'])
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

    public function update(
        LifecycleTemplateRequest $request,
        EmployeeLifecycleTemplate $lifecycleTemplate
    ): RedirectResponse {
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
