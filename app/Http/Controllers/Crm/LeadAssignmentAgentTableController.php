<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\LeadAssignmentAgentTableFilterRequest;
use App\Models\User;
use App\Services\Crm\LeadAssignmentAgentTableQuery;
use App\Services\Crm\LeadAssignmentService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\Facades\DataTables;

class LeadAssignmentAgentTableController extends Controller
{
    public function __invoke(
        LeadAssignmentAgentTableFilterRequest $request,
        LeadAssignmentAgentTableQuery $tableQuery,
        LeadAssignmentService $assignmentService
    ): JsonResponse {
        $actor = $request->user();
        abort_unless(
            $actor && (
                $actor->can('crm_leads.manage') ||
                $actor->can('crm_settings.manage') ||
                $actor->can('crm_leads.edit') ||
                $actor->can('crm_leads.view')
            ),
            403
        );

        $defaultCap = $assignmentService->maxActiveLeads();
        $filters = $request->filters();
        $query = $tableQuery->baseQuery();
        $query = $tableQuery->applyFilters($query, $filters, $defaultCap);
        $canManage = $actor->can('crm_leads.manage') || $actor->can('crm_settings.manage');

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
            ->addColumn('agent', function (User $u): string {
                return '<div class="flex flex-col">'
                    .'<span class="font-medium text-foreground">'.e($u->name).'</span>'
                    .'<span class="text-xs text-muted-foreground">'.e($u->email).'</span>'
                    .'</div>';
            })
            ->addColumn('status', function (User $u) use ($defaultCap): string {
                $capacity = $u->crmCapacity;
                $maxLeads = $capacity?->max_active_leads ?? $defaultCap;
                $activeCount = (int) ($u->active_leads_count ?? 0);
                $isAvailable = $capacity?->is_available ?? true;

                if (! $isAvailable) {
                    return DataTableHtml::badge('Unavailable', 'slate');
                }
                if ($activeCount >= $maxLeads) {
                    return DataTableHtml::badge("At Cap ({$activeCount})", 'red');
                }

                return DataTableHtml::badge('Available', 'emerald');
            })
            ->addColumn('active_leads', function (User $u): string {
                $count = (int) ($u->active_leads_count ?? 0);

                return '<span class="font-semibold text-foreground">'.$count.'</span> <span class="text-xs text-muted-foreground">leads</span>';
            })
            ->addColumn('capacity_limit', function (User $u) use ($defaultCap, $canManage): string {
                $customCap = $u->crmCapacity?->max_active_leads;
                $text = $customCap !== null ? "{$customCap} (custom)" : "{$defaultCap} (default)";

                $editAction = '';
                if ($canManage) {
                    $editAction = ' <button type="button" data-action="edit-cap" data-id="'.e((string) $u->id).'" data-name="'.e($u->name).'" data-cap="'.e((string) ($customCap ?? '')).'" class="text-xs text-primary hover:underline font-medium ml-1.5">Edit</button>';
                }

                return '<div class="flex items-center text-sm font-medium"><span>'.e($text).'</span>'.$editAction.'</div>';
            })
            ->addColumn('workload', function (User $u) use ($defaultCap): string {
                $capacity = $u->crmCapacity;
                $maxLeads = $capacity?->max_active_leads ?? $defaultCap;
                $activeCount = (int) ($u->active_leads_count ?? 0);
                $percent = $maxLeads > 0 ? min(100, (int) round(($activeCount / $maxLeads) * 100)) : 0;

                $colorClass = $percent >= 100 ? 'bg-rose-500' : ($percent >= 80 ? 'bg-amber-500' : 'bg-emerald-500');

                return '<div class="flex items-center gap-2">'
                    .'<div class="h-2 w-24 overflow-hidden rounded-full bg-muted">'
                    .'<div class="h-full rounded-full '.$colorClass.'" style="width: '.$percent.'%"></div>'
                    .'</div>'
                    .'<span class="text-xs font-semibold text-muted-foreground">'.$percent.'%</span>'
                    .'</div>';
            })
            ->addColumn('actions', function (User $u) use ($canManage): string {
                if (! $canManage) {
                    return '';
                }

                $isAvailable = $u->crmCapacity?->is_available ?? true;
                $btnText = $isAvailable ? 'Set Unavailable' : 'Set Available';
                $btnTone = $isAvailable ? 'border border-input text-foreground hover:bg-secondary' : 'bg-primary text-primary-foreground hover:bg-primary/90';

                return '<button type="button" data-action="toggle-available" data-id="'.e((string) $u->id).'" data-available="'.($isAvailable ? '1' : '0').'" '
                    .'class="rounded-md px-3 py-1.5 text-xs font-medium transition '.$btnTone.'">'
                    .e($btnText)
                    .'</button>';
            })
            ->rawColumns(['agent', 'status', 'active_leads', 'capacity_limit', 'workload', 'actions'])
            ->toJson();
    }
}
