<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmSchool;
use App\Models\CrmSchoolChecklistTemplate;
use App\Services\Crm\SchoolOnboardingService;
use App\Support\DataTableHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class SchoolStageTaskTableController extends Controller
{
    public function __construct(
        private readonly SchoolOnboardingService $service,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CrmSchool::class);

        $this->service->ensureStageAndChecklistTemplates(true);

        $query = CrmSchoolChecklistTemplate::query()
            ->select('crm_school_checklist_templates.*')
            ->join('crm_school_stages', 'crm_school_stages.id', '=', 'crm_school_checklist_templates.stage_id')
            ->with('stage:id,code,name,position,is_active')
            ->orderBy('crm_school_stages.position')
            ->orderBy('crm_school_checklist_templates.position')
            ->orderBy('crm_school_checklist_templates.id');

        if ($request->filled('stage_id')) {
            $query->where('crm_school_checklist_templates.stage_id', (int) $request->input('stage_id'));
        }

        if ($request->filled('group_name')) {
            $groupName = (string) $request->input('group_name');
            if ($groupName === '__none__') {
                $query->whereNull('crm_school_checklist_templates.group_name');
            } else {
                $query->where('crm_school_checklist_templates.group_name', $groupName);
            }
        }

        if ($request->filled('status')) {
            $status = (string) $request->input('status');
            if ($status === 'active') {
                $query->where('crm_school_checklist_templates.is_active', true);
            } elseif ($status === 'inactive') {
                $query->where('crm_school_checklist_templates.is_active', false);
            }
        }

        $canManage = $this->canManage($request);

        return DataTables::eloquent($query)
            ->filter(function (Builder $builder) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                if ($keyword && ! $request->has('columns')) {
                    $this->applySearch($builder, (string) $keyword);
                }
            }, true)
            ->addColumn('position', fn (CrmSchoolChecklistTemplate $tpl): string => '<span class="font-mono text-xs font-semibold text-muted-foreground">'
                .(int) ($tpl->stage?->position ?? 0).'.'.(int) $tpl->position
                .'</span>')
            ->addColumn('title', function (CrmSchoolChecklistTemplate $tpl): string {
                return '<div class="min-w-[220px]">'
                    .'<div class="font-semibold text-foreground">'.e($tpl->title).'</div>'
                    .'</div>';
            })
            ->addColumn('stage', function (CrmSchoolChecklistTemplate $tpl): string {
                if (! $tpl->stage) {
                    return '<span class="text-xs text-muted-foreground">—</span>';
                }

                return '<a data-inertia-link href="/crm/schools/stage-tasks?stage_id='.$tpl->stage->id.'" class="inline-flex items-center gap-1.5 rounded-lg border border-[#BED6F7] bg-(--ait-card-header-well) px-2.5 py-1 text-xs font-bold text-primary hover:underline">'
                    .'<span class="font-mono text-[11px]">#'.(int) $tpl->stage->position.'</span>'
                    .'<span>'.e($tpl->stage->name).'</span>'
                    .'</a>';
            })
            ->addColumn('group_name', fn (CrmSchoolChecklistTemplate $tpl): string => $tpl->group_name
                ? DataTableHtml::chip($tpl->group_name)
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->addColumn('timings', function (CrmSchoolChecklistTemplate $tpl): string {
                $due = $tpl->default_due_days !== null ? '+'.(int) $tpl->default_due_days.'d' : '—';
                $remind = (int) ($tpl->default_remind_days ?? 1).'d before';

                return '<div class="text-xs">'
                    .'<div><span class="text-muted-foreground">Due:</span> <span class="font-mono font-semibold text-foreground">'.$due.'</span></div>'
                    .'<div><span class="text-muted-foreground">Remind:</span> <span class="font-mono text-muted-foreground">'.$remind.'</span></div>'
                    .'</div>';
            })
            ->addColumn('status', fn (CrmSchoolChecklistTemplate $tpl): string => $tpl->is_active
                ? DataTableHtml::badge('Active', 'emerald')
                : DataTableHtml::badge('Inactive', 'slate'))
            ->addColumn('actions', function (CrmSchoolChecklistTemplate $tpl) use ($canManage): string {
                if (! $canManage) {
                    return '<span class="text-xs text-muted-foreground">—</span>';
                }

                return DataTableHtml::actions([
                    DataTableHtml::action('edit', 'Edit', [
                        'id' => $tpl->id,
                        'stage-id' => $tpl->stage_id,
                        'group-name' => $tpl->group_name ?? '',
                        'title' => $tpl->title,
                        'default-due-days' => $tpl->default_due_days ?? '',
                        'default-remind-days' => $tpl->default_remind_days ?? 1,
                        'position' => $tpl->position,
                        'is-active' => $tpl->is_active ? '1' : '0',
                    ], 'link'),
                    DataTableHtml::post(
                        '/crm/schools/checklist-templates/items/'.$tpl->id.'/toggle',
                        $tpl->is_active ? 'Make Inactive' : 'Make Active',
                        $tpl->is_active ? 'default' : 'success',
                    ),
                    DataTableHtml::action('delete', 'Delete', [
                        'id' => $tpl->id,
                        'title' => $tpl->title,
                    ], 'danger'),
                ]);
            })
            ->filterColumn('title', fn (Builder $q, string $keyword) => $this->applySearch($q, $keyword))
            ->orderColumn('position', 'crm_school_stages.position $1, crm_school_checklist_templates.position $1')
            ->orderColumn('title', 'crm_school_checklist_templates.title $1')
            ->orderColumn('stage', 'crm_school_stages.position $1')
            ->rawColumns(['position', 'title', 'stage', 'group_name', 'timings', 'status', 'actions'])
            ->only(['position', 'title', 'stage', 'group_name', 'timings', 'status', 'actions'])
            ->toJson();
    }

    /**
     * @param  Builder<CrmSchoolChecklistTemplate>  $query
     */
    private function applySearch(Builder $query, string $keyword): void
    {
        $like = '%'.trim($keyword).'%';
        $query->where(function (Builder $q) use ($like): void {
            $q->where('crm_school_checklist_templates.title', 'like', $like)
                ->orWhere('crm_school_checklist_templates.group_name', 'like', $like)
                ->orWhere('crm_school_stages.name', 'like', $like)
                ->orWhere('crm_school_stages.code', 'like', $like);
        });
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
}
