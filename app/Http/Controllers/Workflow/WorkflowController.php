<?php

namespace App\Http\Controllers\Workflow;

use App\Authorization\PermissionRegistry;
use App\Http\Controllers\Access\AccessController;
use App\Models\Lookup;
use App\Models\StatusTransition;
use App\Services\Workflow\SafeConditionEvaluator;
use App\Services\Workflow\WorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Administration of entity workflows: definitions, statuses, allowed moves and runtime rules. */
class WorkflowController extends AccessController
{
    public function __construct(
        private readonly WorkflowService $workflow,
        private readonly PermissionRegistry $registry,
    ) {}

    public function index(Request $request, string $type): Response
    {
        abort_unless($request->user()->can('workflow.view'), 403);
        abort_unless(isset(WorkflowService::TYPES[$type]), 404);

        $config = WorkflowService::TYPES[$type];
        $definition = $this->workflow->definition($type);

        $statuses = DB::table('statuses')
            ->where('type', $type)
            ->orderBy('sort_order')
            ->get();
        $labels = $statuses->pluck('label', 'key');

        return Inertia::render('workflow/index', [
            'type' => $type,
            'types' => collect(WorkflowService::TYPES)->map(fn (array $t, string $key) => ['key' => $key, 'label' => $t['label']])->values(),
            'colorPalette' => Lookup::COLOR_PALETTE,
            'definition' => [
                'name' => $definition->name,
                'description' => $definition->description,
                'version' => $definition->version,
                'trigger' => $definition->trigger,
                'is_active' => $definition->is_active,
                'effective_from' => $definition->effective_from?->toDateString(),
                'effective_to' => $definition->effective_to?->toDateString(),
            ],
            'statuses' => $statuses->map(fn ($s) => [
                'id' => $s->id,
                'key' => $s->key,
                'label' => $s->label,
                'color' => $s->color ?? 'slate',
                'sort_order' => $s->sort_order,
                'is_active' => (bool) $s->is_active,
                'is_terminal' => (bool) $s->is_terminal,
                'is_closed' => (bool) $s->is_closed,
                'requires_reason' => (bool) $s->requires_reason,
                'gates_dependencies' => (bool) $s->gates_dependencies,
                'records' => $this->workflow->recordsIn($type, $s->key),
            ])->values(),
            'transitions' => StatusTransition::query()->where('type', $type)->get()
                ->sortBy(fn (StatusTransition $t) => [array_search($t->from_key, $statuses->pluck('key')->all(), true), array_search($t->to_key, $statuses->pluck('key')->all(), true)])
                ->map(fn (StatusTransition $t) => [
                    'id' => $t->id,
                    'from' => $t->from_key,
                    'from_label' => $labels[$t->from_key] ?? $t->from_key,
                    'to' => $t->to_key,
                    'to_label' => $labels[$t->to_key] ?? $t->to_key,
                    'required_fields' => $t->required_fields ?? [],
                    'required_permission' => $t->required_permission,
                    'conditions' => $t->conditions ?? [],
                    'notify_targets' => $t->notify_targets ?? [],
                    'escalate_after_hours' => $t->escalate_after_hours,
                    'escalate_targets' => $t->escalate_targets ?? [],
                    'actions' => $t->actions ?? [],
                ])->values(),
            'field_options' => $config['fields'],
            'condition_field_options' => $config['condition_fields'],
            'condition_operators' => SafeConditionEvaluator::OPERATORS,
            'notify_options' => $config['notify_targets'],
            'action_options' => $config['actions'],
            'permission_options' => collect($this->registry->all())
                ->filter(fn ($d) => in_array($d->module, $config['permission_modules'], true))
                ->map(fn ($d) => ['name' => $d->name, 'label' => $d->label !== '' ? $d->label : $d->name])
                ->values(),
            'can' => ['manage' => $request->user()->can('workflow.manage')],
        ]);
    }

