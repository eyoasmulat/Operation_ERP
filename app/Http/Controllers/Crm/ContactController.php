<?php

namespace App\Http\Controllers\Crm;

use App\Enums\CrmEntityType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Crm\Concerns\LoadsCrmLookups;
use App\Http\Requests\Crm\StoreContactRequest;
use App\Http\Requests\Crm\UpdateContactRequest;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\Organization;
use App\Models\User;
use App\Services\Crm\CustomFieldService;
use App\Services\Crm\DuplicateMergeService;
use App\Services\Crm\NumberSequenceService;
use App\Support\CrmStats;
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

        return Inertia::render('crm/contacts/index', [
            'filters' => [
                'organization_id' => $request->integer('organization_id') ?: null,
            ],
            'stats' => CrmStats::contacts($request->user()),
            'organizations' => Organization::query()->accessibleBy($request->user(), 'crm_organizations.view')->orderBy('name')->get(['id', 'name']),
            'owners' => User::query()->activeWithAnyPermission(['crm_contacts.view', 'crm_contacts.create', 'crm_contacts.update'])->orderBy('name')->get(['id', 'name']),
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

    public function merge(Request $request, Contact $contact): RedirectResponse
    {
        $this->authorize('update', $contact);

        $validated = $request->validate([
            'losing_contact_id' => ['required', 'integer', 'exists:contacts,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $losing = Contact::findOrFail($validated['losing_contact_id']);
        $this->authorize('delete', $losing);

        app(DuplicateMergeService::class)->mergeContacts(
            $contact,
            $losing,
            $request->user(),
            $validated['reason'] ?? null
        );

        $fullName = trim($losing->first_name.' '.$losing->last_name);
        $masterName = trim($contact->first_name.' '.$contact->last_name);

        return redirect()->route('crm.contacts.show', $contact)
            ->with('success', "Contact {$fullName} merged into {$masterName}.");
    }
}
