<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignLead;
use App\Models\CrmSegment;
use App\Models\Lead;
use App\Models\Lookup;
use App\Models\Project;
use App\Models\User;
use App\Services\Crm\CampaignAttributionService;
use App\Services\Crm\CrmAuditService;
use App\Services\Crm\NumberSequenceService;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\CrmOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CampaignController extends Controller
{
    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly CampaignAttributionService $attribution,
        private readonly CrmAuditService $audit,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Campaign::class);

        $user = $request->user();
        $status = $request->query('status');
        $type = $request->query('type');
        $search = $request->query('search');

        // High-level KPI summary across all accessible campaigns
        $accessibleBase = Campaign::query()->accessibleBy($user, 'crm_campaigns.view');
        $kpis = [
            'total_campaigns' => (clone $accessibleBase)->count(),
            'active_campaigns' => (clone $accessibleBase)->where('status', 'active')->count(),
            'total_budget' => (float) ((clone $accessibleBase)->sum('planned_budget')),
            'total_spend' => (float) ((clone $accessibleBase)->sum('actual_spend')),
        ];

        return Inertia::render('crm/campaigns/index', [
            'filters' => [
                'status' => $status ?? '',
                'type' => $type ?? '',
                'search' => $search ?? '',
            ],
            'kpis' => $kpis,
            'types' => collect($this->campaignTypes())->pluck('label', 'value')->all(),
            'statuses' => collect($this->campaignStatuses())->pluck('label', 'value')->all(),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Campaign::class);

        return Inertia::render('crm/campaigns/create', [
            'users' => User::query()->activeWithAnyPermission(['crm_campaigns.create', 'crm_campaigns.update'])->orderBy('name')->get(['id', 'name']),
            'projects' => Project::query()->visibleTo($request->user())->orderBy('name')->get(['id', 'name']),
            'segments' => CrmSegment::query()->accessibleBy($request->user(), 'crm_segments.view')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'entity_type']),
            'defaultCurrency' => CrmOptions::defaultCurrency(),
            'currencies' => CrmOptions::catalog()['currencies'] ?? [['value' => 'ETB', 'label' => 'ETB']],
            'types' => $this->campaignTypes(),
            'statuses' => $this->campaignStatuses(),
            'can_assign' => $request->user()?->can('crm_campaigns.assign') ?? false,
            'currentUserId' => $request->user()?->id,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Campaign::class);

        $typeValues = array_column($this->campaignTypes(), 'value');
        $statusValues = array_column($this->campaignStatuses(), 'value');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50', 'unique:campaigns,code'],
            'type' => ['required', 'string', Rule::in($typeValues)],
            'channel' => ['nullable', 'string', 'max:100'],
            'objective' => ['nullable', 'string', 'max:1000'],
            'status' => ['nullable', 'string', Rule::in($statusValues)],
            'owner_id' => ['nullable', 'exists:users,id'],
            'assigned_to_id' => ['nullable', 'exists:users,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'currency' => ['nullable', 'string', 'size:3'],
            'planned_budget' => ['nullable', 'numeric', 'min:0'],
            'actual_spend' => ['nullable', 'numeric', 'min:0'],
            'target_audience_summary' => ['nullable', 'string', 'max:1000'],
            'target_segment_id' => ['nullable', 'exists:crm_segments,id'],
        ]);

        $actor = $request->user();
        $validated['number'] = $this->numbers->next('campaign');
        if (! $actor->can('crm_campaigns.assign')) {
            $validated['owner_id'] = $actor->id;
            $validated['assigned_to_id'] = $actor->id;
        } else {
            $validated['owner_id'] = $validated['owner_id'] ?? $actor->id;
        }
        $validated['created_by_user_id'] = $actor->id;
        $validated['updated_by_user_id'] = $actor->id;
        $validated['currency'] = $validated['currency'] ?? CrmOptions::defaultCurrency();
        $validated['status'] = $validated['status'] ?? 'draft';

        $campaign = Campaign::query()->create($validated);

        $this->audit->record($campaign, 'created', $actor, [
            'name' => $campaign->name,
            'type' => $campaign->type,
            'budget' => $campaign->planned_budget,
        ]);

        $this->notifyCampaignAssignment($campaign, $actor, true, true);

        return redirect()->route('crm.campaigns.show', $campaign)->with('success', "Campaign {$campaign->number} created successfully.");
    }

    public function show(Campaign $campaign, Request $request): Response
    {
        $this->authorize('view', $campaign);

        $campaign->load(['owner:id,name', 'assignedTo:id,name', 'project:id,name', 'targetSegment:id,name']);

        $funnel = $this->attribution->getFunnelMetrics($campaign);

        $recentTouches = $campaign->attributionTouches()
            ->with(['lead:id,number,first_name,last_name,email'])
            ->latest('touched_at')
            ->limit(10)
            ->get();

        $availableLeads = Lead::query()
            ->accessibleBy($request->user(), 'crm_leads.view')
            ->latest('id')
            ->limit(200)
            ->get(['id', 'number', 'first_name', 'last_name', 'company_name'])
            ->map(fn (Lead $lead) => [
                'id' => $lead->id,
                'name' => trim($lead->first_name.' '.$lead->last_name),
                'sublabel' => $lead->company_name ? "{$lead->number} • {$lead->company_name}" : $lead->number,
            ])
            ->values();

        return Inertia::render('crm/campaigns/show', [
            'campaign' => $campaign,
            'funnel' => $funnel,
            'recentTouches' => $recentTouches,
            'availableLeads' => $availableLeads,
        ]);
    }

    public function leads(Campaign $campaign, Request $request): Response
    {
        $this->authorize('view', $campaign);

        $campaign->load(['owner:id,name']);

        // Counts by member status
        $statusCounts = CampaignLead::query()
            ->where('campaign_id', $campaign->id)
            ->selectRaw('member_status, count(*) as count')
            ->groupBy('member_status')
            ->pluck('count', 'member_status')
            ->all();

        return Inertia::render('crm/campaigns/leads', [
            'campaign' => $campaign,
            'statusCounts' => $statusCounts,
        ]);
    }

    public function edit(Campaign $campaign, Request $request): Response
    {
        $this->authorize('update', $campaign);

        return Inertia::render('crm/campaigns/edit', [
            'campaign' => $campaign,
            'users' => User::query()->activeWithAnyPermission(['crm_campaigns.create', 'crm_campaigns.update'], array_filter([$campaign->owner_id]))->orderBy('name')->get(['id', 'name']),
            'projects' => Project::query()->visibleTo($request->user())->orderBy('name')->get(['id', 'name']),
            'segments' => CrmSegment::query()->accessibleBy($request->user(), 'crm_segments.view')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'entity_type']),
            'currencies' => CrmOptions::catalog()['currencies'] ?? [['value' => 'ETB', 'label' => 'ETB']],
            'types' => $this->campaignTypes(),
            'statuses' => $this->campaignStatuses(),
            'can_assign' => $request->user()?->can('assign', $campaign) ?? false,
        ]);
    }

    public function update(Campaign $campaign, Request $request): RedirectResponse
    {
        $this->authorize('update', $campaign);

        $typeValues = array_column($this->campaignTypes(), 'value');
        if ($campaign->type && ! in_array($campaign->type, $typeValues, true)) {
            $typeValues[] = $campaign->type;
        }
        $statusValues = array_column($this->campaignStatuses(), 'value');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('campaigns', 'code')->ignore($campaign->id)],
            'type' => ['required', 'string', Rule::in($typeValues)],
            'channel' => ['nullable', 'string', 'max:100'],
            'objective' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', 'string', Rule::in($statusValues)],
            'owner_id' => ['required', 'exists:users,id'],
            'assigned_to_id' => ['nullable', 'exists:users,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'currency' => ['required', 'string', 'size:3'],
            'planned_budget' => ['required', 'numeric', 'min:0'],
            'actual_spend' => ['required', 'numeric', 'min:0'],
            'target_audience_summary' => ['nullable', 'string', 'max:1000'],
            'target_segment_id' => ['nullable', 'exists:crm_segments,id'],
        ]);

        $actor = $request->user();
        $ownerChanged = (int) ($validated['owner_id'] ?? $campaign->owner_id) !== (int) $campaign->owner_id;
        $assignedChanged = (int) ($validated['assigned_to_id'] ?? 0) !== (int) ($campaign->assigned_to_id ?? 0);
        if ($ownerChanged || $assignedChanged) {
            $this->authorize('assign', $campaign);
        }
        $validated['updated_by_user_id'] = $actor->id;

        $campaign->update($validated);

        $this->audit->record($campaign, 'updated', $actor, [
            'status' => $campaign->status,
            'spend' => $campaign->actual_spend,
        ]);

        if ($ownerChanged || $assignedChanged) {
            $this->notifyCampaignAssignment($campaign, $actor, $ownerChanged, $assignedChanged);
        }

        return redirect()->route('crm.campaigns.show', $campaign)->with('success', 'Campaign updated successfully.');
    }

    public function destroy(Campaign $campaign, Request $request): RedirectResponse
    {
        $this->authorize('delete', $campaign);

        $actor = $request->user();
        $this->audit->record($campaign, 'deleted', $actor, [
            'number' => $campaign->number,
            'name' => $campaign->name,
        ]);

        $campaign->delete();

        return redirect()->route('crm.campaigns.index')->with('success', 'Campaign archived.');
    }

    public function attachLead(Campaign $campaign, Request $request): RedirectResponse
    {
        $this->authorize('update', $campaign);

        $validated = $request->validate([
            'lead_id' => ['required', 'exists:leads,id'],
            'touch_type' => ['nullable', 'string', Rule::in(['first_touch', 'last_touch', 'nurture_touch', 'conversion_touch'])],
            'touch_channel' => ['nullable', 'string', 'max:100'],
        ]);

        $lead = Lead::query()->findOrFail($validated['lead_id']);
        $this->authorize('view', $lead);

        $this->attribution->recordTouch($lead, $campaign, [
            'touch_type' => $validated['touch_type'] ?? null,
            'touch_channel' => $validated['touch_channel'] ?? $campaign->channel,
        ], $request->user());

        return redirect()->back()->with('success', "Lead {$lead->number} linked to campaign.");
    }

    public function reviewHandoff(Campaign $campaign, Request $request): RedirectResponse
    {
        $this->authorize('update', $campaign);

        $validated = $request->validate([
            'lead_id' => ['required', 'exists:leads,id'],
            'decision' => ['required', 'string', Rule::in(['mql', 'sql_accepted', 'sql_rejected'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $lead = Lead::query()->findOrFail($validated['lead_id']);
        $this->authorize('view', $lead);

        $this->attribution->reviewSalesHandoff(
            $lead,
            $validated['decision'],
            $validated['reason'] ?? null,
            $request->user(),
            $campaign
        );

        return redirect()->back()->with('success', 'Sales handoff review recorded.');
    }

    private function notifyCampaignAssignment(Campaign $campaign, User $actor, bool $ownerChanged, bool $assignedChanged): void
    {
        $recipientIds = array_values(array_unique(array_filter([
            $assignedChanged && $campaign->assigned_to_id ? (int) $campaign->assigned_to_id : null,
            $ownerChanged && $campaign->owner_id ? (int) $campaign->owner_id : null,
        ], fn ($id) => $id !== null && $id !== (int) $actor->id)));

        if ($recipientIds === []) {
            return;
        }

        $recipients = User::query()->whereIn('id', $recipientIds)->get();
        if ($recipients->isEmpty()) {
            return;
        }

        app(NotificationDispatcher::class)->send(
            eventKey: 'crm.campaign.assigned',
            recipients: $recipients,
            title: "Campaign assigned to you: {$campaign->name} ({$campaign->number})",
            body: "{$actor->name} assigned campaign {$campaign->number} ({$campaign->name}) to you.",
            url: "/crm/campaigns/{$campaign->id}",
            meta: ['campaign_id' => $campaign->id, 'number' => $campaign->number],
            subjectType: Campaign::class,
            subjectId: $campaign->id,
        );
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function campaignTypes(): array
    {
        if (Schema::hasTable('lookups')) {
            $types = Lookup::query()->where('type', 'campaign_types')->where('is_active', true)->orderBy('position')->get(['code', 'name']);
            if ($types->isNotEmpty()) {
                return $types->map(fn ($t) => ['value' => $t->code, 'label' => $t->name])->values()->all();
            }
        }

        return [
            ['value' => 'email', 'label' => 'Email Campaign'],
            ['value' => 'paid_search', 'label' => 'Paid Search (SEM)'],
            ['value' => 'paid_social', 'label' => 'Paid Social'],
            ['value' => 'event', 'label' => 'In-Person Event'],
            ['value' => 'webinar', 'label' => 'Webinar'],
            ['value' => 'content', 'label' => 'Content Marketing'],
            ['value' => 'referral', 'label' => 'Referral Program'],
            ['value' => 'outbound', 'label' => 'Outbound Prospecting'],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function campaignStatuses(): array
    {
        if (Schema::hasTable('lookups')) {
            $statuses = Lookup::query()->where('type', 'campaign_statuses')->where('is_active', true)->orderBy('position')->get(['code', 'name']);
            if ($statuses->isNotEmpty()) {
                return $statuses->map(fn ($s) => ['value' => $s->code, 'label' => $s->name])->values()->all();
            }
        }

        return [
            ['value' => 'draft', 'label' => 'Draft'],
            ['value' => 'planned', 'label' => 'Planned'],
            ['value' => 'active', 'label' => 'Active'],
            ['value' => 'paused', 'label' => 'Paused'],
            ['value' => 'completed', 'label' => 'Completed'],
            ['value' => 'cancelled', 'label' => 'Cancelled'],
        ];
    }
}