    public function saveDefinition(Request $request, string $type): RedirectResponse
    {
        abort_unless($request->user()->can('workflow.manage'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'trigger' => ['required', 'string', Rule::in(['status_change'])],
            'is_active' => ['required', 'boolean'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);

        try {
            $this->workflow->saveDefinition($type, $data, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Workflow definition saved.');
    }

    public function saveTransition(Request $request, string $type): RedirectResponse
    {
        abort_unless($request->user()->can('workflow.manage'), 403);

        $data = $request->validate([
            'from_key' => ['required', 'string', 'max:50'],
            'to_key' => ['required', 'string', 'max:50'],
            'required_fields' => ['nullable', 'array'],
            'required_fields.*' => ['string', 'max:50'],
            'required_permission' => ['nullable', 'string', 'max:100'],
            'conditions' => ['nullable', 'array'],
            'conditions.*.field' => ['nullable', 'string', 'max:50'],
            'conditions.*.op' => ['nullable', 'string', 'max:20'],
            'conditions.*.value' => ['nullable'],
            'notify_targets' => ['nullable', 'array'],
            'notify_targets.*' => ['string', 'max:50'],
            'escalate_after_hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
            'escalate_targets' => ['nullable', 'array'],
            'escalate_targets.*' => ['string', 'max:50'],
            'actions' => ['nullable', 'array'],
            'actions.*' => ['string', 'max:50'],
        ]);

        try {
            $this->workflow->saveTransition(
                $type,
                $data['from_key'],
                $data['to_key'],
                $data['required_fields'] ?? [],
                $data['required_permission'] ?? null,
                $request->user(),
                $data['conditions'] ?? [],
                $data['notify_targets'] ?? [],
                isset($data['escalate_after_hours']) ? (int) $data['escalate_after_hours'] : null,
                $data['escalate_targets'] ?? [],
                $data['actions'] ?? [],
            );
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Workflow rule saved.');
    }

    public function destroyTransition(Request $request, string $type, StatusTransition $transition): RedirectResponse
    {
        abort_unless($request->user()->can('workflow.manage'), 403);

        try {
            $this->workflow->deleteTransition($type, $transition, $request->boolean('confirm'), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Workflow rule removed.');
    }

    public function storeStatus(Request $request, string $type): RedirectResponse
    {
        abort_unless($request->user()->can('workflow.manage'), 403);

        $data = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'key' => ['nullable', 'string', 'max:64'],
            'color' => ['nullable', 'string', 'max:32'],
            'is_terminal' => ['nullable', 'boolean'],
            'is_closed' => ['nullable', 'boolean'],
            'requires_reason' => ['nullable', 'boolean'],
            'gates_dependencies' => ['nullable', 'boolean'],
        ]);

        try {
            $this->workflow->storeStatus($type, $data, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Status created.');
    }

    public function updateStatus(Request $request, string $type, string $key): RedirectResponse
    {
        abort_unless($request->user()->can('workflow.manage'), 403);

        $data = $request->validate([
            'label' => ['sometimes', 'required', 'string', 'max:100'],
            'color' => ['nullable', 'string', 'max:32'],
            'is_terminal' => ['nullable', 'boolean'],
            'is_closed' => ['nullable', 'boolean'],
            'requires_reason' => ['nullable', 'boolean'],
            'gates_dependencies' => ['nullable', 'boolean'],
        ]);

        try {
            $this->workflow->updateStatus($type, $key, $data, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Status updated.');
    }

    public function reorderStatuses(Request $request, string $type): RedirectResponse
    {
        abort_unless($request->user()->can('workflow.manage'), 403);

        if (! $request->has('ordered_keys') && $request->has('keys')) {
            $request->merge(['ordered_keys' => $request->input('keys')]);
        }

        $data = $request->validate([
            'ordered_keys' => ['required', 'array'],
            'ordered_keys.*' => ['string'],
        ]);

        try {
            $this->workflow->reorderStatuses($type, $data['ordered_keys'], $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Statuses reordered.');
    }

    public function toggleStatus(Request $request, string $type, string $key): RedirectResponse
    {
        abort_unless($request->user()->can('workflow.manage'), 403);

        try {
            $this->workflow->toggleStatus($type, $key, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Status active state toggled.');
    }

    public function renameStatus(Request $request, string $type, string $key): RedirectResponse
    {
        return $this->updateStatus($request, $type, $key);
    }
}
