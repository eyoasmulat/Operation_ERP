<?php

namespace App\Http\Controllers\Crm;

use App\Enums\CrmEntityType;
use App\Enums\LeadStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Crm\Concerns\LoadsCrmLookups;
use App\Http\Requests\Crm\ChangeStatusRequest;
use App\Http\Requests\Crm\ConvertLeadRequest;
use App\Http\Requests\Crm\StoreLeadRequest;
use App\Http\Requests\Crm\UpdateLeadRequest;
use App\Models\Activity;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\User;
use App\Services\Crm\CustomFieldService;
use App\Services\Crm\DuplicateMergeService;
use App\Services\Crm\FollowUpService;
use App\Services\Crm\LeadAssignmentService;
use App\Services\Crm\LeadConversionService;
use App\Services\Crm\LeadIntakeService;
use App\Services\Crm\LeadScoringService;
use App\Services\Crm\NumberSequenceService;
use App\Support\CrmOptions;
use App\Support\CrmStats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LeadController extends Controller
{
    use LoadsCrmLookups;

    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly LeadConversionService $conversion,
        private readonly LeadIntakeService $intake,
        private readonly FollowUpService $followUps,
        private readonly CustomFieldService $customFields,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Lead::class);

        $status = (string) $request->query('status', '');

        return Inertia::render('crm/leads/index', [
            'filters' => [
                'status' => $status === 'all' ? '' : $status,
            ],
            'statuses' => CrmOptions::catalog()['leadStatuses'],
            'stats' => CrmStats::leads($request->user()),
            'sources' => LeadSource::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'owners' => User::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function nurture(Request $request): Response
    {
        $this->authorize('viewAny', Lead::class);
        $actor = $request->user();

        $nurtureCount = Lead::query()
            ->accessibleBy($actor, 'crm_leads.view')
            ->where('status', LeadStatus::Unqualified)
            ->count();
        $contactedCount = Lead::query()
            ->accessibleBy($actor, 'crm_leads.view')
            ->where('status', LeadStatus::Unqualified)
            ->where('last_contacted_at', '>=', now()->subDays(30))
            ->count();
        $highScoreCount = Lead::query()
            ->accessibleBy($actor, 'crm_leads.view')
            ->where('status', LeadStatus::Unqualified)
            ->where('numerical_score', '>=', 50)
            ->count();

        $disqualificationReasons = [
            'Budget too low right now',
            'Timing / postponed',
            'Competitor chosen',
            'No decision maker / unresponsive',
            'Not a fit for product / outside target',
            'Invalid contact info / spam',
            'Other',
        ];

        return Inertia::render('crm/leads/nurture', [
            'filters' => [
                'status' => 'unqualified',
            ],
            'statuses' => CrmOptions::catalog()['leadStatuses'],
            'stats' => [
                [
                    'label' => 'Total Nurture Queue',
                    'value' => (string) $nurtureCount,
                    'tone' => 'amber',
                ],
                [
                    'label' => 'Contacted Past 30 Days',
                    'value' => (string) $contactedCount,
                    'tone' => 'blue',
                ],
                [
                    'label' => 'High Potential (Score ≥ 50)',
                    'value' => (string) $highScoreCount,
                    'tone' => 'emerald',
                ],
            ],
            'sources' => LeadSource::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'owners' => User::query()->orderBy('name')->get(['id', 'name']),
            'disqualificationReasons' => $disqualificationReasons,
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Lead::class);

        return Inertia::render('crm/leads/create', [
            ...$this->lookups(),
            'initial' => [
                'entry_mode' => $request->query('entry_mode', 'new_person'),
                'contact_id' => $request->query('contact_id'),
                'organization_id' => $request->query('organization_id'),
                'customer_id' => $request->query('customer_id'),
            ],
        ]);
    }

    public function store(StoreLeadRequest $request): RedirectResponse
    {
        $this->authorize('create', Lead::class);

        $lead = $this->intake->create($request->validated(), $request->user());

        return redirect()->route('crm.leads.show', $lead)->with('success', 'Lead created.');
    }

    public function show(Lead $lead): Response
    {
        $this->authorize('view', $lead);

        app(LeadScoringService::class)->calculateScore($lead);

        $lead->load(['source', 'owner', 'assignedTo', 'organization', 'contact', 'customer.organization', 'customer.contact', 'convertedCustomer', 'convertedOpportunity', 'opportunities.stage', 'firstResponseBy', 'firstTouchCampaign', 'lastTouchCampaign']);

        return Inertia::render('crm/leads/show', [
            ...$this->lookups(),
            'lead' => $lead,
            'activities' => Activity::query()
                ->where('related_type', CrmEntityType::Lead)
                ->where('related_id', $lead->id)
                ->with(['assignedTo', 'owner'])
                ->latest()
                ->get(),
            'customFields' => $this->customFields->valuesFor(CrmEntityType::Lead, $lead->id),
            'can' => [
                'update' => auth()->user()?->can('update', $lead) ?? false,
                'convert' => (auth()->user()?->can('convert', $lead) ?? false)
                    && ! $lead->isConverted()
                    && in_array($lead->status, [LeadStatus::Qualified, LeadStatus::Contacted, LeadStatus::New], true),
                'merge' => (auth()->user()?->can('update', $lead) ?? false)
                    && (auth()->user()?->can('crm_leads.delete') || auth()->user()?->can('delete', $lead)),
            ],
            'next_statuses' => array_map(
                fn (LeadStatus $status) => [
                    'key' => $status->value,
                    'value' => $status->value,
                    'label' => str_replace('_', ' ', $status->value),
                ],
                $lead->status->allowedTransitions(),
            ),
        ]);
    }

    public function updateBadge(Request $request, Lead $lead): RedirectResponse
    {
        $this->authorize('update', $lead);

        $scoring = app(LeadScoringService::class);
        $action = $request->input('action', 'pin');

        if ($action === 'unpin') {
            $scoring->unpinBadge($lead);

            return back()->with('success', 'Lead badge reset to automatic calculation.');
        }

        $validated = $request->validate([
            'action' => ['sometimes', 'string', 'in:pin,unpin'],
            'badge' => ['required', 'string', 'in:hot,warm,cold'],
            'reason' => ['required_if:action,pin', 'nullable', 'string', 'max:500'],
        ]);

        $scoring->pinBadge($lead, $validated['badge'], $validated['reason'] ?? null, $request->user());

        return back()->with('success', "Lead badge pinned to {$validated['badge']}.");
    }

    public function updateStatus(ChangeStatusRequest $request, Lead $lead): RedirectResponse
    {
        $this->authorize('update', $lead);

        $newStatus = LeadStatus::from($request->validated('status'));

        if ($newStatus === LeadStatus::Converted) {
            throw ValidationException::withMessages([
                'status' => 'Use lead conversion to mark a lead as converted.',
            ]);
        }

        if ($lead->status !== $newStatus && ! in_array($newStatus, $lead->status->allowedTransitions(), true)) {
            throw ValidationException::withMessages([
                'status' => 'That status transition is not allowed.',
            ]);
        }

        if ($newStatus === LeadStatus::Qualified) {
            $required = LeadConversionService::requiredQualificationFields();
            foreach ($required as $field) {
                if (blank($lead->{$field})) {
                    $label = ucfirst(str_replace('_', ' ', $field));
                    throw ValidationException::withMessages([
                        'status' => "{$label} is required before qualifying this lead.",
                    ]);
                }
            }
        }

        $previous = $lead->status;
        $updateData = ['status' => $newStatus];

        if ($newStatus === LeadStatus::Unqualified) {
            if ($request->filled('disqualification_reason')) {
                $updateData['disqualification_reason'] = $request->validated('disqualification_reason');
            }
            if ($request->filled('qualification_notes')) {
                $existing = $lead->qualification_notes ? $lead->qualification_notes."\n\n" : '';
                $reasonPrefix = $request->validated('disqualification_reason') ? "[Disqualified: {$request->validated('disqualification_reason')}]: " : '[Disqualified]: ';
                $updateData['qualification_notes'] = trim($existing.$reasonPrefix.$request->validated('qualification_notes'));
            }
        } elseif ($lead->status === LeadStatus::Unqualified && in_array($newStatus, [LeadStatus::New, LeadStatus::Contacted, LeadStatus::Qualified], true)) {
            // Re-qualifying / removing from nurture
            $existing = $lead->qualification_notes ? $lead->qualification_notes."\n\n" : '';
            $updateData['qualification_notes'] = trim($existing."[Re-opened to {$newStatus->value}]: Re-opened from nurture/disqualified queue by {$request->user()->name}");
        }

        $lead->update($updateData);

        if ($previous !== $newStatus) {
            $this->followUps->scheduleFor($lead, 'status:'.$newStatus->value, $request->user());
        }

        return back()->with('success', 'Lead status updated.');
    }

    public function edit(Lead $lead): Response
    {
        $this->authorize('update', $lead);

        return Inertia::render('crm/leads/edit', [
            ...$this->lookups(),
            'lead' => $lead,
            'customFields' => $this->customFields->valuesFor(CrmEntityType::Lead, $lead->id),
            'statusOptions' => [
                [
                    'value' => $lead->status->value,
                    'label' => str_replace('_', ' ', $lead->status->value),
                ],
                ...array_map(
                    fn (LeadStatus $status) => [
                        'value' => $status->value,
                        'label' => str_replace('_', ' ', $status->value),
                    ],
                    $lead->status->allowedTransitions(),
                ),
            ],
        ]);
    }

    public function update(UpdateLeadRequest $request, Lead $lead): RedirectResponse
    {
        $this->authorize('update', $lead);

        $data = $request->safe()->except('custom_fields');
        $newStatus = LeadStatus::from($data['status']);

        if ($newStatus === LeadStatus::Converted) {
            throw ValidationException::withMessages([
                'status' => 'Use lead conversion to mark a lead as converted.',
            ]);
        }

        if ($lead->status !== $newStatus && ! in_array($newStatus, $lead->status->allowedTransitions(), true)) {
            throw ValidationException::withMessages([
                'status' => 'That status transition is not allowed.',
            ]);
        }

        $ownerChanged = (int) $data['owner_id'] !== (int) $lead->owner_id;
        $hasAssignedToInput = $request->has('assigned_to_id');
        $newAssignedToId = $hasAssignedToInput
            ? (! empty($data['assigned_to_id']) ? (int) $data['assigned_to_id'] : null)
            : $lead->assigned_to_id;
        $assignedChanged = $hasAssignedToInput && (int) ($newAssignedToId ?? 0) !== (int) ($lead->assigned_to_id ?? 0);

        if (! $hasAssignedToInput) {
            unset($data['assigned_to_id']);
        }

        if ($ownerChanged || $assignedChanged) {
            $this->authorize('assign', $lead);
            app(LeadAssignmentService::class)->reassignLead(
                $lead,
                (int) $data['owner_id'],
                $newAssignedToId,
                $request->user(),
                'manual',
                $request->input('assignment_reason')
            );
        }

        $previous = $lead->status;
        $lead->update($data);
        $this->customFields->saveValues(CrmEntityType::Lead, $lead->id, $request->input('custom_fields', []));

        if ($previous !== $newStatus) {
            $this->followUps->scheduleFor($lead, 'status:'.$newStatus->value, $request->user());
        }

        return redirect()->route('crm.leads.show', $lead)->with('success', 'Lead updated.');
    }

    public function destroy(Lead $lead): RedirectResponse
    {
        $this->authorize('delete', $lead);
        $lead->delete();

        return redirect()->route('crm.leads.index')->with('success', 'Lead archived.');
    }

    public function convert(ConvertLeadRequest $request, Lead $lead): RedirectResponse
    {
        $this->authorize('convert', $lead);

        $result = $this->conversion->convert($lead, $request->validated(), $request->user());

        return redirect()
            ->route('crm.leads.show', $result['lead'])
            ->with('success', 'Lead converted.');
    }

    public function merge(Request $request, Lead $lead): RedirectResponse
    {
        $this->authorize('update', $lead);

        $validated = $request->validate([
            'losing_lead_id' => ['required', 'integer', 'exists:leads,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        if ((int) $validated['losing_lead_id'] === (int) $lead->id) {
            throw ValidationException::withMessages([
                'losing_lead_id' => 'Cannot merge a lead with itself.',
            ]);
        }

        $losing = Lead::findOrFail($validated['losing_lead_id']);
        $this->authorize('delete', $losing);

        app(DuplicateMergeService::class)->mergeLeads(
            $lead,
            $losing,
            $request->user(),
            $validated['reason'] ?? null
        );

        return redirect()->route('crm.leads.show', $lead)
            ->with('success', "Lead {$losing->number} successfully merged into {$lead->number}.");
    }
}
