<?php

namespace App\Http\Controllers;

use App\Http\Requests\Crm\ChangeStatusRequest;
use App\Http\Requests\Crm\StoreLeadRequest;
use App\Http\Requests\Crm\UpdateLeadRequest;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Organization;
use App\Models\User;
use App\Services\IdSequenceService;
use App\Services\StatusTransitions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class LeadController extends Controller
{
    public function __construct(
        private readonly IdSequenceService $ids,
        private readonly StatusTransitions $statuses,
    ) {
    }

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Lead::class);

        $labels = $this->statuses->labels('lead');
        $term = $request->string('q')->toString();
        $status = $request->string('status')->toString();

        $leads = Lead::query()
            ->where('owner_id', $request->user()->id)
            ->with('source:id,name')
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($term !== '', function ($query) use ($term) {
                $like = '%'.mb_strtolower($term).'%';
                $query->where(function ($inner) use ($like) {
                    $inner->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(company_name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(lead_number) LIKE ?', [$like]);
                });
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Lead $lead) => [
                'id' => $lead->id,
                'lead_number' => $lead->lead_number,
                'name' => $lead->name,
                'company_name' => $lead->company_name,
                'email' => $lead->email,
                'status' => $lead->status,
                'status_label' => $labels[$lead->status] ?? $lead->status,
                'source' => $lead->source?->name,
                'created_at' => $lead->created_at->toDateString(),
            ]);

        return Inertia::render('crm/leads/index', [
            'leads' => $leads,
            'filters' => ['q' => $term, 'status' => $status],
            'statuses' => $labels,
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Lead::class);

        return Inertia::render('crm/leads/create', $this->formOptions());
    }

    public function store(StoreLeadRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['owner_id'] = $data['owner_id'] ?? $request->user()->id;

        // The number is taken inside the same transaction that saves the lead,
        // so a failed save does not use it up.
        $lead = DB::transaction(fn () => Lead::create([
            ...$data,
            'lead_number' => $this->ids->next('lead'),
            'status' => $this->statuses->initial('lead'),
        ]));

        return redirect()->route('leads.show', $lead)->with('status', 'Lead created.');
    }

    public function show(Lead $lead): Response
    {
        Gate::authorize('view', $lead);

        $lead->load(['source:id,name', 'owner:id,name', 'contact:id,name', 'customer:id,customer_number']);
        $labels = $this->statuses->labels('lead');

        return Inertia::render('crm/leads/show', [
            'lead' => [
                'id' => $lead->id,
                'lead_number' => $lead->lead_number,
                'name' => $lead->name,
                'company_name' => $lead->company_name,
                'email' => $lead->email,
                'phone' => $lead->phone,
                'notes' => $lead->notes,
                'status' => $lead->status,
                'status_label' => $labels[$lead->status] ?? $lead->status,
                'source' => $lead->source?->name,
                'owner' => $lead->owner?->name,
                'contact' => $lead->contact ? ['id' => $lead->contact->id, 'name' => $lead->contact->name] : null,
                'customer' => $lead->customer
                    ? ['id' => $lead->customer->id, 'customer_number' => $lead->customer->customer_number]
                    : null,
                'created_at' => $lead->created_at->toDateString(),
            ],
            'next_statuses' => $this->statuses->allowedFrom('lead', $lead->status)
                ->map(fn ($s) => ['key' => $s->key, 'label' => $s->label])
                ->values(),
            'activities' => $lead->activities()->latest('id')->limit(10)->get()
                ->map(fn ($a) => [
                    'id' => $a->id,
                    'type' => $a->type,
                    'subject' => $a->subject,
                    'due_at' => $a->due_at?->toDateString(),
                    'completed_at' => $a->completed_at?->toDateString(),
                ]),
            'can' => ['update' => Gate::allows('update', $lead)],
        ]);
    }

    public function edit(Lead $lead): Response
    {
        Gate::authorize('update', $lead);

        return Inertia::render('crm/leads/edit', [
            'lead' => [
                'id' => $lead->id,
                'lead_number' => $lead->lead_number,
                'name' => $lead->name,
                'company_name' => $lead->company_name ?? '',
                'email' => $lead->email ?? '',
                'phone' => $lead->phone ?? '',
                'lead_source_id' => $lead->lead_source_id !== null ? (string) $lead->lead_source_id : '',
                'owner_id' => (string) $lead->owner_id,
                'notes' => $lead->notes ?? '',
            ],
            ...$this->formOptions(),
        ]);
    }

    public function update(UpdateLeadRequest $request, Lead $lead): RedirectResponse
    {
        $data = $request->validated();

        if (empty($data['owner_id'])) {
            unset($data['owner_id']); // the owner column cannot be empty
        }

        $lead->update($data);

        return redirect()->route('leads.show', $lead)->with('status', 'Lead updated.');
    }

    public function updateStatus(ChangeStatusRequest $request, Lead $lead): RedirectResponse
    {
        Gate::authorize('update', $lead);

        $new = $request->validated('status');
        $this->statuses->assertAllowed('lead', $lead->status, $new);

        $lead->update(['status' => $new]);

        return back()->with('status', 'Lead status updated.');
    }

    /** Turns a qualified lead into a customer with an organization and a contact. */
    public function convert(Lead $lead): RedirectResponse
    {
        Gate::authorize('update', $lead);

        // Reuses the shared rules: only a qualified lead may become converted.
        $this->statuses->assertAllowed('lead', $lead->status, 'converted');

        $customer = DB::transaction(function () use ($lead) {
            $organization = Organization::firstOrCreate([
                'name' => $lead->company_name ?: $lead->name,
            ]);

            $contact = Contact::create([
                'organization_id' => $organization->id,
                'name' => $lead->name,
                'email' => $lead->email,
                'phone' => $lead->phone,
                'owner_id' => $lead->owner_id,
            ]);

            $customer = Customer::create([
                'customer_number' => $this->ids->next('customer'),
                'organization_id' => $organization->id,
                'primary_contact_id' => $contact->id,
                'owner_id' => $lead->owner_id,
                'status' => $this->statuses->initial('customer'),
            ]);

            $lead->update([
                'status' => 'converted',
                'contact_id' => $contact->id,
                'customer_id' => $customer->id,
            ]);

            return $customer;
        });

        return redirect()->route('customers.show', $customer)->with('status', 'Lead converted to a customer.');
    }

    /** @return array{sources: mixed, owners: mixed} */
    private function formOptions(): array
    {
        return [
            'sources' => LeadSource::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'owners' => User::query()->orderBy('name')->get(['id', 'name']),
        ];
    }
}
