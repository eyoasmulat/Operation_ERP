<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmUserCapacity;
use App\Models\Lead;
use App\Models\LeadAssignmentHistory;
use App\Models\User;
use App\Services\Crm\LeadAssignmentService;
use App\Services\Settings\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LeadAssignmentController extends Controller
{
    public function index(Request $request, LeadAssignmentService $assignmentService): Response
    {
        $actor = $request->user();
        abort_unless(
            $actor->can('crm_leads.manage') ||
            $actor->can('crm_settings.manage') ||
            $actor->can('crm_leads.edit') ||
            $actor->can('crm_leads.view'),
            403
        );

        $crmPermissionFilter = function ($q) {
            $q->where(function ($sub) {
                $sub->whereHas('roles.permissions', fn ($p) => $p->where('name', 'like', 'crm_%'))
                    ->orWhereHas('permissionGrants', fn ($g) => $g->where('effect', 'allow')->whereNull('revoked_at')->whereNull('expires_at')->whereHas('permission', fn ($p) => $p->where('name', 'like', 'crm_%')));
            });
        };

        $hasCrmUsers = User::query()->where($crmPermissionFilter)->exists();

        $users = User::query()
            ->whereNull('deactivated_at')
            ->when($hasCrmUsers, $crmPermissionFilter)
            ->with('crmCapacity')
            ->orderBy('name')
            ->get();

        $activeCounts = Lead::query()
            ->whereIn('status', ['new', 'contacted', 'qualified'])
            ->selectRaw('COALESCE(assigned_to_id, owner_id) as user_id, count(*) as total')
            ->groupByRaw('COALESCE(assigned_to_id, owner_id)')
            ->pluck('total', 'user_id');

        $defaultCap = $assignmentService->maxActiveLeads();

        $agents = $users->map(function (User $user) use ($activeCounts, $defaultCap) {
            $capacity = $user->crmCapacity;
            $maxLeads = $capacity?->max_active_leads ?? $defaultCap;
            $activeCount = (int) ($activeCounts[$user->id] ?? 0);
            $isAvailable = $capacity?->is_available ?? true;

            $status = 'available';
            if (! $isAvailable) {
                $status = 'unavailable';
            } elseif ($activeCount >= $maxLeads) {
                $status = 'at_capacity';
            }

            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_available' => $isAvailable,
                'max_active_leads' => $capacity?->max_active_leads,
                'effective_max_leads' => $maxLeads,
                'active_leads_count' => $activeCount,
                'status' => $status,
                'eligible_sources' => $capacity?->eligible_sources_json ?? [],
            ];
        });

        $unassignedCount = Lead::query()
            ->whereNull('assigned_to_id')
            ->whereIn('status', ['new', 'contacted', 'qualified'])
            ->count();

        $recentAssignments = LeadAssignmentHistory::query()
            ->with(['lead', 'newAssignedTo', 'assignedByUser'])
            ->latest('assigned_at')
            ->limit(12)
            ->get()
            ->map(fn ($h) => [
                'id' => $h->id,
                'lead_id' => $h->lead_id,
                'lead_name' => $h->lead?->name ?? 'Lead #'.$h->lead_id,
                'lead_number' => $h->lead?->number ?? '#'.$h->lead_id,
                'assigned_to' => $h->newAssignedTo?->name ?? 'Unassigned',
                'assigned_by' => $h->assignedByUser?->name ?? 'Automated',
                'strategy' => $h->assignment_strategy,
                'reason' => $h->reason,
                'assigned_at' => $h->assigned_at?->diffForHumans() ?? $h->created_at?->diffForHumans(),
            ]);

        $unassignedLeads = Lead::query()
            ->whereNull('assigned_to_id')
            ->whereIn('status', ['new', 'contacted', 'qualified'])
            ->with('source:id,name')
            ->latest('created_at')
            ->limit(15)
            ->get()
            ->map(fn (Lead $l) => [
                'id' => $l->id,
                'number' => $l->number,
                'name' => $l->fullName(),
                'email' => $l->email,
                'company' => $l->company_name,
                'source' => $l->source?->name ?? '—',
                'status' => $l->status->value,
                'score_badge' => $l->score_badge ?? 'cold',
                'created_at' => $l->created_at?->diffForHumans(),
            ]);

        $settings = [
            'enabled' => $assignmentService->isEnabled(),
            'strategy' => $assignmentService->strategy(),
            'max_active_leads' => $defaultCap,
        ];

        return Inertia::render('crm/leads/assignment', [
            'agents' => $agents,
            'settings' => $settings,
            'unassigned_count' => $unassignedCount,
            'unassigned_leads' => $unassignedLeads,
            'recent_assignments' => $recentAssignments,
            'can_manage' => $actor->can('crm_leads.manage') || $actor->can('crm_settings.manage'),
        ]);
    }

    public function updateCapacity(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('crm_leads.manage') || $actor->can('crm_settings.manage'), 403);

        $validated = $request->validate([
            'is_available' => ['required', 'boolean'],
            'max_active_leads' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        CrmUserCapacity::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'is_available' => $validated['is_available'],
                'max_active_leads' => $validated['max_active_leads'] ?? null,
            ]
        );

        return back()->with('success', "Updated assignment capacity for {$user->name}.");
    }

    public function updateSettings(Request $request, SettingsService $settingsService): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('crm_settings.manage') || $actor->can('crm_leads.manage'), 403);

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'strategy' => ['required', 'in:round_robin,load_balanced'],
            'max_active_leads' => ['required', 'integer', 'min:1', 'max:500'],
        ]);

        $settingsService->update([
            'crm.assignment_enabled' => (bool) $validated['enabled'],
            'crm.assignment_strategy' => (string) $validated['strategy'],
            'crm.assignment_max_active_leads' => (int) $validated['max_active_leads'],
        ], $actor, 'Updated from Lead Assignment & Capacity Dashboard');

        return back()->with('success', 'Lead assignment configuration saved.');
    }

    public function runBatch(Request $request, LeadAssignmentService $assignmentService): RedirectResponse
    {
        $actor = $request->user();
        abort_unless(
            $actor->can('crm_leads.manage') ||
            $actor->can('crm_settings.manage') ||
            $actor->can('crm_leads.edit'),
            403
        );

        $strategy = (string) $request->input('strategy', $assignmentService->strategy());
        if (! in_array($strategy, ['round_robin', 'load_balanced'], true)) {
            $strategy = 'round_robin';
        }

        $unassignedLeads = Lead::query()
            ->whereNull('assigned_to_id')
            ->whereIn('status', ['new', 'contacted', 'qualified'])
            ->orderBy('created_at')
            ->get();

        if ($unassignedLeads->isEmpty()) {
            return back()->with('info', 'No unassigned active leads found.');
        }

        $assignedCount = 0;
        foreach ($unassignedLeads as $lead) {
            $assigned = $assignmentService->assignLead($lead, $actor, $strategy, 'Manual batch trigger');
            if ($assigned !== null) {
                $assignedCount++;
            }
        }

        return back()->with('success', "Assigned {$assignedCount} of {$unassignedLeads->count()} leads via {$strategy}.");
    }

    public function reassign(Request $request, Lead $lead, LeadAssignmentService $assignmentService): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('update', $lead) || $actor->can('crm_leads.manage'), 403);

        $validated = $request->validate([
            'new_owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'new_assigned_to_id' => ['nullable', 'integer', 'exists:users,id'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $assignmentService->reassignLead(
            $lead,
            $validated['new_owner_id'] ?? null,
            $validated['new_assigned_to_id'] ?? null,
            $actor,
            'manual',
            $validated['reason'] ?? 'Manual reassignment via CRM'
        );

        return back()->with('success', "Lead {$lead->number} reassigned successfully.");
    }
}
