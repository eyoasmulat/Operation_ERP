<?php

namespace App\Http\Controllers;

use App\Http\Requests\Crm\StoreContactRequest;
use App\Http\Requests\Crm\UpdateContactRequest;
use App\Models\Contact;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Contact::class);

        $contacts = Contact::query()
            ->where('owner_id', $request->user()->id)
            ->with('organization:id,name')
            ->orderBy('name')
            ->paginate(15)
            ->through(fn (Contact $contact) => [
                'id' => $contact->id,
                'name' => $contact->name,
                'organization' => $contact->organization?->name,
                'email' => $contact->email,
                'phone' => $contact->phone,
                'job_title' => $contact->job_title,
            ]);

        return Inertia::render('crm/contacts/index', ['contacts' => $contacts]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Contact::class);

        return Inertia::render('crm/contacts/create');
    }

    public function store(StoreContactRequest $request): RedirectResponse
    {
        Contact::create($this->attributes($request->validated()) + ['owner_id' => $request->user()->id]);

        return redirect()->route('contacts.index')->with('status', 'Contact created.');
    }

    public function edit(Contact $contact): Response
    {
        Gate::authorize('update', $contact);

        $contact->load('organization:id,name');

        return Inertia::render('crm/contacts/edit', [
            'contact' => [
                'id' => $contact->id,
                'name' => $contact->name,
                'organization_name' => $contact->organization?->name ?? '',
                'email' => $contact->email ?? '',
                'phone' => $contact->phone ?? '',
                'job_title' => $contact->job_title ?? '',
            ],
        ]);
    }

    public function update(UpdateContactRequest $request, Contact $contact): RedirectResponse
    {
        $contact->update($this->attributes($request->validated()));

        return redirect()->route('contacts.index')->with('status', 'Contact updated.');
    }

    /**
     * Turns the typed organization name into an organization_id, creating the
     * organization the first time the name is used.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $name = trim((string) ($data['organization_name'] ?? ''));
        unset($data['organization_name']);

        $data['organization_id'] = $name !== '' ? Organization::firstOrCreate(['name' => $name])->id : null;

        return $data;
    }
}
