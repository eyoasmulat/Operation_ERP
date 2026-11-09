<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmSchool;
use App\Models\CrmSchoolChecklistTemplate;
use App\Models\CrmSchoolStage;
use App\Models\Lookup;
use App\Services\Crm\SchoolOnboardingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SchoolChecklistTemplateController extends Controller
{
    public function __construct(
        private readonly SchoolOnboardingService $service,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CrmSchool::class);

        $stages = $this->service->ensureStageAndChecklistTemplates(true);
        $documents = $this->service->ensureSchoolDocumentCategories(true);

        return Inertia::render('crm/schools/checklist-templates', [
            'stages' => $stages->map(fn (CrmSchoolStage $stage): array => [
                'id' => $stage->id,
                'code' => $stage->code,
                'key' => $stage->code,
                'name' => $stage->name,
                'label' => $stage->name,
                'default_due_days' => $stage->default_due_days,
                'position' => $stage->position,
                'is_active' => (bool) $stage->is_active,
                'templates' => $stage->templates->map(fn (CrmSchoolChecklistTemplate $t): array => [
                    'id' => $t->id,
                    'stage_id' => $t->stage_id,
                    'group_name' => $t->group_name,
                    'title' => $t->title,
                    'description' => null,
                    'default_due_days' => $t->default_due_days,
                    'default_remind_days' => $t->default_remind_days,
                    'position' => $t->position,
                    'is_active' => (bool) $t->is_active,
                ])->all(),
            ])->all(),
            'documentCategories' => $documents->map(fn (Lookup $d): array => [
                'id' => $d->id,
                'code' => $d->code,
                'name' => $d->name,
                'position' => $d->position,
                'is_active' => (bool) $d->is_active,
            ])->all(),
            'documentRequirements' => $documents->map(fn (Lookup $d): array => [
                'id' => $d->id,
                'code' => $d->code,
                'name' => $d->name,
                'position' => $d->position,
                'is_active' => (bool) $d->is_active,
            ])->all(),
            'can' => ['manage' => $this->canManage($request)],
            'canManage' => $this->canManage($request),
        ]);
    }

    public function stageCategories(Request $request): Response
    {
        $this->authorize('viewAny', CrmSchool::class);

        $stages = $this->service->ensureStageAndChecklistTemplates(true);

        $totalStages = $stages->count();
        $activeStages = $stages->where('is_active', true)->count();
        $inactiveStages = $totalStages - $activeStages;
        $totalTasks = $stages->sum(fn (CrmSchoolStage $s) => $s->templates->where('is_active', true)->count());

        return Inertia::render('crm/schools/stage-categories', [
            'filters' => [
                'status' => (string) $request->input('status', ''),
            ],
            'stats' => [
                ['label' => 'Total Stage Categories', 'value' => $totalStages, 'tone' => 'blue'],
                ['label' => 'Active Stages', 'value' => $activeStages, 'tone' => 'emerald'],
                ['label' => 'Inactive Stages', 'value' => $inactiveStages, 'tone' => 'slate'],
                ['label' => 'Active Stage Tasks', 'value' => $totalTasks, 'tone' => 'amber'],
            ],
            'nextPosition' => ((int) CrmSchoolStage::query()->max('position')) + 1,
            'can' => ['manage' => $this->canManage($request)],
        ]);
    }

    public function stageTasks(Request $request): Response
    {
        $this->authorize('viewAny', CrmSchool::class);

        $stages = $this->service->ensureStageAndChecklistTemplates(true);

        $totalTasks = CrmSchoolChecklistTemplate::query()->count();
        $activeTasks = CrmSchoolChecklistTemplate::query()->where('is_active', true)->count();
        $inactiveTasks = $totalTasks - $activeTasks;
        $activeStageCount = $stages->where('is_active', true)->count();

        $groups = CrmSchoolChecklistTemplate::query()
            ->whereNotNull('group_name')
            ->distinct()
            ->orderBy('group_name')
            ->pluck('group_name')
            ->values()
            ->all();

        return Inertia::render('crm/schools/stage-tasks', [
            'filters' => [
                'stage_id' => (string) $request->input('stage_id', ''),
                'group_name' => (string) $request->input('group_name', ''),
                'status' => (string) $request->input('status', ''),
            ],
            'stats' => [
                ['label' => 'Total Stage Tasks', 'value' => $totalTasks, 'tone' => 'blue'],
                ['label' => 'Active Tasks', 'value' => $activeTasks, 'tone' => 'emerald'],
                ['label' => 'Inactive Tasks', 'value' => $inactiveTasks, 'tone' => 'slate'],
                ['label' => 'Active Stage Categories', 'value' => $activeStageCount, 'tone' => 'amber'],
            ],
            'stages' => $stages->map(fn (CrmSchoolStage $s): array => [
                'id' => $s->id,
                'code' => $s->code,
                'name' => $s->name,
                'position' => $s->position,
                'is_active' => (bool) $s->is_active,
            ])->all(),
            'groups' => $groups,
            'can' => ['manage' => $this->canManage($request)],
        ]);
    }

    public function storeStage(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        if (! $request->filled('name') && $request->filled('label')) {
            $request->merge(['name' => $request->input('label')]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:64', Rule::unique('crm_school_stages', 'code')],
            'key' => ['nullable', 'string', 'max:64'],
            'default_due_days' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'position' => ['nullable', 'integer', 'min:0'],
        ]);

        $rawCode = $data['code'] ?? $data['key'] ?? null;
        $code = filled($rawCode)
            ? Str::slug((string) $rawCode, '_')
            : Str::slug((string) $data['name'], '_');

        if (CrmSchoolStage::query()->where('code', $code)->exists()) {
            $code .= '_'.Str::lower(Str::random(4));
        }

        $maxPosition = (int) CrmSchoolStage::query()->max('position');

        CrmSchoolStage::query()->create([
            'code' => $code,
            'name' => trim((string) $data['name']),
            'default_due_days' => $data['default_due_days'] ?? null,
            'position' => isset($data['position']) ? (int) $data['position'] : ($maxPosition + 1),
            'is_active' => true,
        ]);

        return back()->with('success', 'Onboarding stage category added.');
    }

    public function updateStage(Request $request, CrmSchoolStage $stage): RedirectResponse
    {
        $this->authorizeManage($request);

        if (! $request->filled('name') && $request->filled('label')) {
            $request->merge(['name' => $request->input('label')]);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'default_due_days' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'position' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $stage->fill([
            'name' => array_key_exists('name', $data) ? trim((string) $data['name']) : $stage->name,
            'default_due_days' => array_key_exists('default_due_days', $data) ? $data['default_due_days'] : $stage->default_due_days,
            'position' => isset($data['position']) ? (int) $data['position'] : $stage->position,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $stage->is_active,
        ])->save();

        return back()->with('success', 'Stage updated.');
    }

    public function toggleStage(Request $request, CrmSchoolStage $stage): RedirectResponse
    {
        $this->authorizeManage($request);

        $stage->forceFill(['is_active' => ! $stage->is_active])->save();

        return back()->with('success', $stage->is_active ? 'Stage marked active.' : 'Stage marked inactive.');
    }

    public function storeTemplate(Request $request, ?CrmSchoolStage $stage = null): RedirectResponse
    {
        $this->authorizeManage($request);

        $data = $request->validate([
            'stage_id' => [$stage ? 'nullable' : 'required', 'integer', 'exists:crm_school_stages,id'],
            'title' => ['required', 'string', 'max:255'],
            'group_name' => ['nullable', 'string', 'max:128'],
            'default_due_days' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'default_remind_days' => ['nullable', 'integer', 'min:0', 'max:60'],
            'position' => ['nullable', 'integer', 'min:0'],
        ]);

        $stage = $stage ?? CrmSchoolStage::query()->findOrFail((int) $data['stage_id']);
        $maxPosition = (int) $stage->templates()->max('position');

        CrmSchoolChecklistTemplate::query()->create([
            'stage_id' => $stage->id,
            'group_name' => filled($data['group_name'] ?? null) ? trim((string) $data['group_name']) : null,
            'title' => trim((string) $data['title']),
            'default_due_days' => $data['default_due_days'] ?? $stage->default_due_days,
            'default_remind_days' => (int) ($data['default_remind_days'] ?? 1),
            'position' => isset($data['position']) ? (int) $data['position'] : ($maxPosition + 1),
            'is_active' => true,
        ]);

        return back()->with('success', 'Checklist item template added to '.$stage->name.'.');
    }

    public function updateTemplate(Request $request, CrmSchoolChecklistTemplate $template): RedirectResponse
    {
        $this->authorizeManage($request);

        $data = $request->validate([
            'stage_id' => ['sometimes', 'required', 'integer', 'exists:crm_school_stages,id'],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'group_name' => ['nullable', 'string', 'max:128'],
            'default_due_days' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'default_remind_days' => ['nullable', 'integer', 'min:0', 'max:60'],
            'position' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $template->fill([
            'stage_id' => array_key_exists('stage_id', $data) ? (int) $data['stage_id'] : $template->stage_id,
            'title' => array_key_exists('title', $data) ? trim((string) $data['title']) : $template->title,
            'group_name' => array_key_exists('group_name', $data)
                ? (filled($data['group_name']) ? trim((string) $data['group_name']) : null)
                : $template->group_name,
            'default_due_days' => array_key_exists('default_due_days', $data) ? $data['default_due_days'] : $template->default_due_days,
            'default_remind_days' => array_key_exists('default_remind_days', $data)
                ? (int) ($data['default_remind_days'] ?? 1)
                : ($template->default_remind_days ?? 1),
            'position' => isset($data['position']) ? (int) $data['position'] : $template->position,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $template->is_active,
        ])->save();

        return back()->with('success', 'Checklist item template updated.');
    }

    public function toggleTemplate(Request $request, CrmSchoolChecklistTemplate $template): RedirectResponse
    {
        $this->authorizeManage($request);

        $template->forceFill(['is_active' => ! $template->is_active])->save();

        return back()->with('success', $template->is_active ? 'Checklist item marked active.' : 'Checklist item marked inactive.');
    }

    public function destroyTemplate(Request $request, CrmSchoolChecklistTemplate $template): RedirectResponse
    {
        $this->authorizeManage($request);

        $template->delete();

        return back()->with('success', 'Checklist item template removed.');
    }

    public function sync(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $added = $this->service->syncTemplatesToAllSchools($request->user());

        return back()->with('success', "Synced dynamic checklist templates across all schools ({$added} missing items added).");
    }

    public function storeDocumentRequirement(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim((string) $data['name']);
        $code = Str::slug($name, '_');
        if (Lookup::query()->where('type', 'school_document_types')->where('code', $code)->exists()) {
            $code .= '_'.Str::lower(Str::random(4));
        }

        $maxPosition = (int) Lookup::query()->where('type', 'school_document_types')->max('position');

        Lookup::query()->create([
            'type' => 'school_document_types',
            'name' => $name,
            'code' => $code,
            'color' => 'blue',
            'position' => $maxPosition + 1,
            'is_active' => true,
        ]);

        return back()->with('success', 'Required school document added.');
    }

    public function toggleDocumentRequirement(Request $request, Lookup $lookup): RedirectResponse
    {
        $this->authorizeManage($request);
        abort_unless($lookup->type === 'school_document_types', 404);

        $lookup->forceFill(['is_active' => ! $lookup->is_active])->save();

        return back()->with('success', $lookup->is_active ? 'Document requirement marked active.' : 'Document requirement marked inactive.');
    }

    private function canManage(Request $request): bool
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }

        return $user->can('crm_customers.update')
            || $user->can('crm_customers.manage_settings')
            || $user->can('crm_settings.manage')
            || $user->can('system_settings.update');
    }

    private function authorizeManage(Request $request): void
    {
        abort_unless($this->canManage($request), 403);
    }
}
