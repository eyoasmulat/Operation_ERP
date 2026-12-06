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
use App\Models\LeadProduct;
use App\Models\LeadSource;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use App\Services\Crm\CrmUnitResolver;
use App\Services\Crm\CustomFieldService;
use App\Services\Crm\DuplicateMergeService;
use App\Services\Crm\FollowUpService;
use App\Services\Crm\LeadAssignmentService;
use App\Services\Crm\LeadConversionService;
use App\Services\Crm\LeadIntakeService;
use App\Services\Crm\LeadResponseTrackingService;
use App\Services\Crm\LeadScoringService;
use App\Services\Crm\NumberSequenceService;
use App\Services\StatusTransitions;
use App\Services\Workflow\WorkflowEngine;
use App\Support\CrmOptions;
use App\Support\CrmStats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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

        $actor = $request->user();
        $canManage = $actor && ($actor->can('crm_leads.manage') || $actor->can('crm_settings.manage'));
        $status = (string) $request->query('status', '');

        return Inertia::render('crm/leads/index', [
            'filters' => [
                'status' => $status === 'all' ? '' : $status,
            ],
            'statuses' => CrmOptions::catalog()['leadStatuses'],
            'stats' => CrmStats::leads($actor),
            'sources' => LeadSource::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'owners' => $canManage
                ? $this->leadOwnerOptions()
                : ($actor ? collect([['id' => $actor->id, 'name' => $actor->name]]) : collect()),
            'organizationalUnits' => CrmUnitResolver::crmAccessibleUnitsQuery()->get(['id', 'name']),
            'can_manage' => $canManage,
        ]);
    }

    public function nurture(Request $request): Response
    {
        $this->authorize('viewAny', Lead::class);
        $actor = $request->user();
        $canManage = $actor && ($actor->can('crm_leads.manage') || $actor->can('crm_settings.manage'));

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
            'owners' => $canManage
                ? $this->leadOwnerOptions()
                : ($actor ? collect([['id' => $actor->id, 'name' => $actor->name]]) : collect()),
            'organizationalUnits' => CrmUnitResolver::crmAccessibleUnitsQuery()->get(['id', 'name']),
            'can_manage' => $canManage,
            'disqualificationReasons' => $disqualificationReasons,
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Lead::class);

        return Inertia::render('crm/leads/create', [
            ...$this->lookups(true),
            'can_assign' => $request->user()?->can('crm_leads.assign') ?? false,
            'can_create_organization' => $request->user()?->can('create', Organization::class) ?? false,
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

        $data = $request->validated();
        $actor = $request->user();

        if (! $actor->can('crm_leads.assign')) {
            $data['owner_id'] = $actor->id;
            $data['assigned_to_id'] = $actor->id;
            unset($data['organizational_unit_id']);
        }

        $lead = $this->intake->create($data, $actor);

        return redirect()->route('crm.leads.show', $lead)->with('success', 'Lead created.');
    }

    public function show(Lead $lead): Response
    {
        $this->authorize('view', $lead);

        app(LeadScoringService::class)->calculateScore($lead);

        $lead->load(['source', 'owner', 'assignedTo', 'organizationalUnit:id,name', 'organization', 'contact', 'customer.organization', 'customer.contact', 'convertedCustomer', 'convertedOpportunity', 'opportunities.stage', 'firstResponseBy', 'firstTouchCampaign', 'lastTouchCampaign', 'products']);

        $statusKey = $lead->status instanceof LeadStatus ? $lead->status->value : (string) $lead->status;
        $workflowTransitions = app(StatusTransitions::class)->allowedFrom('lead', $statusKey);

        if ($workflowTransitions->isNotEmpty()) {
            $nextStatuses = $workflowTransitions
                ->reject(fn ($item) => $item->key === 'converted')
                ->map(fn ($item) => [
                    'key' => $item->key,
                    'value' => $item->key,
                    'label' => $item->label,
                ])
                ->values()
                ->all();
        } else {
            $fallbackEnum = $lead->status instanceof LeadStatus ? $lead->status : LeadStatus::tryFrom($statusKey);
            $nextStatuses = $fallbackEnum ? array_map(
                fn (LeadStatus $status) => [
                    'key' => $status->value,
                    'value' => $status->value,
                    'label' => str_replace('_', ' ', $status->value),
                ],
                $fallbackEnum->allowedTransitions(),
            ) : [];
        }

        return Inertia::render('crm/leads/show', [
            ...$this->lookups(true),
            'lead' => $lead,
            'suggested_amount' => $lead->products->sum(function (Product $product): float {
                $quantity = (float) $product->pivot->quantity;
                $unitPrice = (float) $product->pivot->unit_price;
                $discount = (float) $product->pivot->discount_amount;

                return round(max(0, ($quantity * $unitPrice) - $discount), 2);
            }),
            'sla' => app(LeadResponseTrackingService::class)->slaSummary($lead),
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
                    && in_array($statusKey, [LeadStatus::Qualified->value, LeadStatus::Contacted->value, LeadStatus::New->value, 'qualified', 'contacted', 'new'], true),
                'merge' => (auth()->user()?->can('update', $lead) ?? false)
                    && (auth()->user()?->can('crm_leads.delete') || auth()->user()?->can('delete', $lead)),
            ],
            'next_statuses' => $nextStatuses,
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

    public function updateStatus(
        ChangeStatusRequest $request,
        Lead $lead,
        StatusTransitions $transitions,
        WorkflowEngine $workflow,
    ): RedirectResponse {
        $this->authorize('update', $lead);

        $toKey = (string) $request->validated('status');
        $fromKey = $lead->status instanceof LeadStatus ? $lead->status->value : (string) $lead->status;

        if ($toKey === LeadStatus::Converted->value || $toKey === 'converted') {
            throw ValidationException::withMessages([
                'status' => 'Use lead conversion to mark a lead as converted.',
            ]);
        }

        if ($transitions->exists('lead', $toKey)) {
            $transitions->assertAllowed('lead', $fromKey, $toKey);
            $transitions->assertRequirements('lead', $fromKey, $toKey, $request->all(), $request->user());
            $workflow->assertTransition('lead', $fromKey, $toKey, [
                'owner_id' => $lead->owner_id,
                'assigned_to_id' => $lead->assigned_to_id,
                'source_id' => $lead->source_id,
            ]);
        } else {
            $fromEnum = $lead->status instanceof LeadStatus ? $lead->status : LeadStatus::tryFrom($fromKey);
            $toEnum = LeadStatus::tryFrom($toKey);
            if (! $toEnum || ! $fromEnum || ! in_array($toEnum, $fromEnum->allowedTransitions(), true)) {
                throw ValidationException::withMessages([
                    'status' => 'That status transition is not allowed.',
                ]);
            }
        }

        if ($toKey === LeadStatus::Qualified->value || $toKey === 'qualified') {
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

        $previous = $fromKey;
        $updateData = ['status' => $toKey];

        if ($toKey === LeadStatus::Unqualified->value || $toKey === 'unqualified') {
            if ($request->filled('disqualification_reason')) {
                $updateData['disqualification_reason'] = $request->validated('disqualification_reason');
            }
            if ($request->filled('qualification_notes')) {
                $existing = $lead->qualification_notes ? $lead->qualification_notes."\n\n" : '';
                $reasonPrefix = $request->validated('disqualification_reason') ? "[Disqualified: {$request->validated('disqualification_reason')}]: " : '[Disqualified]: ';
                $updateData['qualification_notes'] = trim($existing.$reasonPrefix.$request->validated('qualification_notes'));
            }
        } elseif ($fromKey === LeadStatus::Unqualified->value && in_array($toKey, [LeadStatus::New->value, LeadStatus::Contacted->value, LeadStatus::Qualified->value], true)) {
            // Re-qualifying / removing from nurture
            $existing = $lead->qualification_notes ? $lead->qualification_notes."\n\n" : '';
            $updateData['qualification_notes'] = trim($existing."[Re-opened to {$toKey}]: Re-opened from nurture/disqualified queue by {$request->user()->name}");
        }

        $lead->update($updateData);

        if ($previous !== $toKey) {
            $this->followUps->scheduleFor($lead, 'status:'.$toKey, $request->user());
        }

        $workflow->afterTransition('lead', $lead, $previous, $toKey, $request->user(), [
            'reason' => $request->input('reason') ?? ($updateData['disqualification_reason'] ?? null),
        ]);

        return back()->with('success', 'Lead status updated.');
    }

    public function edit(Lead $lead): Response
    {
        $this->authorize('update', $lead);

        $statusKey = $lead->status instanceof LeadStatus ? $lead->status->value : (string) $lead->status;
        $workflowStatuses = DB::table('statuses')
            ->where('type', 'lead')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['key', 'label']);

        if ($workflowStatuses->isNotEmpty()) {
            $statusOptions = $workflowStatuses->map(fn ($s) => [
                'value' => $s->key,
                'label' => $s->label,
            ])->all();
        } else {
            $fallbackEnum = $lead->status instanceof LeadStatus ? $lead->status : LeadStatus::tryFrom($statusKey);
            $statusOptions = [
                [
                    'value' => $statusKey,
                    'label' => str_replace('_', ' ', $statusKey),
                ],
                ...($fallbackEnum ? array_map(
                    fn (LeadStatus $status) => [
                        'value' => $status->value,
                        'label' => str_replace('_', ' ', $status->value),
                    ],
                    $fallbackEnum->allowedTransitions(),
                ) : []),
            ];
        }

        return Inertia::render('crm/leads/edit', [
            ...$this->lookups(true),
            'can_assign' => auth()->user()?->can('assign', $lead) ?? false,
            'lead' => $lead->load(['source', 'owner', 'assignedTo', 'organizationalUnit:id,name', 'products']),
            'customFields' => $this->customFields->valuesFor(CrmEntityType::Lead, $lead->id),
            'statusOptions' => $statusOptions,
        ]);
    }

    public function update(UpdateLeadRequest $request, Lead $lead): RedirectResponse
    {
        $this->authorize('update', $lead);

        $data = $request->safe()->except(['custom_fields', 'line_items']);
        $toKey = (string) $data['status'];
        $fromKey = $lead->status instanceof LeadStatus ? $lead->status->value : (string) $lead->status;

        if ($toKey === LeadStatus::Converted->value || $toKey === 'converted') {
            throw ValidationException::withMessages([
                'status' => 'Use lead conversion to mark a lead as converted.',
            ]);
        }

        $transitions = app(StatusTransitions::class);
        if ($fromKey !== $toKey) {
            if ($transitions->exists('lead', $toKey)) {
                $transitions->assertAllowed('lead', $fromKey, $toKey);
            } else {
                $fromEnum = $lead->status instanceof LeadStatus ? $lead->status : LeadStatus::tryFrom($fromKey);
                $toEnum = LeadStatus::tryFrom($toKey);
                if (! $toEnum || ! $fromEnum || ! in_array($toEnum, $fromEnum->allowedTransitions(), true)) {
                    throw ValidationException::withMessages([
                        'status' => 'That status transition is not allowed.',
                    ]);
                }
            }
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
            $lead->refresh();
        }

        if (! $request->filled('organizational_unit_id') || ! $request->user()->can('assign', $lead)) {
            unset($data['organizational_unit_id']);
        }

        $previous = $lead->status;
        $previousKey = $previous instanceof LeadStatus ? $previous->value : (string) $previous;
        $lead->update($data);

        if ($request->has('line_items')) {
            LeadProduct::syncForLead($lead, $request->validated('line_items') ?? []);
        }

        $this->customFields->saveValues(CrmEntityType::Lead, $lead->id, $request->input('custom_fields', []));

        if ($previousKey !== $toKey) {
            $this->followUps->scheduleFor($lead, 'status:'.$toKey, $request->user());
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

    /**
     * @return Collection<int, array{id: int, name: string}>
     */
    protected function leadOwnerOptions(): Collection
    {
        return User::query()
            ->whereNull('deactivated_at')
            ->where(function ($q) {
                $q->whereHas('roles.permissions', fn ($p) => $p->where('name', 'crm_leads.create'))
                    ->orWhereHas('permissionGrants', fn ($g) => $g->where('effect', 'allow')->whereNull('revoked_at')->whereNull('expires_at')->whereHas('permission', fn ($p) => $p->where('name', 'crm_leads.create')))
                    ->orWhereHas('employeeProfile.memberships.roles.permissions', fn ($p) => $p->where('name', 'crm_leads.create'));
            })
            ->whereDoesntHave('permissionGrants', fn ($g) => $g->where('effect', 'deny')->whereNull('revoked_at')->whereNull('expires_at')->whereHas('permission', fn ($p) => $p->where('name', 'crm_leads.create')))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->filter(fn (User $user) => $user->can('crm_leads.create'))
            ->values();
    }
}
