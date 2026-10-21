<?php

namespace App\Http\Controllers\Crm;

use App\Enums\CrmEntityType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Crm\Concerns\LoadsCrmLookups;
use App\Http\Requests\Crm\StoreOrganizationRequest;
use App\Http\Requests\Crm\UpdateOrganizationRequest;
use App\Models\Activity;
use App\Models\Organization;
use App\Services\Crm\CustomFieldService;
use App\Services\Crm\NumberSequenceService;
use App\Support\CrmListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationController extends Controller
{
    use LoadsCrmLookups;

    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly CustomFieldService $customFields,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Organization::class);

        $query = Organization::query()->with(['contacts', 'customers']);
        CrmListQuery::apply(
            $query,
            $request,
            ['number', 'name', 'email', 'city'],
            ['number' => 'number', 'name' => 'name', 'created' => 'created_at'],
            'name',
            'asc',
        );

        return Inertia::render('crm/organizations/index', [
            'filters' => $request->only(['search', 'sort', 'direction']),
            'organizations' => $query->paginate(15)->withQueryString(),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Organization::class);

        return Inertia::render('crm/organizations/create', $this->lookups());
    }

    public function store(StoreOrganizationRequest $request): RedirectResponse
    {
        $this->authorize('create', Organization::class);

        $data = $request->safe()->except('custom_fields');
        $data['owner_id'] = $data['owner_id'] ?? $request->user()->id;
        $data['number'] = $this->numbers->next('organization');
        $organization = Organization::query()->create($data);
        $this->saveCustomFields(CrmEntityType::Organization, $organization->id, $request->input('custom_fields'));

        return redirect()->route('crm.organizations.show', $organization)->with('success', 'Organization created.');
    }

    public function show(Organization $organization): Response
    {
        $this->authorize('view', $organization);
        $organization->load(['contacts', 'customers']);

        return Inertia::render('crm/organizations/show', [
            ...$this->lookups(),
            'organization' => $organization,
            'activities' => Activity::query()
                ->where('related_type', CrmEntityType::Organization)
                ->where('related_id', $organization->id)
                ->latest()
                ->get(),
            'customFields' => $this->customFields->valuesFor(CrmEntityType::Organization, $organization->id),
        ]);
    }

    public function edit(Organization $organization): Response
    {
        $this->authorize('update', $organization);

        return Inertia::render('crm/organizations/edit', [
            ...$this->lookups(),
            'organization' => $organization,
            'customFields' => $this->customFields->valuesFor(CrmEntityType::Organization, $organization->id),
        ]);
    }

    public function update(UpdateOrganizationRequest $request, Organization $organization): RedirectResponse
    {
        $this->authorize('update', $organization);
        $organization->update($request->safe()->except('custom_fields'));
        $this->saveCustomFields(CrmEntityType::Organization, $organization->id, $request->input('custom_fields'));

        return redirect()->route('crm.organizations.show', $organization)->with('success', 'Organization updated.');
    }

    public function destroy(Organization $organization): RedirectResponse
    {
        $this->authorize('delete', $organization);
        $organization->delete();

        return redirect()->route('crm.organizations.index')->with('success', 'Organization archived.');
    }
}
