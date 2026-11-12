<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmSchool;
use App\Support\DataTableHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class SchoolTableController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CrmSchool::class);

        $query = CrmSchool::query()
            ->accessibleBy($request->user(), 'crm_customers.view')
            ->with([
                'schoolType:id,name,color',
                'salesOwner:id,name',
                'implementationOwner:id,name',
                'checklistItems',
            ])
            ->withCount('branches');

        $this->applyFilters($query, $request);

        return DataTables::eloquent($query)
            ->filter(function (Builder $builder) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                if ($keyword && ! $request->has('columns')) {
                    $this->applySearch($builder, (string) $keyword);
                }
            }, true)
            ->addColumn('school', function (CrmSchool $school): string {
                $subline = implode(' · ', array_filter([$school->number, $school->code ? "Code: {$school->code}" : null]));

                return DataTableHtml::personLink('/crm/schools/'.$school->id, $school->name, $subline, true);
            })
            ->addColumn('type', fn (CrmSchool $school): string => $school->schoolType
                ? DataTableHtml::chip($school->schoolType->name)
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->addColumn('stage', function (CrmSchool $school): string {
                $pct = $school->progressPercent();
                $stageLabel = e($school->stageLabel());
                $tone = $school->onboarding_stage === 'go_live' ? 'emerald' : 'blue';
                $badge = DataTableHtml::badge($school->stageLabel(), $tone);
                $overdueLabel = $school->overdueStageLabel();
                $overdueHtml = $overdueLabel !== null
                    ? '<div class="mt-1"><span class="inline-flex items-center rounded-full bg-red-50 px-2 py-0.5 text-[11px] font-semibold text-red-700">'.e($overdueLabel).'</span></div>'
                    : '';

                return '<div class="min-w-[160px]">'
                    .'<div class="flex items-center justify-between gap-2">'.$badge.'<span class="font-mono text-xs font-semibold text-muted-foreground">'.$pct.'%</span></div>'
                    .'<div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-muted"><div class="h-full rounded-full bg-primary" style="width: '.$pct.'%"></div></div>'
                    .$overdueHtml
                    .'</div>';
            })
            ->addColumn('kyc_status', function (CrmSchool $school): string {
                $labels = (array) config('crm_schools.kyc_statuses', []);
                $label = (string) ($labels[$school->kyc_status] ?? ucfirst(str_replace('_', ' ', (string) $school->kyc_status)));
                $tone = match ($school->kyc_status) {
                    'verified' => 'emerald',
                    'received' => 'amber',
                    'sent' => 'blue',
                    'returned' => 'red',
                    default => 'slate',
                };

                return DataTableHtml::badge($label, $tone);
            })
            ->addColumn('sizing', function (CrmSchool $school): string {
                $students = number_format((int) $school->total_student_count);
                $branches = (int) ($school->branches_count ?? 0);
                $grades = ($school->grade_from || $school->grade_to)
                    ? 'Grades '.e((string) ($school->grade_from ?: '?')).'–'.e((string) ($school->grade_to ?: '?'))
                    : null;

                return '<div class="text-xs">'
                    .'<div class="font-semibold text-foreground">'.$students.' students</div>'
                    .'<div class="text-muted-foreground">'.$branches.' '.($branches === 1 ? 'branch' : 'branches').($grades ? ' · '.$grades : '').'</div>'
                    .'</div>';
            })
            ->addColumn('bank_partner', function (CrmSchool $school): string {
                if (! $school->bank_manager_branch_name && ! $school->district_name && ! $school->bank_manager_name) {
                    return '<span class="text-xs text-muted-foreground">—</span>';
                }

                $branch = e((string) ($school->bank_manager_branch_name ?: $school->bank_manager_name ?: '—'));
                $district = $school->district_name ? 'District: '.e($school->district_name) : ($school->bank_manager_phone ? e($school->bank_manager_phone) : '');

                return '<div class="text-xs">'
                    .'<div class="font-semibold text-foreground">'.$branch.'</div>'
                    .($district !== '' ? '<div class="text-muted-foreground">'.$district.'</div>' : '')
                    .'</div>';
            })
            ->addColumn('owners', function (CrmSchool $school): string {
                $sales = e($school->salesOwner?->name ?? '—');
                $impl = e($school->implementationOwner?->name ?? 'Unassigned');

                return '<div class="text-xs">'
                    .'<div><span class="text-muted-foreground">Sales:</span> <span class="font-semibold text-foreground">'.$sales.'</span></div>'
                    .'<div><span class="text-muted-foreground">Impl:</span> <span class="font-medium text-foreground">'.$impl.'</span></div>'
                    .'</div>';
            })
            ->addColumn('actions', fn (CrmSchool $school): string => DataTableHtml::actions([
                DataTableHtml::eyeLink('/crm/schools/'.$school->id, 'View school'),
                DataTableHtml::editLink('/crm/schools/'.$school->id.'/edit', 'Edit school'),
                DataTableHtml::checklistLink('/crm/schools/'.$school->id.'/checklist', 'View checklist'),
            ]))
            ->filterColumn('school', fn (Builder $q, string $keyword) => $this->applySearch($q, $keyword))
            ->orderColumn('school', 'name $1')
            ->orderColumn('stage', 'onboarding_stage $1')
            ->orderColumn('kyc_status', 'kyc_status $1')
            ->orderColumn('sizing', 'total_student_count $1')
            ->rawColumns(['school', 'type', 'stage', 'kyc_status', 'sizing', 'bank_partner', 'owners', 'actions'])
            ->only(['school', 'type', 'stage', 'kyc_status', 'sizing', 'bank_partner', 'owners', 'actions'])
            ->toJson();
    }

    /**
     * @param  Builder<CrmSchool>  $query
     */
    public function applyFilters(Builder $query, Request $request): void
    {
        if ($request->filled('onboarding_stage')) {
            $query->where('onboarding_stage', (string) $request->input('onboarding_stage'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('kyc_status')) {
            $query->where('kyc_status', (string) $request->input('kyc_status'));
        }

        if ($request->filled('school_type_id')) {
            $query->where('school_type_id', (int) $request->input('school_type_id'));
        }

        if ($request->filled('lead_source_id')) {
            $query->where('lead_source_id', (int) $request->input('lead_source_id'));
        }

        if ($request->filled('sales_owner_id')) {
            $query->where('sales_owner_id', (int) $request->input('sales_owner_id'));
        }

        if ($request->filled('implementation_owner_id')) {
            $query->where('implementation_owner_id', (int) $request->input('implementation_owner_id'));
        }

        if ($request->boolean('overdue_only')) {
            $today = now()->toDateString();
            $query->whereHas('checklistItems', function (Builder $items) use ($today): void {
                $items->whereNotIn('status', ['completed', 'skipped'])
                    ->whereNotNull('due_date')
                    ->whereDate('due_date', '<', $today);
            });
        }
    }

    /**
     * @param  Builder<CrmSchool>  $query
     */
    public function applySearch(Builder $query, string $keyword): void
    {
        $like = '%'.trim($keyword).'%';

        $query->where(function (Builder $q) use ($like): void {
            $q->where('name', 'like', $like)
                ->orWhere('number', 'like', $like)
                ->orWhere('code', 'like', $like)
                ->orWhere('contact_name', 'like', $like)
                ->orWhere('contact_email', 'like', $like)
                ->orWhere('contact_phone', 'like', $like)
                ->orWhere('bank_manager_branch_name', 'like', $like)
                ->orWhere('district_name', 'like', $like);
        });
    }
}
