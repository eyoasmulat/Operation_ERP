<?php

namespace App\Http\Controllers;

use App\Http\Requests\Crm\ChangeStatusRequest;
use App\Http\Requests\Crm\StoreCustomerRequest;
use App\Http\Requests\Crm\UpdateCustomerRequest;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Organization;
use App\Services\IdSequenceService;
use App\Services\StatusTransitions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function __construct(
        private readonly IdSequenceService $ids,
        private readonly StatusTransitions $statuses,
    ) {
    }

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Customer::class);

        $labels = $this->statuses->labels('customer');

        $customers = Customer::query()
            ->where('owner_id', $request->user()->id)
            ->with(['organization:id,name', 'primaryContact:id,name'])
            ->latest('id')
            ->paginate(15)
            ->through(fn (Customer $customer) => [
                'id' => $customer->id,
                'customer_number' => $customer->customer_number,
                'organization' => $customer->organization->name,
                'primary_contact' => $customer->primaryContact?->name,
                'status' => $customer->status,
                'status_label' => $labels[$customer->status] ?? $customer->status,
                'created_at' => $customer->created_at->toDateString(),
            ]);

        return Inertia::render('crm/customers/index', ['customers' => $customers]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Customer::class);

        return Inertia::render('crm/customers/create', ['contacts' => $this->contactOptions($request)]);
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $customer = DB::transaction(function () use ($data, $request) {
            $organization = Organization::firstOrCreate(['name' => trim($data['organization_name'])]);

            return Customer::create([
                'customer_number' => $this->ids->next('customer'),
                'organization_id' => $organization->id,
                'primary_contact_id' => $data['primary_contact_id'] ?? null,
                'owner_id' => $request->user()->id,
                'status' => $this->statuses->initial('customer'),
                'notes' => $data['notes'] ?? null,
            ]);
        });

        return redirect()->route('customers.show', $customer)->with('status', 'Customer created.');
    }

    public function show(Customer $customer): Response
    {
        Gate::authorize('view', $customer);

        $customer->load(['organization:id,name', 'primaryContact:id,name,email,phone', 'owner:id,name']);
        $labels = $this->statuses->labels('customer');

        return Inertia::render('crm/customers/show', [
            'customer' => [
                'id' => $customer->id,
                'customer_number' => $customer->customer_number,
                'organization' => $customer->organization->name,
                'status' => $customer->status,
                'status_label' => $labels[$customer->status] ?? $customer->status,
                'owner' => $customer->owner?->name,
                'notes' => $customer->notes,
                'primary_contact' => $customer->primaryContact ? [
                    'id' => $customer->primaryContact->id,
                    'name' => $customer->primaryContact->name,
                    'email' => $customer->primaryContact->email,
                    'phone' => $customer->primaryContact->phone,
                ] : null,
                'created_at' => $customer->created_at->toDateString(),
            ],
            'leads' => $customer->leads()->latest('id')->get()->map(fn ($lead) => [
                'id' => $lead->id,
                'lead_number' => $lead->lead_number,
                'name' => $lead->name,
            ]),
            'next_statuses' => $this->statuses->allowedFrom('customer', $customer->status)
                ->map(fn ($s) => ['key' => $s->key, 'label' => $s->label])
                ->values(),
            'activities' => $customer->activities()->latest('id')->limit(10)->get()
                ->map(fn ($a) => [
                    'id' => $a->id,
                    'type' => $a->type,
                    'subject' => $a->subject,
                    'due_at' => $a->due_at?->toDateString(),
                    'completed_at' => $a->completed_at?->toDateString(),
                ]),
            'can' => ['update' => Gate::allows('update', $customer)],
        ]);
    }

    public function edit(Request $request, Customer $customer): Response
    {
        Gate::authorize('update', $customer);

        $customer->load('organization:id,name');

        return Inertia::render('crm/customers/edit', [
            'customer' => [
                'id' => $customer->id,
                'customer_number' => $customer->customer_number,
                'organization_name' => $customer->organization->name,
                'primary_contact_id' => $customer->primary_contact_id !== null ? (string) $customer->primary_contact_id : '',
                'notes' => $customer->notes ?? '',
            ],
            'contacts' => $this->contactOptions($request),
        ]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $customer->update($request->validated());

        return redirect()->route('customers.show', $customer)->with('status', 'Customer updated.');
    }

    public function updateStatus(ChangeStatusRequest $request, Customer $customer): RedirectResponse
    {
        Gate::authorize('update', $customer);

        $new = $request->validated('status');
        $this->statuses->assertAllowed('customer', $customer->status, $new);

        $customer->update(['status' => $new]);

        return back()->with('status', 'Customer status updated.');
    }

    /** @return mixed */
    private function contactOptions(Request $request)
    {
        return Contact::query()
            ->where('owner_id', $request->user()->id)
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
