<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\LookupTableFilterRequest;
use App\Models\LeadSource;
use App\Models\Lookup;
use App\Services\Settings\LookupTableQuery;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\Facades\DataTables;

class LookupTableController extends Controller
{
    public function __invoke(
        LookupTableFilterRequest $request,
        string $type,
        LookupTableQuery $tableQuery
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user, 403);
        abort_unless(isset(LookupController::TYPES[$type]), 404);

        $this->authorizeAccess($request, $type);

        $filters = $request->filters();
        $query = $tableQuery->baseQuery($type);
        $query = $tableQuery->applyFilters($query, $filters);

        $typeMeta = LookupController::TYPES[$type];
        $hasBehavioralFlags = $typeMeta['has_behavioral_flags'] ?? false;
        $canManage = $this->canManage($request, $type);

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
            ->addColumn('name', function (LeadSource|Lookup $l): string {
                $desc = $l->description ? '<span class="mt-0.5 line-clamp-1 text-xs text-muted-foreground">'.e($l->description).'</span>' : '';

                return '<div class="flex flex-col">'
                    .'<span class="font-semibold text-foreground">'.e($l->name).'</span>'
                    .'<span class="font-mono text-xs text-muted-foreground">'.e($l->code).'</span>'
                    .$desc
                    .'</div>';
            })
            ->addColumn('color', function (LeadSource|Lookup $l): string {
                $color = $l->color ?: 'slate';

                return DataTableHtml::badge($color, $color);
            })
            ->addColumn('behavioral_flags', function (LeadSource|Lookup $l) use ($hasBehavioralFlags): string {
                if (! $hasBehavioralFlags || ! ($l instanceof Lookup)) {
                    return '';
                }

                $flags = [];
                if ($l->is_terminal) {
                    $flags[] = DataTableHtml::badge('Terminal', 'slate');
                }
                if ($l->is_converted) {
                    $flags[] = DataTableHtml::badge('Converted', 'blue');
                }
                if ($l->requires_due_date) {
                    $flags[] = DataTableHtml::badge('Requires Due Date', 'amber');
                }
                if ($l->requires_start_end) {
                    $flags[] = DataTableHtml::badge('Requires Start/End', 'blue');
                }
                if ($l->counts_as_lead_response) {
                    $flags[] = DataTableHtml::badge('Lead Response', 'emerald');
                }

                return '<div class="flex flex-wrap gap-1.5">'.implode(' ', $flags).'</div>';
            })
            ->addColumn('status', function (LeadSource|Lookup $l): string {
                return $l->is_active
                    ? DataTableHtml::badge('Active', 'emerald')
                    : DataTableHtml::badge('Inactive', 'slate');
            })
            ->addColumn('actions', function (LeadSource|Lookup $l) use ($canManage): string {
                if (! $canManage) {
                    return '';
                }

                $isTerminal = ($l instanceof Lookup && $l->is_terminal) ? '1' : '0';
                $isConverted = ($l instanceof Lookup && $l->is_converted) ? '1' : '0';
                $requiresDueDate = ($l instanceof Lookup && $l->requires_due_date) ? '1' : '0';
                $requiresStartEnd = ($l instanceof Lookup && $l->requires_start_end) ? '1' : '0';
                $countsAsLeadResponse = ($l instanceof Lookup && $l->counts_as_lead_response) ? '1' : '0';

                $editBtn = '<button type="button" data-action="edit" '
                    .'data-id="'.e((string) $l->id).'" '
                    .'data-name="'.e($l->name).'" '
                    .'data-code="'.e($l->code).'" '
                    .'data-description="'.e($l->description ?: '').'" '
                    .'data-color="'.e($l->color ?: 'slate').'" '
                    .'data-is-terminal="'.$isTerminal.'" '
                    .'data-is-converted="'.$isConverted.'" '
                    .'data-requires-due-date="'.$requiresDueDate.'" '
                    .'data-requires-start-end="'.$requiresStartEnd.'" '
                    .'data-counts-as-lead-response="'.$countsAsLeadResponse.'" '
                    .'class="rounded-lg p-1.5 text-muted-foreground hover:bg-secondary hover:text-foreground transition" title="Edit">'
                    .'<svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/></svg>'
                    .'</button>';

                $toggleTone = $l->is_active ? 'text-muted-foreground hover:text-destructive' : 'text-primary';
                $toggleBtn = '<button type="button" data-action="toggle" data-id="'.e((string) $l->id).'" '
                    .'class="rounded-lg p-1.5 '.$toggleTone.' transition" title="'.($l->is_active ? 'Deactivate' : 'Activate').'">'
                    .'<svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v10"/><path d="M18.4 6.6a9 9 0 1 1-12.77.04"/></svg>'
                    .'</button>';

                $deleteBtn = '<button type="button" data-action="delete" data-id="'.e((string) $l->id).'" data-name="'.e($l->name).'" '
                    .'class="rounded-lg p-1.5 text-muted-foreground hover:text-destructive transition" title="Delete">'
                    .'<svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>'
                    .'</button>';

                return '<div class="flex items-center justify-end gap-1">'.$editBtn.$toggleBtn.$deleteBtn.'</div>';
            })
            ->rawColumns(['name', 'color', 'behavioral_flags', 'status', 'actions'])
            ->toJson();
    }

    private function authorizeAccess(LookupTableFilterRequest $request, string $type): void
    {
        $user = $request->user();
        if (! $user) {
            abort(403);
        }

        if ($user->can('crm_settings.manage') || $user->can('system_settings.update') || $user->can('workflow.manage')) {
            return;
        }

        $allowed = match ($type) {
            'lead_sources', 'lead_statuses' => $user->can('crm_leads.manage_settings'),
            'organization_types', 'industries' => $user->can('crm_organizations.manage_settings'),
            'customer_account_statuses', 'document_categories' => $user->can('crm_customers.manage_settings'),
            'closed_lost_reasons', 'product_types', 'product_tiers' => $user->can('crm_opportunities.manage_settings') || $user->can('crm_settings.view') || $user->can('crm_opportunities.view'),
            'campaign_types', 'campaign_statuses' => $user->can('crm_campaigns.manage_settings'),
            'activity_types', 'activity_statuses' => $user->can('crm_activities.manage_settings'),
            'priorities' => $user->can('tasks.manage_settings') || $user->can('tasks.manage') || $user->can('projects.manage'),
            'risk_categories' => $user->can('projects.manage_settings') || $user->can('projects.manage_risks') || $user->can('projects.manage'),
            'ticket_kinds', 'ticket_priorities', 'ticket_severities' => $user->can('tickets.manage_settings') || $user->can('tickets.manage_types') || $user->can('tickets.create'),
            'commitment_statuses' => $user->can('weekly_plans.manage_settings') || $user->can('weekly_plans.manage'),
            'attendance_statuses' => $user->can('attendance.manage_settings') || $user->can('attendance.manage'),
            default => false,
        };

        abort_unless($allowed, 403);
    }

    private function canManage(LookupTableFilterRequest $request, string $type): bool
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }

        if ($user->can('crm_settings.manage') || $user->can('system_settings.update') || $user->can('workflow.manage')) {
            return true;
        }

        return match ($type) {
            'lead_sources', 'lead_statuses' => $user->can('crm_leads.manage_settings'),
            'organization_types', 'industries' => $user->can('crm_organizations.manage_settings'),
            'customer_account_statuses', 'document_categories' => $user->can('crm_customers.manage_settings'),
            'closed_lost_reasons', 'product_types', 'product_tiers' => $user->can('crm_opportunities.manage_settings') || $user->can('crm_settings.view') || $user->can('crm_opportunities.view'),
            'campaign_types', 'campaign_statuses' => $user->can('crm_campaigns.manage_settings'),
            'activity_types', 'activity_statuses' => $user->can('crm_activities.manage_settings'),
            'priorities' => $user->can('tasks.manage_settings') || $user->can('tasks.manage') || $user->can('projects.manage'),
            'risk_categories' => $user->can('projects.manage_settings') || $user->can('projects.manage_risks') || $user->can('projects.manage'),
            'ticket_kinds', 'ticket_priorities', 'ticket_severities' => $user->can('tickets.manage_settings') || $user->can('tickets.manage_types'),
            'commitment_statuses' => $user->can('weekly_plans.manage_settings') || $user->can('weekly_plans.manage'),
            'attendance_statuses' => $user->can('attendance.manage_settings') || $user->can('attendance.manage'),
            default => false,
        };
    }
}
