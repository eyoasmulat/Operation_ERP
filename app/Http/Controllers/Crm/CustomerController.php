<?php

namespace App\Http\Controllers\Crm;

use App\Enums\CrmEntityType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Crm\Concerns\LoadsCrmLookups;
use App\Http\Requests\Crm\StoreContractedServiceRequest;
use App\Http\Requests\Crm\StoreCustomerDocumentRequest;
use App\Http\Requests\Crm\StoreCustomerProjectRequest;
use App\Http\Requests\Crm\StoreCustomerRequest;
use App\Http\Requests\Crm\UpdateCustomerRequest;
use App\Models\Activity;
use App\Models\ContractedService;
use App\Models\Customer;
use App\Models\CustomerDocument;
use App\Models\Product;
use App\Models\ProductPlan;
use App\Models\User;
use App\Services\Audit\AuditAccessLogger;
use App\Services\Crm\CustomerService;
use App\Services\Crm\CustomFieldService;
use App\Support\CrmOptions;
use App\Support\CrmStats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerController extends Controller
{
    use LoadsCrmLookups;

    public function __construct(
        private readonly CustomerService $customers,
        private readonly CustomFieldService $customFields,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Customer::class);

        return Inertia::render('crm/customers/index', [
            'filters' => [
                'status' => (string) $request->query('status', ''),
                'party_type' => (string) $request->query('party_type', ''),
            ],
            'stats' => CrmStats::customers($request->user()),
            'statuses' => CrmOptions::catalog()['customerStatuses'],
            'partyTypes' => CrmOptions::catalog()['partyTypes'],
            'owners' => User::query()->activeWithAnyPermission(['crm_customers.view', 'crm_customers.create', 'crm_customers.update'])->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Customer::class);

        return Inertia::render('crm/customers/create', $this->lookups(true));
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        $this->authorize('create', Customer::class);
        $customer = $this->customers->create($request->safe()->except('custom_fields'), $request->user());
        $this->saveCustomFields(CrmEntityType::Customer, $customer->id, $request->input('custom_fields'));

        return redirect()->route('crm.customers.show', $customer)->with('success', 'Customer created.');
    }

    public function show(Customer $customer, string $section = 'overview'): Response
    {
        $this->authorize('view', $customer);
        abort_unless(in_array($section, ['overview', 'commercial', 'documents', 'tickets'], true), 404);

        $customer->load([
            'organization.contacts',
            'contact.organization',
            'owner',
            'assignedTo',
            'tickets.crmMeta.contact',
            'tickets.type',
            'tickets.owner',
            'documents.uploader',
            'contractedServices.product',
            'projects',
            'opportunities.stage',
        ]);

        return Inertia::render('crm/customers/show', [
            ...$this->lookups(true),
            'customer' => $customer,
            'displayName' => $customer->displayName(),
            'section' => $section,
            'activities' => Activity::query()
                ->where('related_type', CrmEntityType::Customer)
                ->where('related_id', $customer->id)
                ->latest()
                ->get(),
            'customFields' => $this->customFields->valuesFor(CrmEntityType::Customer, $customer->id),
        ]);
    }

    public function edit(Customer $customer): Response
    {
        $this->authorize('update', $customer);
        $customer->load(['organization', 'contact']);

        return Inertia::render('crm/customers/edit', [
            ...$this->lookups(),
            'customer' => $customer,
            'displayName' => $customer->displayName(),
            'customFields' => $this->customFields->valuesFor(CrmEntityType::Customer, $customer->id),
        ]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $this->authorize('update', $customer);

        $data = $request->validated();
        $data['owner_id'] = $data['owner_id'] ?? $customer->owner_id;
        $data['assigned_to_id'] = array_key_exists('assigned_to_id', $data)
            ? $data['assigned_to_id']
            : $customer->assigned_to_id;

        if ((int) $data['owner_id'] !== (int) $customer->owner_id || (int) ($data['assigned_to_id'] ?? 0) !== (int) ($customer->assigned_to_id ?? 0)) {
            $this->authorize('assign', $customer);
        }

        $this->customers->update($customer, $data, $request->user());

        $this->saveCustomFields(CrmEntityType::Customer, $customer->id, $request->input('custom_fields'));

        return redirect()->route('crm.customers.show', $customer)->with('success', 'Customer updated.');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        $this->authorize('delete', $customer);
        $this->customers->archive($customer, request()->user());

        return redirect()->route('crm.customers.index')->with('success', 'Customer archived. History was preserved.');
    }

    public function storeDocument(StoreCustomerDocumentRequest $request, Customer $customer): RedirectResponse
    {
        $this->authorize('create', CustomerDocument::class);
        $this->authorize('manageDocuments', $customer);

        $file = $request->file('file');
        $path = $file->store("crm/documents/{$customer->id}", 'local');
        $checksum = hash_file('sha256', $file->getRealPath());

        $document = CustomerDocument::query()->create([
            'customer_id' => $customer->id,
            'original_filename' => $file->getClientOriginalName(),
            'disk' => 'local',
            'path' => $path,
            'mime_type' => $file->getClientMimeType(),
            'size_bytes' => $file->getSize(),
            'checksum' => $checksum,
            'uploaded_by' => $request->user()->id,
        ]);

        app(AuditAccessLogger::class)->uploaded('crm.customer_document_uploaded', $document, $request->user(), [
            'filename' => $document->original_filename,
            'customer_id' => $customer->id,
        ]);

        return back()->with('success', 'Document metadata saved.');
    }

    public function downloadDocument(Customer $customer, CustomerDocument $document): StreamedResponse
    {
        $this->authorize('download', $document);

        abort_unless($document->customer_id === $customer->id, 404);

        app(AuditAccessLogger::class)->downloaded('crm.customer_document_downloaded', $document, request()->user(), [
            'filename' => $document->original_filename,
            'customer_id' => $customer->id,
        ]);

        return Storage::disk($document->disk)->download($document->path, $document->original_filename);
    }

    public function storeService(StoreContractedServiceRequest $request, Customer $customer): RedirectResponse
    {
        $this->authorize('update', $customer);

        $data = $request->validated();
        $product = Product::query()->find($data['product_id']);
        $plan = ! empty($data['product_plan_id'])
            ? ProductPlan::query()
                ->where('id', $data['product_plan_id'])
                ->where('product_id', $data['product_id'])
                ->first()
            : null;

        $unitPrice = array_key_exists('unit_price', $data) && $data['unit_price'] !== null && $data['unit_price'] !== ''
            ? $data['unit_price']
            : ($plan?->unit_price ?? $product?->unit_price ?? 0);

        $currencyCode = ! empty($data['currency_code'])
            ? strtoupper(trim((string) $data['currency_code']))
            : strtoupper((string) ($plan?->currency ?? $product?->currency ?? 'ETB'));

        $contractReference = isset($data['contract_reference'])
            ? (trim((string) $data['contract_reference']) ?: null)
            : null;

        $billingCycle = ! empty($data['billing_cycle'])
            ? (string) $data['billing_cycle']
            : ($plan?->billing_cycle ?? 'one_time');

        $quantity = array_key_exists('quantity', $data) && $data['quantity'] !== null && $data['quantity'] !== ''
            ? round((float) $data['quantity'], 2)
            : 1.00;

        $nextBillingDate = ! empty($data['next_billing_date'])
            ? $data['next_billing_date']
            : ($billingCycle !== 'one_time' ? $data['starts_on'] : null);

        ContractedService::query()->create([
            ...$data,
            'customer_id' => $customer->id,
            'product_plan_id' => $plan?->id,
            'plan_name' => $plan?->name,
            'billing_cycle' => $billingCycle,
            'unit_price' => $unitPrice,
            'quantity' => $quantity,
            'currency_code' => $currencyCode,
            'contract_reference' => $contractReference,
            'next_billing_date' => $nextBillingDate,
        ]);

        return back()->with('success', 'Contracted service added.');
    }

    public function storeProject(StoreCustomerProjectRequest $request, Customer $customer): RedirectResponse
    {
        $this->authorize('update', $customer);
        $customer->projects()->syncWithoutDetaching([$request->integer('project_id')]);

        return back()->with('success', 'Project linked.');
    }
}
