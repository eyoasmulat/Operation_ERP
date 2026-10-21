<?php

namespace App\Http\Controllers\Crm;

use App\Enums\CrmEntityType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Crm\Concerns\LoadsCrmLookups;
use App\Http\Requests\Crm\StoreContactRequest;
use App\Http\Requests\Crm\UpdateContactRequest;
use App\Models\Activity;
use App\Models\Contact;
use App\Services\Crm\CustomFieldService;
use App\Services\Crm\NumberSequenceService;
use App\Support\CrmListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    use LoadsCrmLookups;

    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly CustomFieldService $customFields,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Contact::class);

        $query = Contact::query()->with(['organization', 'owner', 'assignedTo']);
        CrmListQuery::apply(
            $query,
            $request,
            ['number', 'first_name', 'last_name', 'email', 'phone'],
            ['number' => 'number', 'name' => 'last_name', 'created' => 'created_at'],
            'name',
            'asc',
            'title',
        );

        if ($request->filled('organization_id')) {
            $query->where('organization_id', $request->integer('organization_id'));
        }

        return Inertia::render('crm/contacts/index', [
            'filters' => $request->only(['search', 'organization_id', 'sort', 'direction']),
            'contacts' => $query->paginate(15)->withQueryString(),
            'organizations' => $this->lookups()['organizations'],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Contact::class);

        return Inertia::render('crm/contacts/create', $this->lookups());
    }

    public function store(StoreContactRequest $request): RedirectResponse
    {
        $this->authorize('create', Contact::class);

        $data = $request->safe()->except('custom_fields');
        $data['owner_id'] = $data['owner_id'] ?? $request->user()->id;
        $data['number'] = $this->numbers->next('contact');
        $contact = Contact::query()->create($data);
        $this->saveCustomFields(CrmEntityType::Contact, $contact->id, $request->input('custom_fields'));

        return redirect()->route('crm.contacts.show', $contact)->with('success', 'Contact created.');
    }

    public function show(Contact $contact): Response
    {
        $this->authorize('view', $contact);
        $contact->load(['organization', 'owner', 'assignedTo', 'customer']);

        return Inertia::render('crm/contacts/show', [
            ...$this->lookups(),
            'contact' => $contact,
            'activities' => Activity::query()
                ->where('related_type', CrmEntityType::Contact)
                ->where('related_id', $contact->id)
                ->latest()
                ->get(),
            'customFields' => $this->customFields->valuesFor(CrmEntityType::Contact, $contact->id),
        ]);
    }

    public function edit(Contact $contact): Response
    {
        $this->authorize('update', $contact);

        return Inertia::render('crm/contacts/edit', [
            ...$this->lookups(),
            'contact' => $contact,
            'customFields' => $this->customFields->valuesFor(CrmEntityType::Contact, $contact->id),
        ]);
    }

    public function update(UpdateContactRequest $request, Contact $contact): RedirectResponse
    {
        $this->authorize('update', $contact);
        $data = $request->safe()->except('custom_fields');

        if ((int) $data['owner_id'] !== (int) $contact->owner_id || (int) ($data['assigned_to_id'] ?? 0) !== (int) ($contact->assigned_to_id ?? 0)) {
            $this->authorize('assign', $contact);
        }

        $contact->update($data);
        $this->saveCustomFields(CrmEntityType::Contact, $contact->id, $request->input('custom_fields'));

        return redirect()->route('crm.contacts.show', $contact)->with('success', 'Contact updated.');
    }

    public function destroy(Contact $contact): RedirectResponse
    {
        $this->authorize('delete', $contact);
        $contact->delete();

        return redirect()->route('crm.contacts.index')->with('success', 'Contact archived.');
    }
}
