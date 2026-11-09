<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmSchool;
use App\Models\CrmSchoolStage;
use App\Services\Crm\SchoolOnboardingService;
use App\Support\DataTableHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class SchoolStageCategoryTableController extends Controller
{
    public function __construct(
        private readonly SchoolOnboardingService $service,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CrmSchool::class);

        $this->service->ensureStageAndChecklistTemplates(true);

        $query = CrmSchoolStage::query()
            ->withCount([
                'templates as total_tasks_count',
                'templates as active_tasks_count' => fn (Builder $q) => $q->where('is_active', true),
            ])
            ->orderBy('position')
            ->orderBy('id');

        if ($request->filled('status')) {
            $status = (string) $request->input('status');
            if ($status === 'active') {
                $query->where('is_active', true);
            } elseif ($status === 'inactive') {
                $query->where('is_active', false);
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
            ->addColumn('position', fn (CrmSchoolStage $stage): string => '<span class="inline-flex size-7 items-center justify-center rounded-full bg-secondary font-mono text-xs font-bold text-primary">'.(int) $stage->position.'</span>')
            ->addColumn('stage', function (CrmSchoolStage $stage): string {
                return '<div class="min-w-[180px]">'
                    .'<a data-inertia-link href="/crm/schools/stage-tasks?stage_id='.$stage->id.'" class="font-semibold text-foreground hover:text-primary hover:underline">'.e($stage->name).'</a>'
                    .'<div class="mt-0.5 font-mono text-xs text-muted-foreground">Code: '.e($stage->code).'</div>'
                    .'</div>';
            })
            ->addColumn('default_due_days', function (CrmSchoolStage $stage): string {
                if ($stage->default_due_days === null) {
                    return '<span class="text-xs text-muted-foreground">—</span>';
                }

                return '<span class="font-mono text-xs font-semibold text-foreground">+'.(int) $stage->default_due_days.' days</span>';
            })
            ->addColumn('tasks_count', function (CrmSchoolStage $stage): string {
                $active = (int) ($stage->active_tasks_count ?? 0);
                $total = (int) ($stage->total_tasks_count ?? 0);

                return '<a data-inertia-link href="/crm/schools/stage-tasks?stage_id='.$stage->id.'" class="inline-flex items-center gap-1.5 rounded-lg border border-border bg-muted/40 px-2.5 py-1 text-xs font-semibold text-primary hover:bg-secondary">'
                    .'<span class="font-mono">'.$active.' / '.$total.'</span>'
                    .'<span>tasks →</span>'
                    .'</a>';
            })
            ->addColumn('status', fn (CrmSchoolStage $stage): string => $stage->is_active
                ? DataTableHtml::badge('Active', 'emerald')
                : DataTableHtml::badge('Inactive', 'slate'))
            ->addColumn('actions', function (CrmSchoolStage $stage) use ($canManage): string {
                $buttons = [
                    DataTableHtml::linkButton('/crm/schools/stage-tasks?stage_id='.$stage->id, 'View Tasks'),
                ];

                if ($canManage) {
                    $buttons[] = DataTableHtml::action('edit', 'Edit', [
                        'id' => $stage->id,
                        'name' => $stage->name,
                        'code' => $stage->code,
                        'default-due-days' => $stage->default_due_days ?? '',
                        'position' => $stage->position,
                        'is-active' => $stage->is_active ? '1' : '0',
                    ], 'link');

                    $buttons[] = DataTableHtml::post(
                        '/crm/schools/checklist-templates/stages/'.$stage->id.'/toggle',
                        $stage->is_active ? 'Make Inactive' : 'Make Active',
                        $stage->is_active ? 'default' : 'success',
                    );
                }

                return DataTableHtml::actions($buttons);
            })
            ->filterColumn('stage', fn (Builder $q, string $keyword) => $this->applySearch($q, $keyword))
            ->orderColumn('position', 'position $1')
            ->orderColumn('stage', 'name $1')
            ->orderColumn('default_due_days', 'default_due_days $1')
            ->rawColumns(['position', 'stage', 'default_due_days', 'tasks_count', 'status', 'actions'])
            ->only(['position', 'stage', 'default_due_days', 'tasks_count', 'status', 'actions'])
            ->toJson();
    }

    /**
     * @param  Builder<CrmSchoolStage>  $query
     */
    private function applySearch(Builder $query, string $keyword): void
    {
        $like = '%'.trim($keyword).'%';
        $query->where(function (Builder $q) use ($like): void {
            $q->where('name', 'like', $like)
                ->orWhere('code', 'like', $like);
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
