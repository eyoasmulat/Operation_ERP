<?php

namespace App\Http\Controllers\Workflow;

use App\Authorization\PermissionRegistry;
use App\Http\Controllers\Access\AccessController;
use App\Models\StatusTransition;
use App\Services\Workflow\WorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Administration of project and task workflows: statuses, allowed moves and what each move requires. */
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

        $statuses = DB::table('statuses')->where('type', $type)->orderBy('sort_order')->get(['key', 'label', 'sort_order']);
        $labels = $statuses->pluck('label', 'key');

        return Inertia::render('workflow/index', [
            'type' => $type,
            'types' => collect(WorkflowService::TYPES)->map(fn (array $t, string $key) => ['key' => $key, 'label' => $t['label']])->values(),
            'statuses' => $statuses->map(fn ($s) => [
                'key' => $s->key,
                'label' => $s->label,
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
                ])->values(),
            'field_options' => $config['fields'],
            'permission_options' => collect($this->registry->all())
                ->filter(fn ($d) => in_array($d->module, ['projects', 'tasks'], true))
                ->map(fn ($d) => ['name' => $d->name, 'label' => $d->label !== '' ? $d->label : $d->name])
                ->values(),
            'can' => ['manage' => $request->user()->can('workflow.manage')],
        ]);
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
        ]);

        try {
            $this->workflow->saveTransition($type, $data['from_key'], $data['to_key'], $data['required_fields'] ?? [], $data['required_permission'] ?? null, $request->user());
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

    public function renameStatus(Request $request, string $type, string $key): RedirectResponse
    {
        abort_unless($request->user()->can('workflow.manage'), 403);

        $data = $request->validate(['label' => ['required', 'string', 'max:100']]);

        try {
            $this->workflow->renameStatus($type, $key, $data['label'], $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Status renamed.');
    }
}
