<?php

namespace App\Http\Controllers\Workflow;

use App\Http\Controllers\Controller;
use App\Http\Requests\Workflow\WorkflowTransitionTableFilterRequest;
use App\Models\StatusTransition;
use App\Services\Workflow\WorkflowService;
use App\Services\Workflow\WorkflowTransitionTableQuery;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class WorkflowTransitionTableController extends Controller
{
    public function __invoke(
        WorkflowTransitionTableFilterRequest $request,
        string $type,
        WorkflowTransitionTableQuery $tableQuery
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user && ($user->can('workflow.view') || ($type === 'lead' && $user->can('crm_leads.manage_settings'))), 403);
        abort_unless(isset(WorkflowService::TYPES[$type]), 404);

        $filters = $request->filters();
        $query = $tableQuery->baseQuery($type);
        $query = $tableQuery->applyFilters($query, $filters);

        $canManage = (bool) ($user->can('workflow.manage') || ($type === 'lead' && $user->can('crm_leads.manage_settings')));

        $statuses = DB::table('statuses')
            ->where('type', $type)
            ->get()
            ->keyBy('key');

        return DataTables::eloquent($query)
            ->filter(function ($q) use ($tableQuery, $request): void {
                $search = $request->input('search.value');
                if (! is_string($search) || $search === '') {
                    $search = is_string($request->input('search')) ? $request->input('search') : '';
                }

                // Full DataTables requests send columns and route search via filterColumn(). Simple requests omit columns; apply here to avoid double-searching.
                if ($search !== '' && ! $request->has('columns')) {
                    $tableQuery->applySearch($q, $search);
                }
            }, true)
            ->addColumn('move', function (StatusTransition $t) use ($statuses): string {
                $fromStatus = $statuses->get($t->from_key);
                $toStatus = $statuses->get($t->to_key);

                $fromLabel = $fromStatus?->label ?? $t->from_key;
                $toLabel = $toStatus?->label ?? $t->to_key;

                $fromColor = $fromStatus?->color ?? 'slate';
                $toColor = $toStatus?->color ?? 'slate';

                $fromBadge = DataTableHtml::badge($fromLabel, $fromColor);
                $toBadge = DataTableHtml::badge($toLabel, $toColor);

                return '<div class="flex items-center gap-2">'
                    .$fromBadge
                    .'<span class="text-muted-foreground font-semibold" aria-hidden="true">→</span>'
                    .$toBadge
                    .'</div>';
            })
            ->addColumn('requires', function (StatusTransition $t): string {
                $badges = [];

                if (! empty($t->required_fields)) {
                    foreach ($t->required_fields as $field) {
                        $badges[] = DataTableHtml::badge($field, 'slate');
                    }
                }

                if ($t->required_permission) {
                    $badges[] = DataTableHtml::badge($t->required_permission, 'blue');
                }

                if (! empty($t->conditions)) {
                    foreach ($t->conditions as $c) {
                        $val = isset($c['value']) && $c['value'] !== '' ? ' '.$c['value'] : '';
                        $badges[] = DataTableHtml::badge(($c['field'] ?? '').' '.($c['op'] ?? '').$val, 'blue');
                    }
                }

                if (empty($badges)) {
                    return '<span class="text-xs text-muted-foreground">Nothing</span>';
                }

                return '<div class="flex flex-wrap gap-1">'.implode(' ', $badges).'</div>';
            })
            ->addColumn('notify', function (StatusTransition $t): string {
                $lines = [];

                if (! empty($t->notify_targets)) {
                    $lines[] = '<span class="text-xs text-foreground font-medium">Notify:</span> <span class="text-xs text-muted-foreground">'.e(implode(', ', $t->notify_targets)).'</span>';
                }

                if ($t->escalate_after_hours !== null) {
                    $targets = ! empty($t->escalate_targets) ? implode(', ', $t->escalate_targets) : '—';
                    $lines[] = '<span class="text-xs text-foreground font-medium">Escalate:</span> <span class="text-xs text-muted-foreground">after '.$t->escalate_after_hours.'h → '.e($targets).'</span>';
                }

                if (! empty($t->actions)) {
                    $lines[] = '<span class="text-xs text-foreground font-medium">Actions:</span> <span class="text-xs text-muted-foreground">'.e(implode(', ', $t->actions)).'</span>';
                }

                if (empty($lines)) {
                    return '<span class="text-xs text-muted-foreground">—</span>';
                }

                return '<div class="flex flex-col gap-0.5">'.implode('', $lines).'</div>';
            })
            ->addColumn('actions', function (StatusTransition $t) use ($canManage, $statuses): string {
                if (! $canManage) {
                    return '';
                }

                $fromLabel = $statuses->get($t->from_key)?->label ?? $t->from_key;
                $toLabel = $statuses->get($t->to_key)?->label ?? $t->to_key;

                $payload = htmlspecialchars(json_encode([
                    'id' => $t->id,
                    'from' => $t->from_key,
                    'from_label' => $fromLabel,
                    'to' => $t->to_key,
                    'to_label' => $toLabel,
                    'required_fields' => $t->required_fields ?? [],
                    'required_permission' => $t->required_permission ?? '',
                    'conditions' => $t->conditions ?? [],
                    'notify_targets' => $t->notify_targets ?? [],
                    'escalate_after_hours' => $t->escalate_after_hours,
                    'escalate_targets' => $t->escalate_targets ?? [],
                    'actions' => $t->actions ?? [],
                ], JSON_THROW_ON_ERROR), ENT_QUOTES, 'UTF-8');

                $editBtn = '<button type="button" data-action="edit" data-transition="'.$payload.'" '
                    .'class="rounded-lg p-1.5 text-muted-foreground hover:bg-secondary hover:text-foreground transition" title="Edit move">'
                    .'<svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/></svg>'
                    .'</button>';

                $deleteBtn = '<button type="button" data-action="delete" data-id="'.e((string) $t->id).'" data-from-label="'.e($fromLabel).'" data-to-label="'.e($toLabel).'" '
                    .'class="rounded-lg p-1.5 text-muted-foreground hover:text-destructive transition" title="Remove move">'
                    .'<svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>'
                    .'</button>';

                return '<div class="flex items-center justify-end gap-1">'.$editBtn.$deleteBtn.'</div>';
            })
            ->rawColumns(['move', 'requires', 'notify', 'actions'])
            ->toJson();
    }
}
