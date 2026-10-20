<?php

namespace App\Http\Controllers\Employees;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Employees\LifecycleTemplateRequest;
use App\Models\EmployeeLifecycleCase;
use App\Models\EmployeeLifecycleTemplate;
use App\Services\Employees\EmployeeLifecycleTemplateService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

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
