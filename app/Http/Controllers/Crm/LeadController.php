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
use App\Services\Crm\CustomFieldService;
use App\Services\Crm\FollowUpService;
use App\Services\Crm\LeadConversionService;
use App\Services\Crm\NumberSequenceService;
use App\Support\CrmListQuery;
use App\Support\CrmOptions;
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
        private readonly FollowUpService $followUps,
        private readonly CustomFieldService $customFields,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Lead::class);

        if ($request->filled('q') && ! $request->filled('search')) {
            $request->merge(['search' => $request->query('q')]);
        }

        $query = Lead::query()->with(['source', 'owner', 'assignedTo']);
        CrmListQuery::apply(
            $query,
            $request,
            ['number', 'first_name', 'last_name', 'email', 'company_name'],
            ['number' => 'number', 'name' => 'last_name', 'status' => 'status', 'created' => 'created_at'],
            'created',
        );

        return Inertia::render('crm/leads/index', [
            'filters' => [
                'q' => $request->query('search', ''),
                'status' => $request->query('status', 'all'),
                'sort' => $request->query('sort', 'created'),
                'direction' => $request->query('direction', 'desc'),
            ],
            'statuses' => CrmOptions::catalog()['leadStatuses'],
            'leads' => $query->paginate(15)->through(fn (Lead $lead) => [
                'id' => $lead->id,
                'number' => $lead->number,
                'first_name' => $lead->first_name,
                'last_name' => $lead->last_name,
                'company_name' => $lead->company_name,
                'email' => $lead->email,
                'status' => $lead->status->value,
                'status_label' => str_replace('_', ' ', $lead->status->value),
                'source' => $lead->source?->name,
                'created_at' => $lead->created_at?->toDateString(),
            ])->withQueryString(),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Lead::class);

        return Inertia::render('crm/leads/create', $this->lookups());
    }

    public function store(StoreLeadRequest $request): RedirectResponse
    {
        $this->authorize('create', Lead::class);

        $data = $request->safe()->except('custom_fields');
        $data['owner_id'] = $data['owner_id'] ?? $request->user()->id;
        $data['status'] = $data['status'] ?? LeadStatus::New->value;
        $data['number'] = $this->numbers->next('lead');

        $lead = Lead::query()->create($data);
        $this->customFields->saveValues(CrmEntityType::Lead, $lead->id, $request->input('custom_fields', []));
        $this->followUps->scheduleFor($lead, 'created', $request->user());

        return redirect()->route('crm.leads.show', $lead)->with('success', 'Lead created.');
    }

    public function show(Lead $lead): Response
    {
        $this->authorize('view', $lead);

        $lead->load(['source', 'owner', 'assignedTo', 'organization', 'contact', 'convertedCustomer', 'convertedOpportunity']);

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

        $previous = $lead->status;
        $lead->update(['status' => $newStatus]);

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

        if ((int) $data['owner_id'] !== (int) $lead->owner_id || (int) ($data['assigned_to_id'] ?? 0) !== (int) ($lead->assigned_to_id ?? 0)) {
            $this->authorize('assign', $lead);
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
}
